<?php

declare(strict_types=1);

namespace App\Support\Documentation\Rag;

use RuntimeException;

/**
 * CLA-785/788: recall@k and MRR of a docs index (any index name, through its client) against one
 * `{locale}.jsonl` evaluation set, searching without the permission filter (locale filter only).
 * Shared by `docs:eval-retrieval` and the rebuild validation of `docs:index-chunks --rebuild`.
 */
final class RetrievalEvaluator
{
    /** @return list<string> the locales that have an evaluation file in the directory */
    public static function locales(string $directory): array
    {
        $locales = array_map(fn (string $path): string => pathinfo($path, PATHINFO_FILENAME), glob(rtrim($directory, '/').'/*.jsonl') ?: []);
        sort($locales);

        return $locales;
    }

    /** @return list<array{question: string, expected: list<string>}> */
    public static function load(string $directory, string $locale): array
    {
        $path = rtrim($directory, '/')."/{$locale}.jsonl";
        if (! is_file($path)) {
            throw new RuntimeException("No evaluation set for locale {$locale}: {$path}");
        }

        $cases = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $cases[] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        }

        if ($cases === []) {
            throw new RuntimeException("The evaluation set for locale {$locale} has no questions: {$path}");
        }

        return $cases;
    }

    /**
     * @param  list<array{question: string, expected: list<string>}>  $cases
     * @return array{questions: int, recall: float, mrr: float, misses: list<array{question: string, expected: list<string>, got: list<string>}>}
     */
    public static function evaluate(MeilisearchClient $client, string $locale, array $cases, int $k, float $semanticRatio): array
    {
        // CLA-786: with embeddings on, all questions of the set are embedded at once (cached, metered).
        $vectors = VertexEmbeddingClient::enabled()
            ? app(VertexEmbeddingClient::class)->embed(
                array_map(fn (array $case): string => mb_strtolower($case['question']), $cases),
                VertexEmbeddingClient::TASK_QUERY,
            )
            : null;

        $found = 0;
        $reciprocal = 0.0;
        $misses = [];
        foreach ($cases as $index => $case) {
            $search = [
                'q' => mb_strtolower($case['question']),
                'matchingStrategy' => DocsSearchIndex::MATCHING_STRATEGY,
                'filter' => 'locale = '.json_encode($locale),
                'limit' => $k,
                'attributesToRetrieve' => ['chunk_id'],
            ];
            if ($vectors !== null) {
                $search['hybrid'] = ['embedder' => DocsSearchIndex::EMBEDDER, 'semanticRatio' => $semanticRatio];
                $search['vector'] = $vectors[$index];
            }
            $hits = $client->search($search);
            $got = array_map(fn (array $hit): string => (string) $hit['chunk_id'], $hits);

            $rank = null;
            foreach ($got as $position => $id) {
                if (in_array($id, $case['expected'], true)) {
                    $rank = $position + 1;
                    break;
                }
            }

            if ($rank === null) {
                $misses[] = ['question' => $case['question'], 'expected' => $case['expected'], 'got' => array_slice($got, 0, 3)];
            } else {
                $found++;
                $reciprocal += 1 / $rank;
            }
        }

        $total = count($cases);

        return [
            'questions' => $total,
            'recall' => $total > 0 ? $found / $total : 0.0,
            'mrr' => $total > 0 ? $reciprocal / $total : 0.0,
            'misses' => $misses,
        ];
    }
}

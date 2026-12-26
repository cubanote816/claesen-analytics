<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Documentation\Rag\MeilisearchClient;
use App\Support\Documentation\Rag\RetrievalEvaluator;
use App\Support\Documentation\Rag\VertexEmbeddingClient;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * CLA-785: measures keyword retrieval quality (recall@k, MRR) against docs/rag/eval/{locale}.jsonl.
 * It searches WITHOUT the permission filter (locale filter only): the question is how well the
 * engine ranks the right chunk, not who may see it. A measurement, not a gate, unless --min-recall.
 * Contract: docs/rag/README.md → Evaluation.
 */
class EvaluateDocumentationRetrievalCommand extends Command
{
    protected $signature = 'docs:eval-retrieval
        {--k=5 : Number of top results that count}
        {--locale=* : Locales to evaluate (default: every docs/rag/eval/*.jsonl)}
        {--min-recall= : Fail (exit 1) when recall@k of any locale is below this value, 0 to 1}
        {--semantic-ratio= : Hybrid search only (embeddings on): weight of the vectors, 0 to 1 (default: services.gemini.embedding.semantic_ratio)}
        {--eval-dir= : Folder with the {locale}.jsonl files (default: docs/rag/eval)}';

    protected $description = 'Measure recall@k and MRR of the docs search index against the evaluation set';

    private float $semanticRatio = 0.5;

    public function handle(): int
    {
        $k = (int) $this->option('k');
        if ($k < 1) {
            $this->error('--k must be at least 1.');

            return self::FAILURE;
        }
        $minRecall = $this->option('min-recall');
        if ($minRecall !== null && (! is_numeric($minRecall) || $minRecall < 0 || $minRecall > 1)) {
            $this->error('--min-recall must be a number between 0 and 1.');

            return self::FAILURE;
        }

        $ratio = $this->option('semantic-ratio');
        if ($ratio !== null && (! is_numeric($ratio) || $ratio < 0 || $ratio > 1)) {
            $this->error('--semantic-ratio must be a number between 0 and 1.');

            return self::FAILURE;
        }
        if ($ratio !== null && ! VertexEmbeddingClient::enabled()) {
            $this->error('--semantic-ratio needs embeddings: set DOCS_SEARCH_EMBEDDINGS=true.');

            return self::FAILURE;
        }
        $this->semanticRatio = $ratio === null ? VertexEmbeddingClient::semanticRatio() : (float) $ratio;

        $locales = $this->locales();
        $available = array_filter($locales, fn (string $locale): bool => is_file($this->directory()."/{$locale}.jsonl"));
        if ($available === []) {
            $this->error('No evaluation sets found.');

            return self::FAILURE;
        }

        try {
            $client = MeilisearchClient::fromConfig();
            $below = [];
            foreach ($locales as $locale) {
                $recall = $this->evaluate($client, $locale, $k);
                if ($minRecall !== null && $recall < (float) $minRecall) {
                    $below[] = $locale;
                }
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($below !== []) {
            $this->error(sprintf('Recall@%d is below %s for: %s', $k, $minRecall, implode(', ', $below)));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function locales(): array
    {
        $requested = array_values(array_filter((array) $this->option('locale')));

        return $requested !== [] ? $requested : RetrievalEvaluator::locales($this->directory());
    }

    private function directory(): string
    {
        return rtrim((string) ($this->option('eval-dir') ?: base_path('docs/rag/eval')), '/');
    }

    /** @return float recall@k of the locale */
    private function evaluate(MeilisearchClient $client, string $locale, int $k): float
    {
        $cases = RetrievalEvaluator::load($this->directory(), $locale);
        $result = RetrievalEvaluator::evaluate($client, $locale, $cases, $k, $this->semanticRatio);

        $this->line(sprintf('[%s] questions: %d, recall@%d: %.3f, MRR: %.3f', $locale, $result['questions'], $k, $result['recall'], $result['mrr']));
        foreach ($result['misses'] as $miss) {
            $this->line('  miss: '.$miss['question']);
            $this->line('    expected: '.implode(', ', $miss['expected']));
            $this->line('    got: '.($miss['got'] === [] ? '(nothing)' : implode(', ', $miss['got'])));
        }

        return $result['recall'];
    }
}

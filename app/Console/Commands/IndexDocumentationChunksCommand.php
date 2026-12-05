<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Documentation\Rag\DocsSearchIndex;
use App\Support\Documentation\Rag\GuideChunks;
use App\Support\Documentation\Rag\MeilisearchClient;
use App\Support\Documentation\Rag\RetrievalEvaluator;
use App\Support\Documentation\Rag\VertexEmbeddingClient;
use Illuminate\Console\Command;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * CLA-784: syncs the guide chunks (docs:export-chunks) into the Meilisearch index, incrementally.
 * Contract: docs/rag/README.md → Search index.
 */
class IndexDocumentationChunksCommand extends Command
{
    protected $signature = 'docs:index-chunks
        {--commit= : Commit recorded in every chunk (default: the current Git commit, -dirty when the tree has changes)}
        {--rebuild : Build the whole index under a staging name, validate it and swap it in atomically (also the way to switch embeddings on or off or change the model)}
        {--min-recall= : With --rebuild: refuse the swap when recall@5 of any locale of the staging index is below this value, 0 to 1}
        {--eval-dir= : With --rebuild and --min-recall: folder with the {locale}.jsonl files (default: docs/rag/eval)}';

    protected $description = 'Sync the in-app user guide chunks into the Meilisearch docs index (incremental)';

    public function handle(): int
    {
        $rebuild = (bool) $this->option('rebuild');
        $minRecall = $this->option('min-recall');
        if (! $rebuild && ($minRecall !== null || $this->option('eval-dir') !== null)) {
            $this->error('--min-recall and --eval-dir need --rebuild.');

            return self::FAILURE;
        }
        if ($minRecall !== null && (! is_numeric($minRecall) || $minRecall < 0 || $minRecall > 1)) {
            $this->error('--min-recall must be a number between 0 and 1.');

            return self::FAILURE;
        }

        try {
            $client = MeilisearchClient::fromConfig();
            if ($rebuild) {
                return $this->rebuild(new DocsSearchIndex($client), $minRecall === null ? null : (float) $minRecall);
            }
            // CLA-788 (S15): refuses (and sends nothing) when the live index was built in another embedding mode.
            $result = (new DocsSearchIndex($client))->sync(GuideChunks::all($this->commit()));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Index synced — added: %d, updated: %d, deleted: %d, unchanged: %d',
            $result['added'], $result['updated'], $result['deleted'], $result['unchanged'],
        ));

        return self::SUCCESS;
    }

    /** CLA-788: staging build, validation (count, one search per locale, optional recall) and atomic swap. */
    private function rebuild(DocsSearchIndex $index, ?float $minRecall): int
    {
        $validate = null;
        if ($minRecall !== null) {
            $directory = rtrim((string) ($this->option('eval-dir') ?: base_path('docs/rag/eval')), '/');
            $validate = function (MeilisearchClient $staging) use ($directory, $minRecall): void {
                $locales = RetrievalEvaluator::locales($directory);
                if ($locales === []) {
                    throw new RuntimeException('No evaluation sets found.');
                }
                $below = [];
                foreach ($locales as $locale) {
                    $result = RetrievalEvaluator::evaluate($staging, $locale, RetrievalEvaluator::load($directory, $locale), 5, VertexEmbeddingClient::semanticRatio());
                    $this->line(sprintf('[%s] questions: %d, recall@5: %.3f, MRR: %.3f', $locale, $result['questions'], $result['recall'], $result['mrr']));
                    if ($result['recall'] < $minRecall) {
                        $below[] = $locale;
                    }
                }
                if ($below !== []) {
                    throw new RuntimeException(sprintf('Recall@5 is below %s for: %s.', $this->option('min-recall'), implode(', ', $below)));
                }
            };
        }

        $result = $index->rebuild(GuideChunks::all($this->commit()), $validate);
        $this->info(sprintf('Index rebuilt — %d documents (%s, embedding mode: %s)', $result['documents'], $result['swap'], DocsSearchIndex::embeddingMode()));
        if ($result['warning'] !== null) {
            $this->warn($result['warning']);
        }

        return self::SUCCESS;
    }

    private function commit(): string
    {
        if ($this->option('commit')) {
            return (string) $this->option('commit');
        }

        $process = new Process(['git', 'describe', '--always', '--dirty', '--abbrev=40'], base_path());
        $process->run();

        return $process->isSuccessful() ? trim($process->getOutput()) : 'unknown';
    }
}

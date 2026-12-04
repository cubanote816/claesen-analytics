<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Documentation\Rag\DocsSearchIndex;
use App\Support\Documentation\Rag\GuideChunks;
use App\Support\Documentation\Rag\MeilisearchClient;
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
        {--commit= : Commit recorded in every chunk (default: the current Git commit, -dirty when the tree has changes)}';

    protected $description = 'Sync the in-app user guide chunks into the Meilisearch docs index (incremental)';

    public function handle(): int
    {
        try {
            $client = MeilisearchClient::fromConfig();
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

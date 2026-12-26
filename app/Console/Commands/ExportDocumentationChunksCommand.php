<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Documentation\Rag\GuideChunks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * CLA-726: writes every in-app user guide as RAG chunks (JSON Lines, one chunk per anchored
 * section, sorted by id). Same guides, translations, access rules and commit → same bytes.
 * Contract: docs/rag/README.md.
 */
class ExportDocumentationChunksCommand extends Command
{
    protected $signature = 'docs:export-chunks
        {--output= : File to write (default: storage/app/docs/chunks.jsonl)}
        {--commit= : Commit recorded in every chunk (default: the current Git commit, -dirty when the tree has changes)}';

    protected $description = 'Export the in-app user guides as RAG chunks (JSON Lines)';

    public function handle(): int
    {
        $output = (string) ($this->option('output') ?: storage_path('app/docs/chunks.jsonl'));
        $chunks = GuideChunks::all($this->commit());

        $lines = array_map(
            fn (array $chunk): string => json_encode($chunk, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $chunks,
        );

        File::ensureDirectoryExists(dirname($output));
        File::put($output, implode("\n", $lines)."\n");

        $this->info(sprintf('%d chunks written to %s', count($chunks), $output));

        return self::SUCCESS;
    }

    private function commit(): string
    {
        if ($this->option('commit')) {
            return (string) $this->option('commit');
        }

        // A tree with uncommitted changes is marked `-dirty`: its chunks are not that commit's.
        $process = new Process(['git', 'describe', '--always', '--dirty', '--abbrev=40'], base_path());
        $process->run();

        return $process->isSuccessful() ? trim($process->getOutput()) : 'unknown';
    }
}

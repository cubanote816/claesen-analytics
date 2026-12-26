<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * CLA-880 — data files (PHP, config, images, docs) must not carry the execute
 * bit. 31 tracked files were 100755, so even a permission step that keeps the
 * existing x bit (`rwX`) would still ship them executable. Only real
 * executables are allowed. The working-tree mode follows the git mode on
 * checkout, so this guards CI and every local checkout alike.
 */
class NoExecutableDataFilesTest extends TestCase
{
    /** Directories that only hold application code and data. */
    private const ROOTS = [
        'app', 'bootstrap/app.php', 'config', 'database', 'lang', 'Modules',
        'public/assets', 'public/img', 'resources', 'routes', 'storage/app/public/.gitignore',
    ];

    /** Directory names never scanned (dependencies, build output). */
    private const SKIP_DIRS = ['node_modules', 'vendor', '.git'];

    public function test_no_data_file_is_executable(): void
    {
        if (DIRECTORY_SEPARATOR !== '/') {
            $this->markTestSkipped('File modes are only meaningful on POSIX filesystems.');
        }

        $root = dirname(__DIR__, 2);
        $executable = [];

        foreach (self::ROOTS as $relative) {
            $path = $root.'/'.$relative;

            if (is_file($path)) {
                if ($this->isExecutable($path)) {
                    $executable[] = $relative;
                }

                continue;
            }

            if (! is_dir($path)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new \RecursiveCallbackFilterIterator(
                    new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
                    fn (\SplFileInfo $file): bool => ! ($file->isDir() && in_array($file->getFilename(), self::SKIP_DIRS, true)),
                ),
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && ! $file->isLink() && ! str_ends_with($file->getFilename(), '.sh') && $this->isExecutable($file->getPathname())) {
                    $executable[] = substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }

        sort($executable);

        $this->assertSame([], $executable, "These data files are executable; clear the bit with `git update-index --chmod=-x <file>` and `chmod a-x <file>`:\n".implode("\n", $executable));
    }

    private function isExecutable(string $path): bool
    {
        return (fileperms($path) & 0o111) !== 0;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Documentation\ModuleDocumentationCoverage;
use Illuminate\Console\Command;

/** CLA-795: fast local run of the module documentation guard that CI runs as a test. */
class CheckModuleDocumentationCommand extends Command
{
    protected $signature = 'docs:check-modules {--root= : Repository root to check (default: this application)}';

    protected $description = 'Check that every module has a user guide or a recorded exemption, and an inventory row';

    public function handle(): int
    {
        $root = (string) ($this->option('root') ?: base_path());
        $problems = ModuleDocumentationCoverage::problems($root);

        if ($problems === []) {
            $count = count(ModuleDocumentationCoverage::modules($root));
            $this->info("All {$count} modules have a user guide or a recorded exemption.");

            return self::SUCCESS;
        }

        foreach ($problems as $problem) {
            $this->line($problem);
        }
        $this->error(count($problems).' problems. See docs/ai/module-documentation.md, "Every module has a guide".');

        return self::FAILURE;
    }
}

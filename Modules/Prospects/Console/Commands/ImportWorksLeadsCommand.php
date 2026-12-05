<?php

declare(strict_types=1);

namespace Modules\Prospects\Console\Commands;

use Illuminate\Console\Command;
use Modules\Prospects\Services\WorksLeadImporter;

/**
 * CLA-622 (OPP-031) — the step that was missing from the chain.
 *
 * `WorksLeadImporter` has existed since CLA-612 and **nothing called it**. The
 * ingestion marked award notices as works awards and stopped there, so fetching
 * awards never produced a lead: every lead in dev was imported by hand. A
 * schedule that only fetches cannot fill a call list.
 *
 * It lives here and not in the ingestion command on purpose: Opportunities knows
 * which notices are works awards, Prospects knows what a lead is, and the
 * importer is the bridge. Putting it in the fetch would make one module do the
 * other's job.
 */
class ImportWorksLeadsCommand extends Command
{
    protected $signature = 'prospects:import-works-leads';

    protected $description = 'Turn the award notices marked as works awards into callable leads.';

    public function handle(WorksLeadImporter $importer): int
    {
        $result = $importer->import();

        $this->info(sprintf(
            'Works leads imported: %d (skipped, no published winner: %d).',
            $result['leads'],
            $result['skipped_without_winner'],
        ));

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace Modules\BertelsCafca\Console\Commands;

use Illuminate\Console\Command;
use Modules\BertelsCafca\Models\BertelsMirrorSyncRun;
use Modules\BertelsCafca\Services\BertelsCafcaMirrorService;

class SyncBertelsCafcaMirrorCommand extends Command
{
    protected $signature = 'bertels:sync-cafca-mirror
                            {--dry-run : Read and count each table; write nothing and record no run}
                            {--full : Also mirror closed projects (one-off history load; the daily run reads active projects only)}
                            {--source=scheduled : Trigger source recorded on the run (scheduled|manual)}
                            {--triggered-by= : User ID that triggered a manual run}';

    protected $description = "Mirror Electro Bertels' CAFCA projects, clients, employees and CAFCASYSTEM users (read only on CAFCA).";

    public function handle(BertelsCafcaMirrorService $service): int
    {
        if (! $service->isConfigured()) {
            $this->error('DB_DATABASE_SQLSRV_BERTELS is not set: no CAFCA database is configured for Electro Bertels. Nothing was read or written.');

            return self::FAILURE;
        }

        try {
            if ($this->option('dry-run')) {
                $this->info('Dry run: nothing is written.');
                foreach ($service->dryRun((bool) $this->option('full')) as $table => $count) {
                    $this->line("{$table}: {$count}");
                }

                return self::SUCCESS;
            }

            $source = $this->option('source') === BertelsMirrorSyncRun::SOURCE_MANUAL
                ? BertelsMirrorSyncRun::SOURCE_MANUAL
                : BertelsMirrorSyncRun::SOURCE_SCHEDULED;
            $triggeredBy = $this->option('triggered-by');

            $run = $service->sync(
                $source,
                $triggeredBy !== null && $triggeredBy !== '' ? (int) $triggeredBy : null,
                (bool) $this->option('full'),
            );
        } catch (\Throwable $e) {
            $this->error('Bertels CAFCA mirror failed: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($run === null) {
            $this->warn('Skipped: another Bertels CAFCA mirror run is already in progress.');

            return self::SUCCESS;
        }

        $this->info('Bertels CAFCA mirror completed.');

        return self::SUCCESS;
    }
}

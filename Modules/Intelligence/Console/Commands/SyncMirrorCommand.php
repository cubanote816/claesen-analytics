<?php

namespace Modules\Intelligence\Console\Commands;

use Illuminate\Console\Command;
use Modules\Intelligence\Services\SyncMirrorDataService;

class SyncMirrorCommand extends Command
{
    protected $signature = 'intelligence:sync-mirror
                            {--full      : Sync all historical data (not just last 6 months)}
                            {--force     : Skip confirmation prompt (use with --full in CI/scripts)}
                            {--materials : Sync the entire material catalog only}
                            {--relations : Sync CAFCA clients/relations only}
                            {--projects  : Sync ALL projects (active and inactive) and the client groups only}
                            {--deliveries : Sync CAFCA relation_delivery (client site addresses) only}
                            {--estimates : Sync CAFCA estimate items (offer lines) only}
                            {--source=scheduled : Trigger source recorded on the sync run (scheduled|manual)}
                            {--triggered-by= : User ID that triggered a manual sync}';

    protected $description = 'Synchronize legacy CAFCA data to local MySQL mirror tables.';

    public function handle(SyncMirrorDataService $syncService)
    {
        $full = $this->option('full');

        if ($this->option('materials')) {
            $this->info('Deep-Syncing ALL materials from catalog...');
            $syncService->syncMaterials(true);
            $this->info('Materials sync finished.');
            return;
        }

        if ($this->option('relations')) {
            $this->info('Syncing CAFCA clients (relation table)...');
            $syncService->syncRelations();
            $this->info('Relations sync finished. Count: ' . \Modules\Performance\Models\Mirror\MirrorRelation::count());
            return;
        }

        if ($this->option('projects')) {
            // CLA-910: what the sports-site classifier needs, without the heavy
            // history (labor, invoices, costs, materials, estimates). SELECT only.
            $this->info('Syncing ALL CAFCA projects and client groups...');
            $syncService->syncProjectsAndClientGroups();
            $this->info('Projects sync finished. Count: ' . \Modules\Performance\Models\Mirror\MirrorProject::count()
                . ' · client groups: ' . \Modules\Intelligence\Models\MirrorRelationGroup::count());
            return;
        }

        if ($this->option('deliveries')) {
            $this->info('Syncing CAFCA relation_delivery (client site addresses)...');
            $syncService->syncRelationDeliveries();
            $this->info('Deliveries sync finished. Count: ' . \Modules\Performance\Models\Mirror\MirrorRelationDelivery::count());
            return;
        }

        if ($this->option('estimates')) {
            $this->info('Syncing CAFCA estimate items (offer lines)...');
            $this->warn('AUDITOR GATE: Confirm estimate_item column mapping before syncing production data.');
            $syncService->syncEstimateItems($full);
            $this->info('Estimate items sync finished. Count: ' . \Modules\Performance\Models\Mirror\MirrorEstimateItem::count());
            return;
        }

        if ($full && !$this->option('force') && !$this->confirm('This will sync the entire historical database. Are you sure?')) {
            return;
        }

        // Warn if labor sync will be skipped due to the configured time window
        if (!$syncService->isLaborSyncAllowed()) {
            $schedule = app(\Modules\Intelligence\Services\BiConfigService::class)
                ->get('labor_sync_schedule', []);
            $this->warn(sprintf(
                'Labor sync will be SKIPPED — current time (Brussels) is outside the safe window (%s – %s). '
                . 'followup_labor_analytical is locked during CAFCA production hours.',
                $schedule['start'] ?? '?',
                $schedule['end']   ?? '?'
            ));
        }

        $triggeredBy = $this->option('triggered-by');

        $syncService->syncAll(
            $full,
            $this->option('source'),
            $triggeredBy !== null ? (int) $triggeredBy : null
        );
        $this->info('Mirror Sync Finished Successfully.');
    }
}

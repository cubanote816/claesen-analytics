<?php

namespace Modules\FieldOps\Console\Commands;

use Illuminate\Console\Command;
use Modules\FieldOps\Services\ComplexRelationDeliverySyncService;
use Modules\FieldOps\Services\ComplexSportsReviewService;
use Throwable;

class SyncComplexesFromRelationDeliveriesCommand extends Command
{
    protected $signature = 'fieldops:sync-complexes-from-relation-deliveries';

    protected $description = 'Import/update Complex records from CAFCA relation_delivery rows already mirrored locally, linked to an already-synced FoClient. Afterwards every non-deleted complex without a manual decision is classified (group A–G, review reason) from the mirror, only to propose «To review».';

    public function handle(ComplexRelationDeliverySyncService $service, ComplexSportsReviewService $review): int
    {
        $this->info('Syncing FieldOps complexes from mirrored CAFCA relation_delivery...');

        $count = $service->sync();

        $this->info("Done. {$count} complex(es) processed.");

        $this->classifyComplexes($review);

        return self::SUCCESS;
    }

    /**
     * CLA-912 (S14 (5), owner decision 027 point 5): ALL non-deleted complexes without a manual decision are classified
     * at night, new and existing alike, through the same service as `fieldops:classify-sports-facilities --apply`. It
     * stores only the group and the review reason: never `is_sports_facility` (nothing is hidden by itself), never
     * `decided_*`, never `version` / `updated_at`. A complex with a manual decision is skipped. A complex whose signal
     * is no longer C/E gets its reason cleared and so leaves «To review». A failure here is reported and logged but
     * does not fail the sync: the complexes are already saved.
     */
    private function classifyComplexes(ComplexSportsReviewService $review): void
    {
        try {
            $result = $review->classifyAndStore(write: true);
        } catch (Throwable $e) {
            report($e);
            $this->warn('The complexes were synced but could not be classified: '.$e->getMessage());

            return;
        }

        $this->info(sprintf(
            '%d complex(es) considered, %d skipped (manual decision), %d changed, %d to review (none hidden).',
            $result->considered,
            $result->skippedManual,
            $result->written,
            $result->toReview,
        ));
    }
}

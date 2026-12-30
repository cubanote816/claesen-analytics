<?php

namespace Modules\FieldOps\Console\Commands;

use Illuminate\Console\Command;
use Modules\FieldOps\Services\ComplexRelationDeliverySyncService;
use Modules\FieldOps\Services\ComplexSportsReviewService;
use Throwable;

class SyncComplexesFromRelationDeliveriesCommand extends Command
{
    protected $signature = 'fieldops:sync-complexes-from-relation-deliveries';

    protected $description = 'Import/update Complex records from CAFCA relation_delivery rows already mirrored locally, linked to an already-synced FoClient. Complexes created by this run are classified (group A–G, review reason) from the mirror.';

    public function handle(ComplexRelationDeliverySyncService $service, ComplexSportsReviewService $review): int
    {
        $this->info('Syncing FieldOps complexes from mirrored CAFCA relation_delivery...');

        $count = $service->sync();

        $this->info("Done. {$count} complex(es) processed.");

        $this->classifyNewComplexes($service->createdComplexIds(), $review);

        return self::SUCCESS;
    }

    /**
     * CLA-912 (S14 (5)): ONLY the complexes this run created are classified; existing ones are never reclassified at
     * night (that is `fieldops:classify-sports-facilities --apply`, by hand). They stay sports facilities; group C/E
     * ones land in «To review». A failure here is reported but does not fail the sync: the complexes are already saved.
     *
     * @param  list<int>  $createdIds
     */
    private function classifyNewComplexes(array $createdIds, ComplexSportsReviewService $review): void
    {
        if ($createdIds === []) {
            return;
        }

        try {
            $result = $review->classifyAndStore(write: true, onlyComplexIds: $createdIds);
        } catch (Throwable $e) {
            report($e);
            $this->warn('The new complexes were saved but could not be classified: '.$e->getMessage());

            return;
        }

        $this->info(sprintf(
            '%d new complex(es) classified, %d to review (none hidden).',
            $result->written,
            $result->toReview,
        ));
    }
}

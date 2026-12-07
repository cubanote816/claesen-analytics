<?php

declare(strict_types=1);

namespace Modules\Opportunities\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\TenderNedClient;
use Modules\Opportunities\Services\TenderNedRecordMapper;
use Modules\Opportunities\Support\TedCpvScope;
use Throwable;

/**
 * Fetches one year of TenderNed's OCDS dataset, filters it client-side by
 * Claesen's CPV scope (the dataset carries no server-side CPV filter), and
 * maps each matching record into the foundation entities. Not registered on
 * the scheduler and not dispatched from any boot-time or provider code;
 * dispatching it is a separate, manually authorized operational decision.
 */
class FetchTenderNedNoticesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly int $year) {}

    public function handle(TenderNedClient $client): void
    {
        $source = OpportunitySource::firstOrCreate(
            ['namespace' => 'tenderned'],
            ['name' => 'TenderNed', 'is_enabled' => true]
        );

        $mapper = new TenderNedRecordMapper($source);

        foreach ($client->fetchYear($this->year) as $record) {
            $classificationId = $record['tender']['classification']['id'] ?? '';

            if (! TedCpvScope::matches($classificationId)) {
                continue;
            }

            try {
                DB::transaction(static fn () => $mapper->map($record));
            } catch (Throwable $exception) {
                Log::warning('Opportunities: failed to map a TenderNed record, continuing with the rest of the batch.', [
                    'ocid' => $record['ocid'] ?? null,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }
    }
}

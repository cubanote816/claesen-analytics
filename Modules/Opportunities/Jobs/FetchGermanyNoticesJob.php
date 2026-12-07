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
use Modules\Opportunities\Services\GermanyClient;
use Modules\Opportunities\Services\GermanyRecordMapper;
use Modules\Opportunities\Support\TedCpvScope;
use Throwable;

/**
 * Fetches one year of Germany's OCDS dataset, filters it client-side by
 * Claesen's CPV scope (the dataset carries no server-side CPV filter), and
 * maps each matching record into the foundation entities. Not registered on
 * the scheduler and not dispatched from any boot-time or provider code;
 * dispatching it is a separate, manually authorized operational decision.
 *
 * Unlike FetchTenderNedNoticesJob's filter (which reads the tender-level
 * classification field), this job checks every tender.items[] entry --
 * Germany's real data never populates the tender-level field TenderNed
 * reads (verified 0/220,220 real 2024 records; see
 * GermanyRecordMapper::cpvCodes()).
 */
class FetchGermanyNoticesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly int $year) {}

    public function handle(GermanyClient $client): void
    {
        $source = OpportunitySource::firstOrCreate(
            ['namespace' => 'germany'],
            ['name' => 'Germany (BeschA / öffentlichevergabe.de)', 'is_enabled' => true]
        );

        $mapper = new GermanyRecordMapper($source);

        foreach ($client->fetchYear($this->year) as $record) {
            if (! $this->matchesScope($record)) {
                continue;
            }

            try {
                DB::transaction(static fn () => $mapper->map($record));
            } catch (Throwable $exception) {
                Log::warning('Opportunities: failed to map a Germany record, continuing with the rest of the batch.', [
                    'ocid' => $record['ocid'] ?? null,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function matchesScope(array $record): bool
    {
        foreach ($record['tender']['items'] ?? [] as $item) {
            $id = $item['classification']['id'] ?? null;

            if ($id !== null && TedCpvScope::matches($id)) {
                return true;
            }
        }

        return false;
    }
}

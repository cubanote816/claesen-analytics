<?php

declare(strict_types=1);

namespace Modules\Opportunities\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\NrwClient;
use Modules\Opportunities\Services\NrwNoticeMapper;

/**
 * Fetches the current evergabe.nrw.de opendata batch and maps every notice
 * in Claesen's CPV scope into the foundation entities. Not registered on the
 * scheduler and not dispatched from any boot-time or provider code;
 * dispatching it is a separate, manually authorized operational decision.
 * Per-entry resilience (a single malformed notice must not lose the rest of
 * the batch) lives inside NrwNoticeMapper::mapBatch() itself, since this
 * connector's client returns one ZIP blob rather than a list of notices --
 * unlike FetchTedNoticesJob, there is no per-notice loop here to wrap.
 */
class FetchNrwNoticesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(NrwClient $client): void
    {
        $source = OpportunitySource::firstOrCreate(
            ['namespace' => 'nrw'],
            ['name' => 'Vergabemarktplatz NRW', 'is_enabled' => true]
        );

        $batch = $client->fetchBatch();

        (new NrwNoticeMapper($source))->mapBatch($batch);
    }
}

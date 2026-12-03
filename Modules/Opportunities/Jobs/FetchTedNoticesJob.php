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
use Modules\Opportunities\Services\TedClient;
use Modules\Opportunities\Services\TedNoticeMapper;
use Modules\Opportunities\Support\TedBuyerCountries;
use Modules\Opportunities\Support\TedCpvScope;
use Throwable;

/**
 * Fetches TED notices in Claesen's CPV and buyer-country scope and maps each
 * one into the foundation entities. Not registered on the scheduler and not
 * dispatched from any boot-time or provider code; dispatching it is a
 * separate, manually authorized operational decision.
 */
class FetchTedNoticesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const FIELDS = [
        'publication-number', 'notice-title', 'publication-date',
        'total-value', 'total-value-cur',
        'buyer-name', 'buyer-identifier', 'buyer-country',
        'classification-cpv',
        'deadline-receipt-tender-date-lot', 'deadline-receipt-tender-time-lot',
        'links', 'form-type',
    ];

    /**
     * TED's `scope=ACTIVE` is an internal publication-state flag, not "has an
     * open deadline" — a naive query with no date filter returns notices
     * years old (CLA-574, empirically observed: a real 50-notice batch
     * spanned 2016-2017). This filter is a hard correctness rule, not a
     * tunable business window: a tender past its own deadline can never be
     * bid on, regardless of how the recency window is eventually chosen.
     * Syntax verified against the real TED Search API (CLA-574): a bare
     * ISO date is rejected with pattern 'YYYYMMDD|today([+-]N)'; `today()`
     * is resolved server-side, so no date needs to be computed here.
     */
    private const DEADLINE_FILTER = 'deadline-receipt-tender-date-lot>=today()';

    public function __construct(private readonly int $limit = 50) {}

    public function handle(TedClient $client): void
    {
        $source = OpportunitySource::firstOrCreate(
            ['namespace' => 'ted'],
            ['name' => 'TED (Tenders Electronic Daily)', 'is_enabled' => true]
        );

        $query = TedCpvScope::expertQuery()
            .' AND '.TedBuyerCountries::expertQuery()
            .' AND '.self::DEADLINE_FILTER;
        $response = $client->search($query, self::FIELDS, $this->limit, 'ACTIVE');

        $mapper = new TedNoticeMapper($source);

        foreach ($response['notices'] ?? [] as $notice) {
            try {
                DB::transaction(static fn () => $mapper->map($notice));
            } catch (Throwable $exception) {
                Log::warning('Opportunities: failed to map a TED notice, continuing with the rest of the batch.', [
                    'publication-number' => $notice['publication-number'] ?? null,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }
    }
}

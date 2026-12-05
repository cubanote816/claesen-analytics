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
use InvalidArgumentException;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\TedClient;
use Modules\Opportunities\Services\TedNoticeMapper;
use Modules\Opportunities\Support\TedBuyerCountries;
use Modules\Opportunities\Support\TedCpvScope;
use Throwable;

/**
 * CLA-606 (OPP-019) — fetches TED contract *award* notices (form-type=result)
 * inside Claesen's CPV and buyer-country scope, which is the only place TED
 * publishes the winner. FetchTedNoticesJob cannot cover this: it filters on a
 * submission deadline that must still be in the future, and an open tender has
 * no winner yet. Verified live on 2026-09-26: 4/4 real award notices carried
 * winner-name. Before this job the column existed but was never populated
 * from TED (measured: 0 of 100 real notices).
 *
 * `since` is a required constructor argument and has no default on purpose.
 * For a competition, CLA-574 established a hard correctness rule — a tender
 * past its own deadline can never be bid on — so the date filter there is not
 * a business choice. An award has no such rule: how far back to look is a
 * business window, and this class refuses to invent one silently. The caller
 * states it, in TED's own YYYYMMDD syntax.
 *
 * Not registered on the scheduler and not dispatched from any boot-time or
 * provider code; dispatching it is a separate, manually authorized
 * operational decision, same as the other connectors.
 */
class FetchTedAwardsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const FIELDS = [
        'publication-number', 'notice-title', 'publication-date',
        'total-value', 'total-value-cur',
        'buyer-name', 'buyer-identifier', 'buyer-country',
        'classification-cpv',
        'links', 'form-type', 'winner-name',
    ];

    /**
     * CLA-625 — TED's maximum page size, the same ceiling the works job uses.
     */
    private const PAGE_SIZE = 250;

    public function __construct(
        private readonly string $since,
        private readonly int $limit = 100,
        // A knob so the ceiling is explicit and a test can drive the paging loop
        // without a 250-notice fixture. Production never sets it.
        private readonly int $pageSize = self::PAGE_SIZE,
    ) {
        if (preg_match('/^\d{8}$/', $since) !== 1) {
            throw new InvalidArgumentException(
                "since must be a YYYYMMDD date as TED expects it, got [{$since}]."
            );
        }
    }

    public function handle(TedClient $client): void
    {
        $source = OpportunitySource::firstOrCreate(
            ['namespace' => 'ted'],
            ['name' => 'TED (Tenders Electronic Daily)', 'is_enabled' => true]
        );

        $query = TedCpvScope::expertQuery()
            .' AND '.TedBuyerCountries::expertQuery()
            .' AND form-type=result'
            .' AND publication-date>='.$this->since;

        $mapper = new TedNoticeMapper($source);

        // CLA-625 — this job had the same shape as the works one, and the same
        // bug: it asked for a single page and stopped, so a `--limit` larger than
        // 250 was silently cut. `--limit` is the ceiling for one run, so the loop
        // pages towards it.
        $remaining = $this->limit;
        $page = 1;
        $seen = 0;
        $windowTotal = 0;
        $stoppedAtTheCeiling = true;

        while ($remaining > 0) {
            $size = min($this->pageSize, $remaining);

            $response = $client->search($query, self::FIELDS, $size, 'ACTIVE', $page);
            $notices = $response['notices'] ?? [];
            $seen += count($notices);
            $windowTotal = (int) ($response['totalNoticeCount'] ?? $seen);

            foreach ($notices as $notice) {
                try {
                    DB::transaction(static fn () => $mapper->map($notice));
                } catch (Throwable $exception) {
                    Log::warning('Opportunities: failed to map a TED award notice, continuing with the rest of the batch.', [
                        'publication-number' => $notice['publication-number'] ?? null,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            }

            // A short page is the last one, and it also means the read was NOT
            // truncated.
            if (count($notices) < $size) {
                $stoppedAtTheCeiling = false;

                break;
            }

            $remaining -= count($notices);
            $page++;
        }

        // A ceiling that cuts a window short has to say so, and only then.
        if ($stoppedAtTheCeiling && $seen < $windowTotal) {
            Log::warning('Opportunities: the TED awards ingestion stopped at its ceiling, so part of the window was not read.', [
                'since' => $this->since,
                'fetched' => $seen,
                'window_total' => $windowTotal,
                'limit' => $this->limit,
            ]);
        }
    }
}

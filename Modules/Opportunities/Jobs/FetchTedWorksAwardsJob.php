<?php

declare(strict_types=1);

namespace Modules\Opportunities\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\WorksAward;
use Modules\Opportunities\Services\TedClient;
use Modules\Opportunities\Services\TedNoticeMapper;
use Modules\Opportunities\Support\TedBuyerCountries;
use Modules\Opportunities\Support\TedWorksScope;
use Throwable;

/**
 * CLA-610 (OPP-021) — fetches TED contract award notices for the works and
 * design scope (`TedWorksScope`): the contracts whose winner has just taken on
 * a project that will need lighting. The point is not to bid on these; it is
 * to know **who to call** before the lighting package is tendered.
 *
 * Deliberately a separate class from FetchTedAwardsJob, which shares its shape
 * almost line for line. The two ask different questions: FetchTedAwardsJob
 * finds lighting work Claesen could bid on, this one builds a list of people
 * to call. Parameterising one class by "meaning" would make that difference
 * invisible. The module made the same call keeping the Germany and TenderNed
 * connectors apart rather than sharing a base. The duplication is plumbing.
 *
 * `since` is required and has no default, same reason as FetchTedAwardsJob: a
 * window over awards is a business choice with no correctness rule behind it.
 *
 * Not registered on the scheduler and not dispatched from any boot-time or
 * provider code; dispatching it is a separate, manually authorized
 * operational decision.
 *
 * **Declared consequence, not an oversight:** these notices are ingested under
 * the same `ted` source namespace as the lighting ones, because a source is
 * the identity of an external feed and both come from TED -- sharing it is
 * what keeps one publication-number from becoming two Opportunities. The cost
 * is that the review workspace now lists both families mixed, which the
 * deferred destination decision (ticket decision C) is meant to resolve.
 */
class FetchTedWorksAwardsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const PAGE_SIZE = 250;

    private const FIELDS = [
        'publication-number', 'notice-title', 'publication-date',
        'total-value', 'total-value-cur',
        'buyer-name', 'buyer-identifier', 'buyer-country',
        'classification-cpv',
        'links', 'form-type', 'winner-name', 'winner-identifier',
    ];

    public function __construct(
        private readonly string $since,
        private readonly int $limit = 100,
        // CLA-622 — a knob so the ceiling is explicit and a test can drive the
        // paging loop without a 250-notice fixture. Production never sets it.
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

        $query = TedWorksScope::expertQuery()
            .' AND '.TedBuyerCountries::expertQuery()
            .' AND form-type=result'
            .' AND publication-date>='.$this->since;

        $mapper = new TedNoticeMapper($source);

        // CLA-622 — a window is a date range, not one page.
        //
        // This job used to ask for a single page and stop, so `--limit` capped
        // the run silently: measured against the live API, a 30-day window holds
        // **1,666** award notices and one page is 250, so a scheduled run would
        // have fetched 15% of the window and reported success.
        //
        // `$this->limit` keeps its documented meaning — the most notices one run
        // may ingest — and the loop pages towards it. TED honours `page` with
        // `PAGE_NUMBER` mode; verified live that page 2 shares no notices with
        // page 1.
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
                    DB::transaction(function () use ($mapper, $notice): void {
                        $mapped = $mapper->map($notice);

                        // The marker that makes these notices findable as leads.
                        // The connector knows which scope fetched them; the stored
                        // data does not. See WorksAward.
                        WorksAward::firstOrCreate(
                            ['opportunity_notice_id' => $mapped->id],
                            ['observed_at' => CarbonImmutable::now()],
                        );
                    });
                } catch (Throwable $exception) {
                    Log::warning('Opportunities: failed to map a TED works award notice, continuing with the rest of the batch.', [
                        'publication-number' => $notice['publication-number'] ?? null,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            }

            // A short page is the last one, whatever `totalNoticeCount` says:
            // the count moves while a window is being read, and TED does not
            // promise to page out as many notices as it counts. It also means the
            // read was NOT truncated, which is why it clears the flag below.
            if (count($notices) < $size) {
                $stoppedAtTheCeiling = false;

                break;
            }

            $remaining -= count($notices);
            $page++;
        }

        // CLA-622 — a ceiling that truncates has to say so, and only then. The
        // run that read a single page reported success while fetching 15% of its
        // window, and nothing anywhere said a word. Warning on any shortfall
        // would be the opposite mistake: a short page already means the window
        // was read to its end.
        if ($stoppedAtTheCeiling && $seen < $windowTotal) {
            Log::warning('Opportunities: the TED works ingestion stopped at its ceiling, so part of the window was not read.', [
                'since' => $this->since,
                'fetched' => $seen,
                'window_total' => $windowTotal,
                'limit' => $this->limit,
            ]);
        }
    }
}

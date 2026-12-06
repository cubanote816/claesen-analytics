<?php

declare(strict_types=1);

namespace Modules\Opportunities\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Opportunities\Models\NoticeAccreditation;
use Modules\Opportunities\Models\NoticeTedReference;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\BosaClient;
use Modules\Opportunities\Services\BosaPublicationMapper;
use Modules\Opportunities\Services\TedWinnerContactParser;
use Modules\Opportunities\Support\TedCpvScope;
use Modules\Opportunities\Support\WinnerContact;
use Throwable;

/**
 * CLA-727 — DEMO-ONLY manual connector for Belgium's BOSA e-Procurement
 * portal (unofficial, "unverified-contract" API). Not registered on the
 * scheduler and not dispatched from any boot-time or provider code; internal
 * use only, no redistribution.
 *
 * The query is broad on purpose: BOSA matches the CPV subtree, and scoring
 * (not ingestion) is exact, so there is NO client-side CPV filter here
 * (unlike TenderNed).
 *
 * TED overlap (S3): `publicationReferenceNumbersTED` holds BOSA references,
 * not TED numbers, so it is only a hint that a TED publication exists. The
 * TED publication number lives in the detail's `versions[].notice.publicationId`;
 * the publication is skipped only when one of those equals the
 * external_process_id of an existing TED Opportunity.
 *
 * Award winners (T4): for award subtypes only, the detail's latest
 * `versions[*].notice.xmlContent` (eForms) is parsed with TedWinnerContactParser
 * and the winning company is handed to the mapper at creation time. A detail
 * already fetched for the TED dedupe is reused, so a publication is never
 * fetched twice. A missing/garbled detail or XML never fails the record.
 *
 * Required erkenning (CLA-750): `dossier.accreditations` (category => class)
 * is written to NoticeAccreditation for every mapped publication, new or
 * already existing, so re-running the fetch backfills. A TED duplicate has no
 * BOSA notice and writes nothing.
 */
class FetchBosaNoticesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private readonly CarbonImmutable $since,
        private readonly ?CarbonImmutable $until = null,
        private readonly ?int $limit = null,
    ) {}

    public const LOCK_KEY = 'opportunities:bosa-fetch';

    /**
     * Worst-case duration of one run. The lock is not renewed, so the TTL must
     * outlive the longest run: a full backfill is thousands of requests spaced
     * at least 1 s apart (S5), plus a detail call per award/TED-referenced
     * record and backoff, which can exceed 1 h. 6 h covers it with margin; a
     * run must never take longer, or a second run could overlap and break the
     * per-client 1 s floor. Always released in `finally`.
     */
    public const LOCK_TTL_SECONDS = 6 * 3600;

    public function handle(BosaClient $client): void
    {
        // S5: overlapping manual runs would defeat the 1 s floor (it is per client).
        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_TTL_SECONDS);

        if (! $lock->get()) {
            Log::warning('Opportunities: a BOSA fetch is already running; skipping this run without making any request.');

            return;
        }

        try {
            $this->ingest($client);
        } finally {
            $lock->release();
        }
    }

    private function ingest(BosaClient $client): void
    {
        $source = OpportunitySource::firstOrCreate(
            ['namespace' => 'bosa'],
            ['name' => 'BOSA e-Procurement (demo)', 'is_enabled' => true]
        );

        $mapper = new BosaPublicationMapper($source);

        $filters = [
            'publicationDateFrom' => $this->since->format('Y-m-d'),
            'publicationDateTo' => ($this->until ?? CarbonImmutable::now())->format('Y-m-d'),
            'cpvCodes' => TedCpvScope::CODES,
        ];

        $counts = ['fetched' => 0, 'ingested' => 0, 'skipped_ted_duplicate' => 0, 'failed' => 0];

        foreach ($client->publications($filters, $this->limit) as $publication) {
            $counts['fetched']++;

            try {
                $detail = null;

                if ($this->hasTedReferences($publication)) {
                    $detail = $client->detail((string) $publication['publicationWorkspaceId']);

                    if ($this->isTedDuplicate($detail)) {
                        $counts['skipped_ted_duplicate']++;

                        continue;
                    }
                }

                $winner = $this->winner($client, $publication, $detail);

                DB::transaction(function () use ($mapper, $publication, $winner, $detail): void {
                    $notice = $mapper->map($publication, $winner);

                    // Also for a notice that already existed: a re-fetch backfills.
                    $this->storeAccreditations($notice, $publication);
                    $this->storeTedReferences($notice, $publication, $detail);
                });
                $counts['ingested']++;
            } catch (Throwable $exception) {
                $counts['failed']++;

                Log::warning('Opportunities: failed to map a BOSA publication, continuing with the rest of the batch.', [
                    'publicationWorkspaceId' => $publication['publicationWorkspaceId'] ?? null,
                    'exception' => $exception::class,
                ]);
            }
        }

        Log::info('Opportunities: BOSA ingestion finished.', $counts);
    }

    /**
     * Idempotent (firstOrCreate on notice + category). Never throws and logs
     * only the exception class and the workspace id: an unusable entry is
     * skipped, never the record.
     *
     * @param  array<string, mixed>  $publication
     */
    private function storeAccreditations(OpportunityNotice $notice, array $publication): void
    {
        $accreditations = $publication['dossier']['accreditations'] ?? null;

        if (! is_array($accreditations) || $accreditations === [] || array_is_list($accreditations)) {
            return;
        }

        $skipped = 0;

        foreach ($accreditations as $category => $class) {
            $category = strtoupper(trim((string) $category));

            if (preg_match('/^[A-Z0-9]{1,16}$/', $category) !== 1 || ! is_int($class) || $class < 1 || $class > 8) {
                $skipped++;

                continue;
            }

            try {
                NoticeAccreditation::firstOrCreate(
                    ['opportunity_notice_id' => $notice->id, 'category' => $category],
                    ['class' => $class, 'observed_at' => CarbonImmutable::now()],
                );
            } catch (Throwable $exception) {
                $skipped++;

                Log::warning('Opportunities: could not store a BOSA required erkenning; the notice is kept.', [
                    'publicationWorkspaceId' => $publication['publicationWorkspaceId'] ?? null,
                    'exception' => $exception::class,
                ]);
            }
        }

        if ($skipped > 0) {
            Log::info('Opportunities: skipped unusable BOSA erkenning entries.', [
                'publicationWorkspaceId' => $publication['publicationWorkspaceId'] ?? null,
                'skipped' => $skipped,
            ]);
        }
    }

    /**
     * CLA-753 T1a — keeps the TED publication numbers of the detail the TED
     * dedupe already fetched; never fetches a detail for this alone.
     * Idempotent, never throws, logs only the exception class.
     *
     * @param  array<string, mixed>  $publication
     * @param  array<string, mixed>|null  $detail
     */
    private function storeTedReferences(OpportunityNotice $notice, array $publication, ?array $detail): void
    {
        if ($detail === null) {
            return;
        }

        foreach ($this->tedNumbers($detail) as $number) {
            if (preg_match(NoticeTedReference::PATTERN, $number) !== 1) {
                continue;
            }

            try {
                NoticeTedReference::firstOrCreate(
                    ['opportunity_notice_id' => $notice->id, 'publication_number' => $number],
                    ['observed_at' => CarbonImmutable::now()],
                );
            } catch (Throwable $exception) {
                Log::warning('Opportunities: could not store a BOSA TED reference; the notice is kept.', [
                    'publicationWorkspaceId' => $publication['publicationWorkspaceId'] ?? null,
                    'exception' => $exception::class,
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return list<string>
     */
    private function tedNumbers(array $detail): array
    {
        return collect($detail['versions'] ?? [])
            ->map(static fn (array $version): mixed => $version['notice']['publicationId'] ?? null)
            ->filter(static fn (mixed $id): bool => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $publication
     */
    private function hasTedReferences(array $publication): bool
    {
        return ! empty($publication['publicationReferenceNumbersTED']) && ! empty($publication['publicationWorkspaceId']);
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function isTedDuplicate(array $detail): bool
    {
        $tedNumbers = $this->tedNumbers($detail);

        if ($tedNumbers === []) {
            return false;
        }

        return Opportunity::query()
            ->whereIn('external_process_id', $tedNumbers)
            ->whereHas('source', static fn ($query) => $query->where('namespace', 'ted'))
            ->exists();
    }

    /**
     * Awards only. Never throws: any problem leaves the winner null and the
     * notice is created anyway. Logs the workspace id and exception class only,
     * never messages, XML, names or contact data.
     *
     * @param  array<string, mixed>  $publication
     * @param  array<string, mixed>|null  $detail  already fetched for the TED dedupe, if any
     */
    private function winner(BosaClient $client, array $publication, ?array $detail): ?WinnerContact
    {
        $subtype = isset($publication['noticeSubType']) ? (string) $publication['noticeSubType'] : null;
        $workspaceId = $publication['publicationWorkspaceId'] ?? null;

        if (! BosaPublicationMapper::isAward($subtype) || empty($workspaceId)) {
            return null;
        }

        try {
            $detail ??= $client->detail((string) $workspaceId);

            $xml = $this->latestXml($detail);
            // First winning company in document order, exactly what TED stores
            // (TedNoticeMapper takes the first winner-name / winner-identifier).
            $winner = $xml === null ? null : (new TedWinnerContactParser)->parse($xml);
        } catch (Throwable $exception) {
            Log::warning('Opportunities: could not read the BOSA award winner; the notice is created without one.', [
                'publicationWorkspaceId' => $workspaceId,
                'exception' => $exception::class,
            ]);

            return null;
        }

        if ($winner === null) {
            Log::info('Opportunities: BOSA award has no readable winner; the notice is created without one.', [
                'publicationWorkspaceId' => $workspaceId,
            ]);
        }

        return $winner;
    }

    /**
     * eForms XML of the latest version (highest `version`; later entry wins a tie).
     *
     * @param  array<string, mixed>  $detail
     */
    private function latestXml(array $detail): ?string
    {
        $latest = null;
        $latestVersion = PHP_INT_MIN;

        foreach ($detail['versions'] ?? [] as $version) {
            $xml = $version['notice']['xmlContent'] ?? null;

            if (! is_array($version) || ! is_string($xml) || trim($xml) === '') {
                continue;
            }

            $number = is_numeric($version['version'] ?? null) ? (int) $version['version'] : 0;

            if ($number >= $latestVersion) {
                $latest = $xml;
                $latestVersion = $number;
            }
        }

        return $latest;
    }
}

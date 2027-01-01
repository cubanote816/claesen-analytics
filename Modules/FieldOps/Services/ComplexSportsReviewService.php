<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Support\SportsSignalGroup;
use Modules\FieldOps\Support\SportsSignalReport;
use Modules\FieldOps\Support\SportsStoreResult;

/**
 * CLA-912 (019 phase 2, PR5): stores what ComplexSportsSignalClassifier proposed — the group A–G
 * (`sports_facility_erp_group`) and, only for the groups that go to «To review» (C and E), the reason code
 * (`sports_facility_review_reason`). Nothing else.
 *
 * - It NEVER writes `is_sports_facility`: a new or classified complex stays a sports facility until a person
 *   decides otherwise (owner's rule: nothing is hidden automatically, least of all by name).
 * - It NEVER touches a complex with a manual decision (`sports_facility_decided_at` not null): the manual
 *   decision always wins, also when it is made between reading and writing (the UPDATE repeats the condition).
 * - It does not bump `version` nor `updated_at`: the group and the reason are backoffice data that no API shows,
 *   so a technician's pending offline changes are not affected.
 * - It reads only local tables (through the classifier) and never queries the ERP.
 *
 * «To review» = a review reason and no manual decision (see Complex::scopeToReview()). Confirming a complex goes
 * through ComplexSportsFacilityService::setForComplexes(), which records the decision and so takes it out.
 */
class ComplexSportsReviewService
{
    private const CHUNK = 500;

    public function __construct(private readonly ComplexSportsSignalClassifier $classifier) {}

    /**
     * Classify and store (or only count, when `$write` is false).
     *
     * @param  array<int, int>|null  $onlyComplexIds  null = every complex (`--apply` and the nightly sync, S14 (5)); a list = only those (no caller today)
     */
    public function classifyAndStore(bool $write, ?array $onlyComplexIds = null): SportsStoreResult
    {
        return $this->store($this->classifier->classify(), $write, $onlyComplexIds);
    }

    /** @param  array<int, int>|null  $onlyComplexIds */
    public function store(SportsSignalReport $report, bool $write, ?array $onlyComplexIds = null): SportsStoreResult
    {
        $only = $onlyComplexIds === null ? null : array_flip(array_map('intval', $onlyComplexIds));

        $current = Complex::query()
            ->when($only !== null, fn ($query) => $query->whereIn('id', array_keys($only)))
            ->toBase()
            ->get(['id', 'sports_facility_erp_group', 'sports_facility_review_reason', 'sports_facility_decided_at'])
            ->keyBy('id');

        $considered = $skippedManual = $unchanged = $planned = $toReview = 0;
        $plannedByGroup = array_fill_keys(SportsSignalGroup::values(), 0);
        /** @var array<string, array{group: string, reason: ?string, ids: list<int>}> $buckets */
        $buckets = [];

        foreach ($report->signals() as $signal) {
            $row = $current->get($signal->complexId);
            if ($row === null || ($only !== null && ! isset($only[$signal->complexId]))) {
                continue;
            }
            $considered++;

            if ($row->sports_facility_decided_at !== null) {
                $skippedManual++;

                continue;
            }

            $group = $signal->group->value;
            $reason = $signal->group->proposedMark() === SportsSignalGroup::MARK_REVIEW ? $signal->reason : null;
            if ($reason !== null) {
                $toReview++;
            }

            if ($row->sports_facility_erp_group === $group && $row->sports_facility_review_reason === $reason) {
                $unchanged++;

                continue;
            }

            $planned++;
            $plannedByGroup[$group]++;
            $buckets[$group."\0".$reason] ??= ['group' => $group, 'reason' => $reason, 'ids' => []];
            $buckets[$group."\0".$reason]['ids'][] = $signal->complexId;
        }

        $written = $write ? $this->write($buckets) : 0;

        return new SportsStoreResult($write, $considered, $skippedManual, $unchanged, $planned, $written, $toReview, $plannedByGroup);
    }

    /** @param  array<string, array{group: string, reason: ?string, ids: list<int>}>  $buckets */
    private function write(array $buckets): int
    {
        return DB::transaction(function () use ($buckets): int {
            $written = 0;

            foreach ($buckets as $bucket) {
                foreach (array_chunk($bucket['ids'], self::CHUNK) as $ids) {
                    // Only these two columns, and only where nobody has decided by hand in the meantime.
                    $written += DB::table('fo_complexes')
                        ->whereIn('id', $ids)
                        ->whereNull('sports_facility_decided_at')
                        ->update([
                            'sports_facility_erp_group' => $bucket['group'],
                            'sports_facility_review_reason' => $bucket['reason'],
                        ]);
                }
            }

            return $written;
        });
    }
}

<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Support\AddressText;

/**
 * CLA-938 (019 phase 3, R1; owner decisions S18 (1) and (2)): the one place that marks a complex as the duplicate
 * of another and unmarks it.
 *
 * The mark is three plain columns (`duplicate_of_complex_id` = the complex that stays, plus who/when), independent of
 * `is_sports_facility`: a duplicate is hidden from the LightAtlas map (list and detail map) and left out of «To review»;
 * unmarking restores everything as it was. Nothing is moved, merged or deleted, the CAFCA sync never writes these
 * columns and the API cannot. Marking is allowed across different clients.
 *
 * Rules (every refusal is a ValidationException on `duplicate_of_complex_id`, nothing is written):
 *  - a complex cannot be its own duplicate;
 *  - neither complex may be soft-deleted;
 *  - no chains, no cycles: the kept complex cannot itself be a duplicate, and a complex that others are marked as
 *    duplicates of cannot become a duplicate (unmark those first);
 *  - S18 (1): when BOTH complexes have equipment (active fields, poles or electrical boards) the person must first
 *    choose which one stays and empty the other one: the service refuses and never moves anything. When at most one
 *    side has equipment either direction is allowed, including hiding the complex that has equipment; impactFor()
 *    tells the backoffice what the duplicate's equipment hidden with it is, so it can warn first.
 *
 * Marking again against the same kept complex changes nothing (who/when of the first mark stay); against another
 * one it re-points the mark, after the same checks.
 *
 * It writes with one UPDATE that does not go through the model: `version` is not bumped, so the offline changes a
 * technician still has pending (`expected_version`) are saved, not rejected.
 */
class ComplexDuplicateService
{
    public const ERROR_KEY = 'duplicate_of_complex_id';

    public function __construct(
        private readonly ComplexCountsService $counts,
        private readonly ComplexSportsFacilityService $sports,
    ) {}

    /**
     * Mark `$duplicate` as the duplicate of `$kept`, recording who and when. One transaction.
     *
     * @throws ValidationException when a rule above is broken
     */
    public function markAsDuplicate(Complex $duplicate, Complex $kept, User $by): Complex
    {
        DB::transaction(function () use ($duplicate, $kept, $by): void {
            if ($duplicate->getKey() === $kept->getKey()) {
                $this->refuse('A site cannot be marked as a duplicate of itself.');
            }

            // Lock both rows and judge the state as it is now, not the one the caller loaded.
            /** @var \Illuminate\Support\Collection<int, Complex> $rows */
            $rows = Complex::withTrashed()
                ->whereKey([$duplicate->getKey(), $kept->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $dup = $rows->get($duplicate->getKey());
            $stay = $rows->get($kept->getKey());

            if ($dup === null || $stay === null || $dup->trashed() || $stay->trashed()) {
                $this->refuse('A deleted site cannot be marked as a duplicate or kept as the main site.');
            }

            if ($dup->duplicate_of_complex_id === $stay->getKey()) {
                return; // already marked against this site: keep the original who/when
            }

            if ($stay->duplicate_of_complex_id !== null) {
                $this->refuse('The site that stays is already a duplicate of another site. Unmark it first, or choose the main site instead.');
            }

            if (Complex::query()->where('duplicate_of_complex_id', $dup->getKey())->exists()) {
                $this->refuse('Other sites are marked as duplicates of this site. Unmark them first, or choose another site to stay.');
            }

            $equipment = $this->equipmentTotals([$dup->getKey(), $stay->getKey()]);
            if ($equipment[$dup->getKey()] > 0 && $equipment[$stay->getKey()] > 0) {
                $this->refuse(
                    'Both sites have equipment (fields, poles or electrical boards). Choose which site stays and move or remove '
                    .'the equipment of the other one first; nothing is moved or deleted automatically.'
                );
            }

            $now = now();
            Complex::query()
                ->whereKey($dup->getKey())
                ->toBase()
                ->update([
                    'duplicate_of_complex_id' => $stay->getKey(),
                    'duplicate_marked_by_user_id' => $by->getKey(),
                    'duplicate_marked_at' => $now,
                    'updated_at' => $now,
                ]);
        });

        return $duplicate->refresh();
    }

    /**
     * Remove the duplicate mark (and its who/when): the complex is what it was before, the sports decision and the
     * stored review proposal untouched. One transaction.
     *
     * @return bool false when the complex was not a duplicate (nothing written)
     */
    public function unmark(Complex $complex, User $by): bool
    {
        return DB::transaction(function () use ($complex, $by): bool {
            $now = now();

            return Complex::withTrashed()
                ->whereKey($complex->getKey())
                ->whereNotNull('duplicate_of_complex_id')
                ->toBase()
                ->update([
                    'duplicate_of_complex_id' => null,
                    'duplicate_marked_by_user_id' => null,
                    'duplicate_marked_at' => null,
                    'updated_at' => $now,
                ]) > 0;
        });
    }

    /**
     * Other complexes at the same address: same normalised street AND same normalised zipcode (case, accents and
     * punctuation ignored). Leaves out the complex itself, soft-deleted complexes and complexes already marked as
     * duplicates; the client does not matter (most duplicates belong to another client). A complex without street
     * or without zipcode has no candidates: an empty value would match every other empty one.
     *
     * @return Collection<int, Complex> ordered by name
     */
    public function candidatesFor(Complex $complex): Collection
    {
        $street = AddressText::normalize((string) $complex->street);
        $zipcode = AddressText::normalize((string) $complex->zipcode);

        if ($street === '' || $zipcode === '') {
            return new Collection;
        }

        $ids = Complex::query()
            ->notDuplicates()
            ->whereKeyNot($complex->getKey())
            ->whereNotNull('street')
            ->whereNotNull('zipcode')
            ->toBase()
            ->get(['id', 'street', 'zipcode'])
            ->filter(fn (object $row): bool => AddressText::normalize((string) $row->street) === $street
                && AddressText::normalize((string) $row->zipcode) === $zipcode)
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return new Collection;
        }

        return Complex::query()->with('client:id,name')->whereKey($ids)->orderBy('name')->orderBy('id')->get();
    }

    /**
     * What each complex holds, for the warning shown before marking it (its equipment is hidden from LightAtlas with
     * it; nothing is deleted and unmarking brings everything back). The counts of
     * ComplexSportsFacilityService::impactFor() plus `equipment` = fields + poles + electrical boards.
     *
     * @param  array<int, int>  $complexIds
     * @return array<int, array{terrains: int, structures: int, electrical_boards: int, open_requests: int, open_work_orders: int, equipment: int}>
     */
    public function impactFor(array $complexIds): array
    {
        $impact = $this->sports->impactFor($complexIds);

        foreach ($impact as $id => $counts) {
            $impact[$id]['equipment'] = $counts['terrains'] + $counts['structures'] + $counts['electrical_boards'];
        }

        return $impact;
    }

    /**
     * Active fields + poles + electrical boards per complex (archived fields and soft-deleted rows do not count),
     * with the same counting rules as the lists and the map.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function equipmentTotals(array $ids): array
    {
        $terrains = $this->counts->terrains($ids);
        $structures = $this->counts->structures($ids);
        $boards = $this->counts->boards($ids);

        $totals = [];
        foreach ($ids as $id) {
            $totals[$id] = (int) ($terrains[$id] ?? 0) + (int) ($structures[$id] ?? 0) + (int) ($boards[$id] ?? 0);
        }

        return $totals;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages([self::ERROR_KEY => $message]);
    }
}

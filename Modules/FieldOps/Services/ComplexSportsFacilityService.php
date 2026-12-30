<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\Complex;

/**
 * CLA-906 (019 phase 1): the one place that decides whether a complex is a sports facility.
 *
 * The decision is a plain column (`fo_complexes.is_sports_facility`) with who/when of the last manual
 * decision. Nothing is deleted when a complex is hidden, and the CAFCA sync never writes these columns,
 * so a manual decision always wins.
 */
class ComplexSportsFacilityService
{
    public function __construct(
        private readonly ComplexCountsService $counts,
        private readonly ComplexMapService $maps,
    ) {}

    /**
     * Mark complexes as sports facility (true) or not (false), recording who decided and when.
     * One transaction: either every complex changes or none does.
     *
     * A single UPDATE on purpose: it does not go through the model, so `version` is not bumped and the
     * offline changes a technician still has pending (`expected_version`) are saved, not rejected.
     * Soft-deleted complexes are left alone.
     *
     * @param  array<int, int>  $complexIds
     * @return int Number of complexes written.
     */
    public function setForComplexes(array $complexIds, bool $isSportsFacility, User $decidedBy): int
    {
        $complexIds = array_values(array_unique(array_map('intval', $complexIds)));

        if ($complexIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($complexIds, $isSportsFacility, $decidedBy): int {
            $now = now();

            return Complex::query()
                ->whereIn('id', $complexIds)
                ->toBase()
                ->update([
                    'is_sports_facility' => $isSportsFacility,
                    'sports_facility_decided_by_user_id' => $decidedBy->getKey(),
                    'sports_facility_decided_at' => $now,
                    'updated_at' => $now,
                ]);
        });
    }

    /**
     * What a complex holds, for the warning shown before hiding it (nothing is deleted; showing it
     * again brings everything back). Counts every open work order whoever it is assigned to.
     *
     * @param  array<int, int>  $complexIds
     * @return array<int, array{terrains: int, structures: int, electrical_boards: int, open_requests: int, open_work_orders: int}>
     */
    public function impactFor(array $complexIds): array
    {
        $complexIds = array_values(array_unique(array_map('intval', $complexIds)));

        if ($complexIds === []) {
            return [];
        }

        $terrains = $this->counts->terrains($complexIds);
        $structures = $this->counts->structures($complexIds);
        $workOrders = $this->counts->openWorkOrders($complexIds, null);
        $requests = $this->maps->openRequestCountsForComplexes($complexIds);
        $boards = $this->boardCounts($complexIds);

        $impact = [];
        foreach ($complexIds as $id) {
            $impact[$id] = [
                'terrains' => (int) ($terrains[$id] ?? 0),
                'structures' => (int) ($structures[$id] ?? 0),
                'electrical_boards' => (int) ($boards[$id] ?? 0),
                'open_requests' => (int) ($requests[$id] ?? 0),
                'open_work_orders' => (int) ($workOrders[$id] ?? 0),
            ];
        }

        return $impact;
    }

    /**
     * Electrical boards per complex, counted once however many of the four links reach the complex
     * (direct, through a terrain, through a structure it owns, through a legacy structure).
     *
     * @param  array<int, int>  $ids
     * @return \Illuminate\Support\Collection<int, int>
     */
    private function boardCounts(array $ids)
    {
        $alive = fn () => DB::table('fo_electrical_boards as eb')->whereNull('eb.deleted_at');

        $direct = $alive()
            ->join('fo_complex_electrical_board as ceb', 'ceb.electrical_board_id', '=', 'eb.id')
            ->whereIn('ceb.complex_id', $ids)
            ->select('ceb.complex_id as complex_id', 'eb.id as board_id');

        $viaTerrain = $alive()
            ->join('fo_electrical_board_terrain as ebt', 'ebt.electrical_board_id', '=', 'eb.id')
            ->join('fo_terrains as t', 't.id', '=', 'ebt.terrain_id')
            ->whereNull('t.deleted_at')
            ->whereIn('t.complex_id', $ids)
            ->select('t.complex_id as complex_id', 'eb.id as board_id');

        $viaOwnedStructure = $alive()
            ->join('fo_electrical_board_structure as ebs', 'ebs.electrical_board_id', '=', 'eb.id')
            ->join('fo_structures as s', 's.id', '=', 'ebs.structure_id')
            ->whereNull('s.deleted_at')
            ->whereIn('s.complex_id', $ids)
            ->select('s.complex_id as complex_id', 'eb.id as board_id');

        $viaLegacyStructure = $alive()
            ->join('fo_electrical_board_structure as ebs', 'ebs.electrical_board_id', '=', 'eb.id')
            ->join('fo_structures as s', 's.id', '=', 'ebs.structure_id')
            ->whereNull('s.deleted_at')
            ->whereNull('s.complex_id')
            ->join('fo_structure_terrain as st', 'st.structure_id', '=', 's.id')
            ->join('fo_terrains as t', 't.id', '=', 'st.terrain_id')
            ->whereNull('t.deleted_at')
            ->whereIn('t.complex_id', $ids)
            ->select('t.complex_id as complex_id', 'eb.id as board_id');

        $pairs = $direct->union($viaTerrain)->union($viaOwnedStructure)->union($viaLegacyStructure);

        return DB::query()
            ->fromSub($pairs, 'pairs')
            ->groupBy('pairs.complex_id')
            ->selectRaw('pairs.complex_id as complex_id, count(distinct pairs.board_id) as c')
            ->pluck('c', 'complex_id');
    }
}

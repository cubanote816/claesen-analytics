<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\Luminaire;

/**
 * Conteos por complejo para la UI (lista y encabezados), calculados por lote con
 * consultas agrupadas — nunca una subconsulta por fila.
 *
 * Solo cuenta bajo los complejos que el caller ya pudo ver (los IDs vienen del query
 * con scope de tenant); no aplica scope de tenant por su cuenta. Las work orders
 * abiertas sí replican la regla de visibilidad de MaintenanceWorkOrderController::assigned():
 * admin/super_admin ven todas, el resto solo las asignadas a su empleado.
 */
class ComplexCountsService
{
    /**
     * @param  array<int, int>  $complexIds
     * @return array<int, array{terrains: int, structures: int, luminaires: int, open_work_orders: int}>
     */
    public function forComplexes(array $complexIds, User $user): array
    {
        $counts = [];
        foreach ($complexIds as $id) {
            $counts[$id] = ['terrains' => 0, 'structures' => 0, 'luminaires' => 0, 'open_work_orders' => 0];
        }

        if ($complexIds === []) {
            return $counts;
        }

        foreach ($this->terrains($complexIds) as $id => $n) {
            $counts[$id]['terrains'] = (int) $n;
        }
        foreach ($this->structures($complexIds) as $id => $n) {
            $counts[$id]['structures'] = (int) $n;
        }
        foreach ($this->luminaires($complexIds) as $id => $n) {
            $counts[$id]['luminaires'] = (int) $n;
        }
        foreach ($this->openWorkOrders($complexIds, $user) as $id => $n) {
            $counts[$id]['open_work_orders'] = (int) $n;
        }

        return $counts;
    }

    /** @param array<int, int> $ids */
    public function terrains(array $ids)
    {
        return $this->terrainCountsQuery($ids)->pluck('c', 'complex_id');
    }

    /**
     * Active fields per complex as a grouped query (`complex_id`, `c`). Without ids it covers every complex, so a
     * list can LEFT JOIN it and show the count of each row with no query per row (CLA-908).
     *
     * @param  array<int, int>|null  $ids
     */
    public function terrainCountsQuery(?array $ids = null): Builder
    {
        $query = DB::table('fo_terrains')
            ->whereNull('deleted_at')
            ->whereNull('archived_at');

        return $this->restrictTo($query, 'complex_id', $ids)
            ->groupBy('complex_id')
            ->selectRaw('complex_id, count(*) as c');
    }

    /** @param array<int, int> $ids */
    public function structures(array $ids)
    {
        return $this->structureCountsQuery($ids)->pluck('c', 'complex_id');
    }

    /**
     * Poles per complex (owned, or legacy ones reached through a field) as a grouped query (`complex_id`, `c`).
     * Without ids it covers every complex.
     *
     * @param  array<int, int>|null  $ids
     */
    public function structureCountsQuery(?array $ids = null): Builder
    {
        $owned = DB::table('fo_structures as s')
            ->whereNull('s.deleted_at')
            ->select('s.complex_id as complex_id', 's.id as structure_id');
        $this->restrictTo($owned, 's.complex_id', $ids);

        $legacy = DB::table('fo_structure_terrain as st')
            ->join('fo_terrains as t', 't.id', '=', 'st.terrain_id')
            ->join('fo_structures as s', 's.id', '=', 'st.structure_id')
            ->whereNull('s.complex_id')
            ->whereNull('t.deleted_at')
            ->whereNull('s.deleted_at')
            ->select('t.complex_id as complex_id', 's.id as structure_id');
        $this->restrictTo($legacy, 't.complex_id', $ids);

        $pairs = $owned->union($legacy);

        return DB::query()
            ->fromSub($pairs, 'pairs')
            ->groupBy('pairs.complex_id')
            ->selectRaw('pairs.complex_id as complex_id, count(distinct pairs.structure_id) as c');
    }

    /**
     * Electrical boards per complex, counted once however many of the four links reach the complex
     * (direct, through a field, through a pole it owns, through a legacy pole).
     *
     * @param  array<int, int>  $ids
     */
    public function boards(array $ids)
    {
        return $this->boardCountsQuery($ids)->pluck('c', 'complex_id');
    }

    /**
     * Same as boards(), as a grouped query (`complex_id`, `c`). Without ids it covers every complex.
     *
     * @param  array<int, int>|null  $ids
     */
    public function boardCountsQuery(?array $ids = null): Builder
    {
        $alive = fn () => DB::table('fo_electrical_boards as eb')->whereNull('eb.deleted_at');

        $direct = $alive()
            ->join('fo_complex_electrical_board as ceb', 'ceb.electrical_board_id', '=', 'eb.id')
            ->select('ceb.complex_id as complex_id', 'eb.id as board_id');
        $this->restrictTo($direct, 'ceb.complex_id', $ids);

        $viaTerrain = $alive()
            ->join('fo_electrical_board_terrain as ebt', 'ebt.electrical_board_id', '=', 'eb.id')
            ->join('fo_terrains as t', 't.id', '=', 'ebt.terrain_id')
            ->whereNull('t.deleted_at')
            ->select('t.complex_id as complex_id', 'eb.id as board_id');
        $this->restrictTo($viaTerrain, 't.complex_id', $ids);

        $viaOwnedStructure = $alive()
            ->join('fo_electrical_board_structure as ebs', 'ebs.electrical_board_id', '=', 'eb.id')
            ->join('fo_structures as s', 's.id', '=', 'ebs.structure_id')
            ->whereNull('s.deleted_at')
            ->select('s.complex_id as complex_id', 'eb.id as board_id');
        $this->restrictTo($viaOwnedStructure, 's.complex_id', $ids);

        $viaLegacyStructure = $alive()
            ->join('fo_electrical_board_structure as ebs', 'ebs.electrical_board_id', '=', 'eb.id')
            ->join('fo_structures as s', 's.id', '=', 'ebs.structure_id')
            ->whereNull('s.deleted_at')
            ->whereNull('s.complex_id')
            ->join('fo_structure_terrain as st', 'st.structure_id', '=', 's.id')
            ->join('fo_terrains as t', 't.id', '=', 'st.terrain_id')
            ->whereNull('t.deleted_at')
            ->select('t.complex_id as complex_id', 'eb.id as board_id');
        $this->restrictTo($viaLegacyStructure, 't.complex_id', $ids);

        $pairs = $direct->union($viaTerrain)->union($viaOwnedStructure)->union($viaLegacyStructure);

        return DB::query()
            ->fromSub($pairs, 'pairs')
            ->groupBy('pairs.complex_id')
            ->selectRaw('pairs.complex_id as complex_id, count(distinct pairs.board_id) as c');
    }

    /** Restrict a branch to some complexes, or (no ids) to the rows that belong to a complex at all. */
    private function restrictTo(Builder $query, string $column, ?array $ids): Builder
    {
        return $ids === null ? $query->whereNotNull($column) : $query->whereIn($column, $ids);
    }

    private function luminaires(array $ids)
    {
        $owned = DB::table('fo_luminaires as l')
            ->join('fo_luminaire_frames as f', 'f.id', '=', 'l.luminaire_frame_id')
            ->join('fo_luminaire_frame_structure as fs', 'fs.luminaire_frame_id', '=', 'f.id')
            ->join('fo_structures as s', 's.id', '=', 'fs.structure_id')
            ->whereIn('s.complex_id', $ids)
            ->whereNull('l.deleted_at')
            ->whereNull('l.removed_at')
            ->whereNotNull('l.active_position_id')
            ->whereNull('f.deleted_at')
            ->whereNull('s.deleted_at')
            ->select('s.complex_id as complex_id', 'l.id as luminaire_id');

        $legacy = DB::table('fo_luminaires as l')
            ->join('fo_luminaire_frames as f', 'f.id', '=', 'l.luminaire_frame_id')
            ->join('fo_luminaire_frame_structure as fs', 'fs.luminaire_frame_id', '=', 'f.id')
            ->join('fo_structures as s', 's.id', '=', 'fs.structure_id')
            ->join('fo_structure_terrain as st', 'st.structure_id', '=', 's.id')
            ->join('fo_terrains as t', 't.id', '=', 'st.terrain_id')
            ->whereNull('s.complex_id')
            ->whereIn('t.complex_id', $ids)
            ->whereNull('l.deleted_at')
            ->whereNull('l.removed_at')
            ->whereNotNull('l.active_position_id')
            ->whereNull('f.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('t.deleted_at')
            ->select('t.complex_id as complex_id', 'l.id as luminaire_id');

        $pairs = $owned->union($legacy);

        return DB::query()
            ->fromSub($pairs, 'pairs')
            ->groupBy('pairs.complex_id')
            ->selectRaw('pairs.complex_id as complex_id, count(distinct pairs.luminaire_id) as c')
            ->pluck('c', 'complex_id');
    }

    /**
     * @param  array<int, int>  $ids
     * @param  User|null  $user  null = every open order, whoever it is assigned to (hide-impact warning).
     */
    public function openWorkOrders(array $ids, ?User $user)
    {
        $openWorkOrders = function (Builder $q) use ($user): Builder {
            $q->whereNull('wo.deleted_at')
                ->whereNotIn('wo.status', [
                    MaintenanceWorkOrderStatus::COMPLETED->value,
                    MaintenanceWorkOrderStatus::CANCELLED->value,
                ]);

            if ($user !== null && ! $user->hasAnyRole(['super_admin', 'admin'])) {
                $q->where('wo.assigned_employee_id', $user->employee_id ?: '__unlinked__');
            }

            return $q;
        };

        $luminaireBase = fn () => $openWorkOrders(DB::table('fo_maintenance_work_orders as wo'))
            ->where('wo.maintainable_type', Luminaire::class)
            ->join('fo_luminaires as l', 'l.id', '=', 'wo.maintainable_id')
            ->whereNull('l.deleted_at')
            ->join('fo_luminaire_frames as f', 'f.id', '=', 'l.luminaire_frame_id')
            ->join('fo_luminaire_frame_structure as fs', 'fs.luminaire_frame_id', '=', 'f.id')
            ->join('fo_structures as s', 's.id', '=', 'fs.structure_id')
            ->whereNull('f.deleted_at')
            ->whereNull('s.deleted_at');

        $viaLuminaireOwned = $luminaireBase()
            ->whereIn('s.complex_id', $ids)
            ->select('s.complex_id as complex_id', 'wo.id as work_order_id');

        $viaLuminaireLegacy = $luminaireBase()
            ->whereNull('s.complex_id')
            ->join('fo_structure_terrain as st', 'st.structure_id', '=', 's.id')
            ->join('fo_terrains as t', 't.id', '=', 'st.terrain_id')
            ->whereIn('t.complex_id', $ids)
            ->whereNull('t.deleted_at')
            ->select('t.complex_id as complex_id', 'wo.id as work_order_id');

        $boardBase = fn () => $openWorkOrders(DB::table('fo_maintenance_work_orders as wo'))
            ->where('wo.maintainable_type', ElectricalBoard::class)
            ->join('fo_electrical_boards as eb', 'eb.id', '=', 'wo.maintainable_id')
            ->whereNull('eb.deleted_at');

        $viaBoardComplex = $boardBase()
            ->join('fo_complex_electrical_board as ceb', 'ceb.electrical_board_id', '=', 'eb.id')
            ->whereIn('ceb.complex_id', $ids)
            ->select('ceb.complex_id as complex_id', 'wo.id as work_order_id');

        $viaBoardTerrain = $boardBase()
            ->join('fo_electrical_board_terrain as ebt', 'ebt.electrical_board_id', '=', 'eb.id')
            ->join('fo_terrains as t', 't.id', '=', 'ebt.terrain_id')
            ->whereNull('t.deleted_at')
            ->whereIn('t.complex_id', $ids)
            ->select('t.complex_id as complex_id', 'wo.id as work_order_id');

        $viaBoardStructureOwned = $boardBase()
            ->join('fo_electrical_board_structure as ebs', 'ebs.electrical_board_id', '=', 'eb.id')
            ->join('fo_structures as s', 's.id', '=', 'ebs.structure_id')
            ->whereNull('s.deleted_at')
            ->whereIn('s.complex_id', $ids)
            ->select('s.complex_id as complex_id', 'wo.id as work_order_id');

        $viaBoardStructureLegacy = $boardBase()
            ->join('fo_electrical_board_structure as ebs', 'ebs.electrical_board_id', '=', 'eb.id')
            ->join('fo_structures as s', 's.id', '=', 'ebs.structure_id')
            ->whereNull('s.deleted_at')
            ->whereNull('s.complex_id')
            ->join('fo_structure_terrain as st', 'st.structure_id', '=', 's.id')
            ->join('fo_terrains as t', 't.id', '=', 'st.terrain_id')
            ->whereNull('t.deleted_at')
            ->whereIn('t.complex_id', $ids)
            ->select('t.complex_id as complex_id', 'wo.id as work_order_id');

        $pairs = $viaLuminaireOwned
            ->union($viaLuminaireLegacy)
            ->union($viaBoardComplex)
            ->union($viaBoardTerrain)
            ->union($viaBoardStructureOwned)
            ->union($viaBoardStructureLegacy);

        return DB::query()
            ->fromSub($pairs, 'pairs')
            ->groupBy('pairs.complex_id')
            ->selectRaw('pairs.complex_id as complex_id, count(distinct pairs.work_order_id) as c')
            ->pluck('c', 'complex_id');
    }
}

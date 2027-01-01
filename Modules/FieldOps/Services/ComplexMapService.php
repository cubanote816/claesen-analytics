<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceRequestStatus;
use Modules\FieldOps\Http\Resources\TerrainOutlineResource;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;

/**
 * Light map read-models for LightAtlas (`GET /complexes/map` and `GET /complexes/{complex}/map`).
 *
 * Designed for a fixed O(1) query count regardless of how many complexes, terrains,
 * structures, frames, luminaires, electrical boards, or photos exist.
 */
class ComplexMapService
{
    /**
     * Terminal maintenance request statuses excluded from "open_requests".
     * `resolved` stays open until the client confirms or reopens it.
     *
     * @var list<string>
     */
    private const TERMINAL_REQUEST_STATUSES = [
        MaintenanceRequestStatus::CLOSED->value,
        MaintenanceRequestStatus::REJECTED->value,
        MaintenanceRequestStatus::DUPLICATE->value,
        MaintenanceRequestStatus::CANCELLED->value,
    ];

    public function __construct(
        private readonly FieldOpsTenantService $tenants,
        private readonly ComplexCountsService $counts,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUser(User $user): array
    {
        $complexes = $this->tenants
            ->scopeForUser(Complex::query(), $user, Complex::class)
            ->sportsFacilities()
            ->select(['id', 'client_id', 'name', 'city', 'country_code', 'lat', 'lng', 'location_confirmed_at', 'version'])
            ->with('client:id,name')
            ->orderBy('name')
            ->get();

        if ($complexes->isEmpty()) {
            return [];
        }

        $complexIds = $complexes->pluck('id')->all();
        $counts = $this->counts->forComplexes($complexIds, $user);
        $openRequests = $this->openRequestCountsForComplexes($complexIds);

        return $complexes->map(fn (Complex $complex): array => $this->formatComplexMapItem(
            $complex,
            $counts[$complex->id],
            (int) ($openRequests[$complex->id] ?? 0),
        ))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function detailForComplex(Complex $complex, User $user): array
    {
        $complex->loadMissing('client:id,name');
        $counts = $this->counts->forComplexes([$complex->id], $user)[$complex->id];

        $terrains = Terrain::query()
            ->where('complex_id', $complex->id)
            ->notArchived()
            ->with('currentOutline.createdBy')
            ->orderBy('id')
            ->get();

        $activeTerrainIds = $terrains->pluck('id')->all();

        $structures = Structure::query()
            ->where(function ($query) use ($complex): void {
                $query->where('fo_structures.complex_id', $complex->id)
                    ->orWhere(function ($legacy) use ($complex): void {
                        $legacy->whereNull('fo_structures.complex_id')
                            ->whereHas('terrains', fn ($t) => $t->where('fo_terrains.complex_id', $complex->id));
                    });
            })
            ->with([
                'terrains' => fn ($query) => $query->whereNull('fo_terrains.archived_at')->select('fo_terrains.id'),
                'luminaireFrames.luminaires.position',
            ])
            ->orderBy('id')
            ->get();

        $structureIds = $structures->pluck('id')->all();

        $boards = ElectricalBoard::query()
            ->where(function ($query) use ($complex, $structureIds): void {
                $query->whereHas('complexes', fn ($c) => $c->where('fo_complexes.id', $complex->id))
                    ->orWhereHas('terrains', fn ($t) => $t->where('fo_terrains.complex_id', $complex->id))
                    ->when(
                        $structureIds !== [],
                        fn ($inner) => $inner->orWhereHas('structures', fn ($s) => $s->whereIn('fo_structures.id', $structureIds))
                    );
            })
            ->with([
                'structures:id',
                'terrains' => fn ($query) => $query->whereNull('fo_terrains.archived_at')->select('fo_terrains.id'),
            ])
            ->orderBy('id')
            ->get();

        $luminaireIds = $structures
            ->flatMap(fn (Structure $structure) => $structure->luminaireFrames)
            ->flatMap(fn (LuminaireFrame $frame) => $frame->luminaires)
            ->pluck('id')
            ->unique()
            ->values()
            ->all();

        $boardIds = $boards->pluck('id')->all();

        $photoCounts = $this->photoCountsByModel([
            Terrain::class => $activeTerrainIds,
            Structure::class => $structureIds,
            Luminaire::class => $luminaireIds,
            ElectricalBoard::class => $boardIds,
        ]);

        $openRequests = $this->openRequestsForComplex($complex->id, $user);

        return [
            'complex' => $this->formatComplexMapItem($complex, $counts, $openRequests->count()),
            'terrains' => $terrains->map(fn (Terrain $terrain): array => [
                'id' => $terrain->id,
                'version' => (int) ($terrain->version ?? 1),
                'complex_id' => $terrain->complex_id,
                'name' => $terrain->getTranslations('name'),
                'terrain_type_id' => $terrain->terrain_type_id,
                'lat' => $terrain->lat,
                'lng' => $terrain->lng,
                'outline' => $terrain->currentOutline
                    ? (new TerrainOutlineResource($terrain->currentOutline))->resolve()
                    : null,
                'archived_at' => $terrain->archived_at?->toIso8601String(),
                'photos_count' => $photoCounts[Terrain::class][$terrain->id] ?? 0,
            ])->values()->all(),
            'structures' => $structures->map(fn (Structure $structure): array => [
                'id' => $structure->id,
                'version' => (int) ($structure->version ?? 1),
                'code' => $structure->code,
                'complex_id' => $structure->complex_id,
                'structure_type_id' => $structure->structure_type_id,
                'height' => $structure->height,
                'height_cm' => $structure->height_cm,
                'lat' => $structure->lat,
                'lng' => $structure->lng,
                'terrain_ids' => $structure->terrains->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                'photos_count' => $photoCounts[Structure::class][$structure->id] ?? 0,
                'frames' => $structure->luminaireFrames->map(fn (LuminaireFrame $frame): array => [
                    'id' => $frame->id,
                    'version' => (int) ($frame->version ?? 1),
                    'luminaire_frame_type_id' => $frame->luminaire_frame_type_id,
                    'terrain_id' => $frame->terrain_id,
                    'sort_order' => (int) ($frame->sort_order ?? 0),
                    'photos_count' => 0,
                    'luminaires' => $frame->luminaires->map(fn (Luminaire $luminaire): array => [
                        'id' => $luminaire->id,
                        'version' => (int) ($luminaire->version ?? 1),
                        'luminaire_position_id' => $luminaire->luminaire_position_id,
                        'serial_number' => $luminaire->serial_number,
                        'luminaire_type_id' => $luminaire->luminaire_type_id,
                        'terrain_id' => $luminaire->position?->terrain_id ?? $frame->terrain_id,
                        'terrain_override_id' => $luminaire->position?->terrain_id,
                        'frame_position' => $luminaire->position?->frame_position ?? $luminaire->frame_position,
                        'frame_x' => $luminaire->position?->frame_x ?? $luminaire->frame_x,
                        'frame_y' => $luminaire->position?->frame_y ?? $luminaire->frame_y,
                        'position_version' => $luminaire->position?->position_version ?? $luminaire->position_version,
                        'is_current' => $luminaire->active_position_id !== null && $luminaire->removed_at === null,
                        'photos_count' => $photoCounts[Luminaire::class][$luminaire->id] ?? 0,
                    ])->values()->all(),
                ])->values()->all(),
            ])->values()->all(),
            'electrical_boards' => $boards->map(fn (ElectricalBoard $board): array => [
                'id' => $board->id,
                'version' => (int) ($board->version ?? 1),
                'electrical_board_type_id' => $board->electrical_board_type_id,
                'lat' => $board->lat,
                'lng' => $board->lng,
                'structure_ids' => $board->structures->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                'terrain_ids' => $board->terrains->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                'photos_count' => $photoCounts[ElectricalBoard::class][$board->id] ?? 0,
            ])->values()->all(),
            'open_requests' => $openRequests->map(fn (FoMaintenanceRequest $request): array => [
                'id' => $request->id,
                'status' => $request->status instanceof MaintenanceRequestStatus
                    ? $request->status->value
                    : (string) $request->status,
                'maintainable_type' => $request->maintainable_type,
                'maintainable_id' => $request->maintainable_id,
                'category' => $request->category,
                'impact' => $request->impact,
                'created_at' => $request->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  array{terrains: int, structures: int, luminaires: int, open_work_orders: int}  $counts
     * @return array<string, mixed>
     */
    private function formatComplexMapItem(Complex $complex, array $counts, int $openRequests): array
    {
        return [
            'id' => $complex->id,
            'version' => (int) ($complex->version ?? 1),
            'name' => $complex->name,
            'city' => $complex->city,
            'country_code' => $complex->country_code,
            'lat' => $complex->lat,
            'lng' => $complex->lng,
            'location_confirmed_at' => $complex->location_confirmed_at?->toIso8601String(),
            'counts' => $counts,
            'open_requests' => $openRequests,
            // CLA-897: id and name only, same shape as MaintenanceRequestResource.
            'client' => $complex->client
                ? ['id' => $complex->client->id, 'name' => $complex->client->name]
                : null,
        ];
    }

    /**
     * @param  array<int, int>  $complexIds
     * @return Collection<int, int>
     */
    public function openRequestCountsForComplexes(array $complexIds): Collection
    {
        return $this->openRequestCountsQuery($complexIds)->pluck('c', 'complex_id');
    }

    /**
     * Open requests per complex as a grouped query (`complex_id`, `c`). Without ids it covers every complex, so a
     * list (the Sites page of the backoffice) can LEFT JOIN it and show the count of each row without a query per
     * row. A request counts once however many links reach the complex.
     *
     * @param  array<int, int>|null  $complexIds
     */
    public function openRequestCountsQuery(?array $complexIds = null): Builder
    {
        return DB::query()
            ->fromSub($this->openRequestComplexPairsQuery($complexIds), 'pairs')
            ->groupBy('pairs.complex_id')
            ->selectRaw('pairs.complex_id as complex_id, count(distinct pairs.request_id) as c');
    }

    /**
     * @return Collection<int, FoMaintenanceRequest>
     */
    private function openRequestsForComplex(int $complexId, User $user): Collection
    {
        $pairs = $this->openRequestComplexPairsQuery([$complexId]);

        $query = FoMaintenanceRequest::query()
            ->select(['id', 'status', 'maintainable_type', 'maintainable_id', 'category', 'impact', 'created_at'])
            ->whereIn('id', DB::query()->fromSub($pairs, 'pairs')->select('pairs.request_id'))
            ->orderByDesc('id');

        $this->tenants->scopeForUser($query, $user, FoMaintenanceRequest::class);

        return $query->get();
    }

    /**
     * @param  array<int, int>|null  $complexIds  null = every complex
     */
    private function openRequestComplexPairsQuery(?array $complexIds): Builder
    {
        $inComplexes = fn (Builder $query, string $column): Builder => $complexIds === null
            ? $query->whereNotNull($column)
            : $query->whereIn($column, $complexIds);

        $openRequests = fn (): Builder => DB::table('fo_maintenance_requests as mr')
            ->whereNull('mr.deleted_at')
            ->whereNotIn('mr.status', self::TERMINAL_REQUEST_STATUSES);

        $luminaireBase = fn (): Builder => $openRequests()
            ->where('mr.maintainable_type', Luminaire::class)
            ->join('fo_luminaires as l', 'l.id', '=', 'mr.maintainable_id')
            ->whereNull('l.deleted_at')
            ->join('fo_luminaire_frames as f', 'f.id', '=', 'l.luminaire_frame_id')
            ->join('fo_luminaire_frame_structure as fs', 'fs.luminaire_frame_id', '=', 'f.id')
            ->join('fo_structures as s', 's.id', '=', 'fs.structure_id')
            ->whereNull('f.deleted_at')
            ->whereNull('s.deleted_at');

        $viaLuminaireOwned = $luminaireBase()
            ->tap(fn (Builder $q) => $inComplexes($q, 's.complex_id'))
            ->select('s.complex_id as complex_id', 'mr.id as request_id');

        $viaLuminaireLegacy = $luminaireBase()
            ->whereNull('s.complex_id')
            ->join('fo_structure_terrain as st', 'st.structure_id', '=', 's.id')
            ->join('fo_terrains as t', 't.id', '=', 'st.terrain_id')
            ->tap(fn (Builder $q) => $inComplexes($q, 't.complex_id'))
            ->whereNull('t.deleted_at')
            ->select('t.complex_id as complex_id', 'mr.id as request_id');

        $boardBase = fn (): Builder => $openRequests()
            ->where('mr.maintainable_type', ElectricalBoard::class)
            ->join('fo_electrical_boards as eb', 'eb.id', '=', 'mr.maintainable_id')
            ->whereNull('eb.deleted_at');

        $viaBoardComplex = $boardBase()
            ->join('fo_complex_electrical_board as ceb', 'ceb.electrical_board_id', '=', 'eb.id')
            ->tap(fn (Builder $q) => $inComplexes($q, 'ceb.complex_id'))
            ->select('ceb.complex_id as complex_id', 'mr.id as request_id');

        $viaBoardTerrain = $boardBase()
            ->join('fo_electrical_board_terrain as ebt', 'ebt.electrical_board_id', '=', 'eb.id')
            ->join('fo_terrains as t', 't.id', '=', 'ebt.terrain_id')
            ->whereNull('t.deleted_at')
            ->tap(fn (Builder $q) => $inComplexes($q, 't.complex_id'))
            ->select('t.complex_id as complex_id', 'mr.id as request_id');

        $viaBoardStructureOwned = $boardBase()
            ->join('fo_electrical_board_structure as ebs', 'ebs.electrical_board_id', '=', 'eb.id')
            ->join('fo_structures as s', 's.id', '=', 'ebs.structure_id')
            ->whereNull('s.deleted_at')
            ->tap(fn (Builder $q) => $inComplexes($q, 's.complex_id'))
            ->select('s.complex_id as complex_id', 'mr.id as request_id');

        $viaBoardStructureLegacy = $boardBase()
            ->join('fo_electrical_board_structure as ebs', 'ebs.electrical_board_id', '=', 'eb.id')
            ->join('fo_structures as s', 's.id', '=', 'ebs.structure_id')
            ->whereNull('s.deleted_at')
            ->whereNull('s.complex_id')
            ->join('fo_structure_terrain as st', 'st.structure_id', '=', 's.id')
            ->join('fo_terrains as t', 't.id', '=', 'st.terrain_id')
            ->whereNull('t.deleted_at')
            ->tap(fn (Builder $q) => $inComplexes($q, 't.complex_id'))
            ->select('t.complex_id as complex_id', 'mr.id as request_id');

        return $viaLuminaireOwned
            ->union($viaLuminaireLegacy)
            ->union($viaBoardComplex)
            ->union($viaBoardTerrain)
            ->union($viaBoardStructureOwned)
            ->union($viaBoardStructureLegacy);
    }

    /**
     * @param  array<class-string, list<int>>  $idsByModel
     * @return array<class-string, array<int, int>>
     */
    private function photoCountsByModel(array $idsByModel): array
    {
        $nonEmpty = array_filter($idsByModel, fn (array $ids): bool => $ids !== []);

        if ($nonEmpty === []) {
            return [];
        }

        $rows = DB::table('media')
            ->where('collection_name', 'photos')
            ->where(function (Builder $query) use ($nonEmpty): void {
                foreach ($nonEmpty as $modelType => $ids) {
                    $query->orWhere(function (Builder $branch) use ($modelType, $ids): void {
                        $branch->where('model_type', $modelType)
                            ->whereIn('model_id', $ids);
                    });
                }
            })
            ->groupBy('model_type', 'model_id')
            ->selectRaw('model_type, model_id, count(*) as c')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row->model_type][(int) $row->model_id] = (int) $row->c;
        }

        return $counts;
    }
}

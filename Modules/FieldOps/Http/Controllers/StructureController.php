<?php

namespace Modules\FieldOps\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\FieldOps\Http\Requests\StoreStructureRequest;
use Modules\FieldOps\Http\Requests\UpdateStructureRequest;
use Modules\FieldOps\Http\Resources\StructureResource;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\FieldOpsTenantService;
use Modules\FieldOps\Services\StructureHeightSync;

class StructureController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $structures = app(FieldOpsTenantService::class)
            ->scopeForUser(Structure::query(), $request->user(), Structure::class)
            ->with('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media')
            ->when($request->filled('terrain_id'), fn ($q) => $q->whereHas('terrains', fn ($t) => $t->where('fo_terrains.id', $request->integer('terrain_id'))))
            ->when($request->filled('complex_id'), function ($q) use ($request): void {
                $complexId = $request->integer('complex_id');
                $q->where(function ($inner) use ($complexId): void {
                    $inner->where('fo_structures.complex_id', $complexId)
                        ->orWhere(function ($legacy) use ($complexId): void {
                            $legacy->whereNull('fo_structures.complex_id')
                                ->whereHas('terrains', fn ($t) => $t->where('fo_terrains.complex_id', $complexId));
                        });
                });
            })
            ->paginate(50);

        return response()->json([
            'success' => true,
            'data' => StructureResource::collection($structures),
        ]);
    }

    public function show(Structure $structure): JsonResponse
    {
        $structure->load('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media', 'luminaireFrames.luminaires.luminaireType');

        return response()->json([
            'success' => true,
            'data' => new StructureResource($structure),
        ]);
    }

    public function store(StoreStructureRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $terrainIds = $validated['terrain_ids'] ?? null;

        if (($validated['complex_id'] ?? null) === null && is_array($terrainIds) && $terrainIds !== []) {
            $deducedComplexId = Terrain::query()->whereKey($terrainIds[0])->value('complex_id');
            if ($deducedComplexId !== null) {
                $validated['complex_id'] = (int) $deducedComplexId;
            }
        }

        $structureData = StructureHeightSync::applyToPayload(array_merge(
            collect($validated)->except('terrain_ids')->all(),
            ['created_by_user_id' => $request->user()->id],
        ));

        $structure = DB::transaction(function () use ($structureData, $terrainIds) {
            $structure = Structure::create($structureData);

            if (is_array($terrainIds) && $terrainIds !== []) {
                $structure->terrains()->attach($terrainIds);
            }

            return $structure;
        });

        $structure->load('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media');

        return response()->json([
            'success' => true,
            'data' => new StructureResource($structure),
        ], 201);
    }

    public function update(UpdateStructureRequest $request, Structure $structure): JsonResponse
    {
        $validated = $request->validated();
        $structureData = StructureHeightSync::applyToPayload(
            collect($validated)->except('terrain_ids')->all(),
        );

        if (isset($structureData['info'])) {
            $structureData['info'] = array_merge(
                $structure->getTranslations('info'),
                $structureData['info'],
            );
        }

        DB::transaction(function () use ($structure, $structureData, $request, $validated) {
            $structure->update($structureData);

            // Three distinct cases — must check hasKey, not truthiness:
            // absent  → $request->has() is false  → leave pivot untouched
            // null    → explicit null sent         → detach all
            // array   → sync to the given IDs
            if ($request->has('terrain_ids')) {
                $structure->terrains()->sync($validated['terrain_ids'] ?? []);
            }
        });

        $structure->load('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media');

        return response()->json([
            'success' => true,
            'data' => new StructureResource($structure),
        ]);
    }

    public function attachTerrain(Structure $structure, Terrain $terrain): JsonResponse
    {
        $expectedComplexId = $structure->complex_id ?? $structure->terrains()->value('complex_id');

        if ($expectedComplexId !== null && (int) $terrain->complex_id !== (int) $expectedComplexId) {
            throw ValidationException::withMessages([
                'terrain' => [__('fieldops::resource.structures.validation.terrain_same_complex')],
            ]);
        }

        $structure->terrains()->syncWithoutDetaching([$terrain->id]);
        $structure->load('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media');

        return response()->json([
            'success' => true,
            'data' => new StructureResource($structure),
        ]);
    }

    public function detachTerrain(Structure $structure, Terrain $terrain): JsonResponse
    {
        DB::transaction(function () use ($structure, $terrain): void {
            $structure->terrains()->detach($terrain->id);

            // B4 adds terrain_id to fo_luminaire_frames and fo_luminaire_positions;
            // keep cleanup wired and safely guarded until B4 migrates those columns.
            $frameIds = $structure->luminaireFrames()->pluck('fo_luminaire_frames.id');
            if ($frameIds->isNotEmpty()) {
                if (Schema::hasColumn('fo_luminaire_frames', 'terrain_id')) {
                    DB::table('fo_luminaire_frames')
                        ->whereIn('id', $frameIds)
                        ->where('terrain_id', $terrain->id)
                        ->update(['terrain_id' => null]);
                }

                if (Schema::hasColumn('fo_luminaire_positions', 'terrain_id')) {
                    DB::table('fo_luminaire_positions')
                        ->whereIn('luminaire_frame_id', $frameIds)
                        ->where('terrain_id', $terrain->id)
                        ->update(['terrain_id' => null]);
                }
            }
        });

        $structure->load('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media');

        return response()->json([
            'success' => true,
            'data' => new StructureResource($structure),
        ]);
    }

    public function destroy(Structure $structure): Response
    {
        // Soft delete only — fo_structure_terrain.structure_id and
        // fo_luminaire_frame_structure.structure_id both have cascadeOnDelete at DB
        // level, but SoftDeletes does not trigger it. forceDelete() would remove
        // rows in both pivot tables.
        $structure->delete();

        return response()->noContent();
    }
}

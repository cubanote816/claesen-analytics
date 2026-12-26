<?php

namespace Modules\FieldOps\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\FieldOps\Exceptions\OptimisticVersionConflictException;
use Modules\FieldOps\Http\Requests\StoreStructureRequest;
use Modules\FieldOps\Http\Requests\UpdateStructureRequest;
use Modules\FieldOps\Http\Resources\StructureResource;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\FieldOpsTenantService;
use Modules\FieldOps\Services\FrameTerrainService;
use Modules\FieldOps\Services\StructureHeightSync;
use Modules\FieldOps\Support\FieldOpsIdempotency;
use Modules\FieldOps\Support\FieldOpsPagination;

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
            'meta' => FieldOpsPagination::meta($structures),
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
        $clientUuid = $validated['client_uuid'] ?? null;

        if ($existing = FieldOpsIdempotency::resolveExistingForCreate(Structure::class, $clientUuid, $request->user())) {
            if ($existing['status'] === 409) {
                return FieldOpsIdempotency::clientUuidConflictResponse();
            }

            /** @var Structure $structure */
            $structure = $existing['model'];
            $structure->load('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media');

            return response()->json([
                'success' => true,
                'data' => new StructureResource($structure),
            ], 200);
        }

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

        try {
            $structure = DB::transaction(function () use ($structureData, $terrainIds) {
                $structure = Structure::create($structureData);

                if (is_array($terrainIds) && $terrainIds !== []) {
                    $structure->terrains()->attach($terrainIds);
                }

                return $structure;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($existing = FieldOpsIdempotency::resolveExistingForCreate(Structure::class, $clientUuid, $request->user())) {
                if ($existing['status'] === 409) {
                    return FieldOpsIdempotency::clientUuidConflictResponse();
                }

                /** @var Structure $structure */
                $structure = $existing['model'];
                $structure->load('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media');

                return response()->json([
                    'success' => true,
                    'data' => new StructureResource($structure),
                ], 200);
            }

            throw $e;
        }

        $structure->load('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media');

        return response()->json([
            'success' => true,
            'data' => new StructureResource($structure),
        ], 201);
    }

    public function update(UpdateStructureRequest $request, Structure $structure): JsonResponse
    {
        $validated = $request->validated();
        $expectedVersion = array_key_exists('expected_version', $validated) && $validated['expected_version'] !== null
            ? (int) $validated['expected_version']
            : null;
        $structureData = StructureHeightSync::applyToPayload(
            collect($validated)->except(['terrain_ids', 'expected_version'])->all(),
        );

        try {
            $structure = DB::transaction(function () use ($structure, $structureData, $request, $validated, $expectedVersion): Structure {
                $locked = Structure::query()->lockForUpdate()->findOrFail($structure->getKey());
                FieldOpsIdempotency::assertExpectedVersion($locked, $expectedVersion);

                $versionBefore = max((int) ($locked->version ?? 1), 1);

                if (isset($structureData['info'])) {
                    $structureData['info'] = array_merge(
                        $locked->getTranslations('info'),
                        $structureData['info'],
                    );
                }

                $locked->update($structureData);

                // Three distinct cases — must check hasKey, not truthiness:
                // absent  → $request->has() is false  → leave pivot untouched
                // null    → explicit null sent         → detach all
                // array   → sync to the given IDs
                if ($request->has('terrain_ids')) {
                    $previousTerrainIds = $locked->terrains()->pluck('fo_terrains.id')->map(fn ($id): int => (int) $id)->all();
                    $nextTerrainIds = collect($validated['terrain_ids'] ?? [])->map(fn ($id): int => (int) $id)->all();
                    $changes = $locked->terrains()->sync($nextTerrainIds);

                    $detached = array_values(array_diff($previousTerrainIds, $nextTerrainIds));
                    if ($detached !== []) {
                        app(FrameTerrainService::class)->clearDetachedTerrainsForStructure($locked, $detached);
                    }

                    if (FieldOpsIdempotency::syncChanged($changes)) {
                        $locked->bumpVersionIfUnchanged($versionBefore);
                    }
                }

                return $locked;
            });
        } catch (OptimisticVersionConflictException $e) {
            $e->currentModel->load('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media');

            return FieldOpsIdempotency::versionConflictResponse(
                $e->currentModel,
                new StructureResource($e->currentModel),
            );
        }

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

        $structure = DB::transaction(function () use ($structure, $terrain): Structure {
            $locked = Structure::query()->lockForUpdate()->findOrFail($structure->getKey());
            $versionBefore = max((int) ($locked->version ?? 1), 1);
            $changes = $locked->terrains()->syncWithoutDetaching([$terrain->id]);

            if (FieldOpsIdempotency::syncChanged($changes)) {
                $locked->bumpVersionIfUnchanged($versionBefore);
            }

            return $locked;
        });

        $structure->load('structureType', 'accessType', 'safetyType', 'terrains', 'createdBy', 'media');

        return response()->json([
            'success' => true,
            'data' => new StructureResource($structure),
        ]);
    }

    public function detachTerrain(Structure $structure, Terrain $terrain): JsonResponse
    {
        $structure = DB::transaction(function () use ($structure, $terrain): Structure {
            $locked = Structure::query()->lockForUpdate()->findOrFail($structure->getKey());
            $versionBefore = max((int) ($locked->version ?? 1), 1);
            $detachedCount = $locked->terrains()->detach($terrain->id);
            app(FrameTerrainService::class)->clearDetachedTerrainsForStructure($locked, [(int) $terrain->id]);

            if ($detachedCount > 0) {
                $locked->bumpVersionIfUnchanged($versionBefore);
            }

            return $locked;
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

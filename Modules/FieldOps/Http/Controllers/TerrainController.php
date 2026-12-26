<?php

namespace Modules\FieldOps\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\FieldOps\Exceptions\OptimisticVersionConflictException;
use Modules\FieldOps\Exceptions\TerrainOutlineConflictException;
use Modules\FieldOps\Http\Requests\PutTerrainOutlineRequest;
use Modules\FieldOps\Http\Requests\StoreTerrainRequest;
use Modules\FieldOps\Http\Requests\UpdateTerrainRequest;
use Modules\FieldOps\Http\Resources\TerrainOutlineResource;
use Modules\FieldOps\Http\Resources\TerrainResource;
use Modules\FieldOps\Http\Resources\TerrainTypeResource;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainType;
use Modules\FieldOps\Services\FieldOpsTenantService;
use Modules\FieldOps\Services\TerrainOutlineService;
use Modules\FieldOps\Support\FieldOpsIdempotency;
use Modules\FieldOps\Support\FieldOpsPagination;

class TerrainController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = app(FieldOpsTenantService::class)
            ->scopeForUser(Terrain::query(), $request->user(), Terrain::class)
            ->with('terrainType', 'createdBy', 'media', 'currentOutline.createdBy')
            ->orderBy('id');

        if (! $request->boolean('include_archived')) {
            $query->notArchived();
        }

        if ($request->filled('complex_id')) {
            $query->where('complex_id', $request->integer('complex_id'));
        }

        $terrains = $query->paginate(50);

        return response()->json([
            'success' => true,
            'data' => TerrainResource::collection($terrains),
            'meta' => FieldOpsPagination::meta($terrains),
        ]);
    }

    public function count(Request $request): JsonResponse
    {
        $query = app(FieldOpsTenantService::class)
            ->scopeForUser(Terrain::query(), $request->user(), Terrain::class);

        if (! $request->boolean('include_archived')) {
            $query->notArchived();
        }

        return response()->json([
            'success' => true,
            'data' => ['total' => $query->count()],
            'message' => '',
        ]);
    }

    public function show(Terrain $terrain): JsonResponse
    {
        $terrain->load('terrainType', 'createdBy', 'media', 'currentOutline.createdBy');

        return response()->json([
            'success' => true,
            'data' => new TerrainResource($terrain),
        ]);
    }

    public function store(StoreTerrainRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $clientUuid = $validated['client_uuid'] ?? null;

        if ($existing = FieldOpsIdempotency::resolveExistingForCreate(Terrain::class, $clientUuid, $request->user())) {
            if ($existing['status'] === 409) {
                return FieldOpsIdempotency::clientUuidConflictResponse();
            }

            /** @var Terrain $terrain */
            $terrain = $existing['model'];
            $terrain->load('terrainType', 'createdBy', 'media', 'currentOutline.createdBy');

            return response()->json([
                'success' => true,
                'data' => new TerrainResource($terrain),
            ], 200);
        }

        try {
            $terrain = Terrain::create(array_merge(
                $validated,
                ['created_by_user_id' => $request->user()->id],
            ));
        } catch (UniqueConstraintViolationException $e) {
            if ($existing = FieldOpsIdempotency::resolveExistingForCreate(Terrain::class, $clientUuid, $request->user())) {
                if ($existing['status'] === 409) {
                    return FieldOpsIdempotency::clientUuidConflictResponse();
                }

                /** @var Terrain $terrain */
                $terrain = $existing['model'];
                $terrain->load('terrainType', 'createdBy', 'media', 'currentOutline.createdBy');

                return response()->json([
                    'success' => true,
                    'data' => new TerrainResource($terrain),
                ], 200);
            }

            throw $e;
        }

        $terrain->load('terrainType', 'createdBy', 'media', 'currentOutline.createdBy');

        return response()->json([
            'success' => true,
            'data' => new TerrainResource($terrain),
        ], 201);
    }

    public function update(UpdateTerrainRequest $request, Terrain $terrain): JsonResponse
    {
        $data = $request->validated();
        $expectedVersion = array_key_exists('expected_version', $data) && $data['expected_version'] !== null
            ? (int) $data['expected_version']
            : null;
        unset($data['expected_version']);

        try {
            $terrain = DB::transaction(function () use ($terrain, $data, $expectedVersion): Terrain {
                $locked = Terrain::query()->lockForUpdate()->findOrFail($terrain->getKey());
                FieldOpsIdempotency::assertExpectedVersion($locked, $expectedVersion);

                // Merge locale-by-locale so a PATCH with only name.nl leaves other locales intact.
                if (isset($data['name'])) {
                    $data['name'] = array_merge(
                        $locked->getTranslations('name'),
                        $data['name'],
                    );
                }

                $locked->update($data);

                return $locked;
            });
        } catch (OptimisticVersionConflictException $e) {
            $e->currentModel->load('terrainType', 'createdBy', 'media', 'currentOutline.createdBy');

            return FieldOpsIdempotency::versionConflictResponse(
                $e->currentModel,
                new TerrainResource($e->currentModel),
            );
        }

        $terrain->load('terrainType', 'createdBy', 'media', 'currentOutline.createdBy');

        return response()->json([
            'success' => true,
            'data' => new TerrainResource($terrain),
        ]);
    }

    public function putOutline(
        PutTerrainOutlineRequest $request,
        Terrain $terrain,
        TerrainOutlineService $outlines,
    ): JsonResponse {
        try {
            $outlines->saveOutline($terrain, $request->validated(), $request->user());
        } catch (TerrainOutlineConflictException $e) {
            return response()->json([
                'success' => false,
                'message' => __('fieldops::resource.terrains.outline_conflict'),
                'current_version' => $e->currentVersion,
                'data' => $e->currentOutline ? new TerrainOutlineResource($e->currentOutline) : null,
            ], 409);
        }

        $terrain->load('terrainType', 'createdBy', 'media', 'currentOutline.createdBy');

        return response()->json([
            'success' => true,
            'data' => new TerrainResource($terrain),
        ]);
    }

    public function outlines(Terrain $terrain): JsonResponse
    {
        $history = $terrain->outlines()->with('createdBy')->get();

        return response()->json([
            'success' => true,
            'data' => TerrainOutlineResource::collection($history),
        ]);
    }

    public function archive(Terrain $terrain): JsonResponse
    {
        Gate::authorize('update', $terrain);

        if (! $terrain->isArchived()) {
            $terrain->forceFill(['archived_at' => now()])->save();
        }

        $terrain->load('terrainType', 'createdBy', 'media', 'currentOutline.createdBy');

        return response()->json([
            'success' => true,
            'data' => new TerrainResource($terrain),
        ]);
    }

    public function restore(Terrain $terrain): JsonResponse
    {
        Gate::authorize('update', $terrain);

        if ($terrain->isArchived()) {
            $terrain->forceFill(['archived_at' => null])->save();
        }

        $terrain->load('terrainType', 'createdBy', 'media', 'currentOutline.createdBy');

        return response()->json([
            'success' => true,
            'data' => new TerrainResource($terrain),
        ]);
    }

    public function destroy(Terrain $terrain): Response
    {
        // Soft delete only — fo_structure_terrain.terrain_id has cascadeOnDelete at DB level,
        // but SoftDeletes does not trigger it. forceDelete() would remove pivot rows.
        $terrain->delete();

        return response()->noContent();
    }

    public function types(): JsonResponse
    {
        $types = TerrainType::orderBy('id')->get();

        return response()->json([
            'success' => true,
            'data' => TerrainTypeResource::collection($types),
        ]);
    }
}

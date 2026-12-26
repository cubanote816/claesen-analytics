<?php

namespace Modules\FieldOps\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Exceptions\OptimisticVersionConflictException;
use Modules\FieldOps\Http\Requests\StoreElectricalBoardRequest;
use Modules\FieldOps\Http\Requests\UpdateElectricalBoardRequest;
use Modules\FieldOps\Http\Resources\ElectricalBoardResource;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Services\FieldOpsTenantService;
use Modules\FieldOps\Support\FieldOpsIdempotency;
use Modules\FieldOps\Support\FieldOpsPagination;

class ElectricalBoardController extends Controller
{
    private const RELATIONS = ['electricalBoardType', 'complexes', 'terrains', 'structures', 'createdBy', 'media'];

    public function index(Request $request): JsonResponse
    {
        $boards = app(FieldOpsTenantService::class)
            ->scopeForUser(ElectricalBoard::query(), $request->user(), ElectricalBoard::class)
            ->with(self::RELATIONS)
            ->paginate(50);

        return response()->json([
            'success' => true,
            'data' => ElectricalBoardResource::collection($boards),
            'meta' => FieldOpsPagination::meta($boards),
        ]);
    }

    public function show(ElectricalBoard $electricalBoard): JsonResponse
    {
        $electricalBoard->load(self::RELATIONS);

        return response()->json([
            'success' => true,
            'data' => new ElectricalBoardResource($electricalBoard),
        ]);
    }

    public function store(StoreElectricalBoardRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $pivotIds = collect($validated)->only(['complex_ids', 'terrain_ids', 'structure_ids']);
        $boardData = array_merge(
            collect($validated)->except(['complex_ids', 'terrain_ids', 'structure_ids'])->all(),
            ['created_by_user_id' => $request->user()->id],
        );

        $board = DB::transaction(function () use ($boardData, $pivotIds) {
            $board = ElectricalBoard::create($boardData);

            if ($pivotIds->get('complex_ids') !== null) {
                $board->complexes()->attach($pivotIds->get('complex_ids'));
            }
            if ($pivotIds->get('terrain_ids') !== null) {
                $board->terrains()->attach($pivotIds->get('terrain_ids'));
            }
            if ($pivotIds->get('structure_ids') !== null) {
                $board->structures()->attach($pivotIds->get('structure_ids'));
            }

            return $board;
        });

        $board->load(self::RELATIONS);

        return response()->json([
            'success' => true,
            'data' => new ElectricalBoardResource($board),
        ], 201);
    }

    public function update(UpdateElectricalBoardRequest $request, ElectricalBoard $electricalBoard): JsonResponse
    {
        $validated = $request->validated();
        $expectedVersion = array_key_exists('expected_version', $validated) && $validated['expected_version'] !== null
            ? (int) $validated['expected_version']
            : null;
        $boardData = collect($validated)->except(['complex_ids', 'terrain_ids', 'structure_ids', 'expected_version'])->all();

        try {
            $electricalBoard = DB::transaction(function () use ($electricalBoard, $boardData, $validated, $request, $expectedVersion): ElectricalBoard {
                $locked = ElectricalBoard::query()->lockForUpdate()->findOrFail($electricalBoard->getKey());
                FieldOpsIdempotency::assertExpectedVersion($locked, $expectedVersion);

                $versionBefore = max((int) ($locked->version ?? 1), 1);

                if (isset($boardData['location_description'])) {
                    $boardData['location_description'] = array_merge(
                        $locked->getTranslations('location_description'),
                        $boardData['location_description'],
                    );
                }

                $locked->update($boardData);

                $pivotsChanged = false;

                // Three distinct cases per relation — must check hasKey, not truthiness:
                // absent → leave pivot untouched | null → detach all | array → sync
                if ($request->has('complex_ids')) {
                    $pivotsChanged = FieldOpsIdempotency::syncChanged($locked->complexes()->sync($validated['complex_ids'] ?? [])) || $pivotsChanged;
                }
                if ($request->has('terrain_ids')) {
                    $pivotsChanged = FieldOpsIdempotency::syncChanged($locked->terrains()->sync($validated['terrain_ids'] ?? [])) || $pivotsChanged;
                }
                if ($request->has('structure_ids')) {
                    $pivotsChanged = FieldOpsIdempotency::syncChanged($locked->structures()->sync($validated['structure_ids'] ?? [])) || $pivotsChanged;
                }

                if ($pivotsChanged) {
                    $locked->bumpVersionIfUnchanged($versionBefore);
                }

                return $locked;
            });
        } catch (OptimisticVersionConflictException $e) {
            $e->currentModel->load(self::RELATIONS);

            return FieldOpsIdempotency::versionConflictResponse(
                $e->currentModel,
                new ElectricalBoardResource($e->currentModel),
            );
        }

        $electricalBoard->load(self::RELATIONS);

        return response()->json([
            'success' => true,
            'data' => new ElectricalBoardResource($electricalBoard),
        ]);
    }

    public function destroy(ElectricalBoard $electricalBoard): Response
    {
        // Soft delete only — all 3 pivot tables have cascadeOnDelete at DB level,
        // but SoftDeletes does not trigger it. forceDelete() would remove rows in
        // fo_complex_electrical_board, fo_electrical_board_terrain and
        // fo_electrical_board_structure.
        $electricalBoard->delete();

        return response()->noContent();
    }
}

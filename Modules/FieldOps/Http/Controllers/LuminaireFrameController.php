<?php

namespace Modules\FieldOps\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Http\Requests\StoreLuminaireFrameRequest;
use Modules\FieldOps\Http\Requests\UpdateLuminaireFrameRequest;
use Modules\FieldOps\Http\Resources\LuminaireFrameResource;
use Modules\FieldOps\Http\Resources\LuminaireResource;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Services\FieldOpsTenantService;
use Modules\FieldOps\Services\FrameTerrainService;
use Modules\FieldOps\Support\FieldOpsPagination;

class LuminaireFrameController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // luminaires intentionally not loaded here — too heavy for list responses
        $frames = app(FieldOpsTenantService::class)
            ->scopeForUser(LuminaireFrame::query(), $request->user(), LuminaireFrame::class)
            ->with('frameType', 'structures', 'createdBy')
            ->paginate(50);

        return response()->json([
            'success' => true,
            'data' => LuminaireFrameResource::collection($frames),
            'meta' => FieldOpsPagination::meta($frames),
        ]);
    }

    public function show(LuminaireFrame $frame): JsonResponse
    {
        $frame->load('frameType', 'structures', 'createdBy', 'luminaires.luminaireType', 'luminaires.subgroup', 'luminaires.createdBy', 'luminaires.position', 'luminaires.luminaireFrame');

        return response()->json([
            'success' => true,
            'data' => new LuminaireFrameResource($frame),
        ]);
    }

    public function store(StoreLuminaireFrameRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $structureIds = $validated['structure_ids'] ?? null;
        $frameData = array_merge(
            ['sort_order' => 0],
            collect($validated)->except('structure_ids')->all(),
            ['created_by_user_id' => $request->user()->id],
        );

        $frame = DB::transaction(function () use ($frameData, $structureIds) {
            $frame = LuminaireFrame::create($frameData);

            if ($structureIds !== null) {
                $frame->structures()->attach($structureIds);
            }

            return $frame;
        });

        $frame->load('frameType', 'structures', 'createdBy');

        return response()->json([
            'success' => true,
            'data' => new LuminaireFrameResource($frame),
        ], 201);
    }

    public function update(UpdateLuminaireFrameRequest $request, LuminaireFrame $frame): JsonResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($frame, $validated, $request) {
            $frame->update(collect($validated)->except('structure_ids')->all());

            // Three explicit cases — $request->has() distinguishes absent from null
            if ($request->has('structure_ids')) {
                $frame->structures()->sync($validated['structure_ids'] ?? []);
                app(FrameTerrainService::class)->pruneInvalidTerrainsForFrame($frame);
            }
        });

        $frame->refresh();
        $frame->load('frameType', 'structures', 'createdBy');

        return response()->json([
            'success' => true,
            'data' => new LuminaireFrameResource($frame),
        ]);
    }

    public function destroy(LuminaireFrame $frame): Response
    {
        // Soft delete only — fo_luminaires.luminaire_frame_id and
        // fo_luminaire_frame_structure.luminaire_frame_id both have cascadeOnDelete
        // at DB level, but SoftDeletes does not trigger them. forceDelete() would
        // remove all child luminaires and pivot rows.
        $frame->delete();

        return response()->noContent();
    }

    public function luminaires(LuminaireFrame $frame): JsonResponse
    {
        $frame->load('luminaires.luminaireType', 'luminaires.subgroup', 'luminaires.position', 'luminaires.luminaireFrame');

        return response()->json([
            'success' => true,
            'data' => LuminaireResource::collection($frame->luminaires),
        ]);
    }
}

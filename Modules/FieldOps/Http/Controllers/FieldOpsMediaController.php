<?php

namespace Modules\FieldOps\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\FieldOps\Http\Requests\StoreFieldOpsMediaRequest;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class FieldOpsMediaController extends Controller
{
    private const MODEL_MAP = [
        'complexes'         => Complex::class,
        'terrains'          => Terrain::class,
        'structures'        => Structure::class,
        'electrical-boards' => ElectricalBoard::class,
        'luminaires'        => Luminaire::class,
    ];

    public function store(StoreFieldOpsMediaRequest $request, string $modelType, int $modelId): \Illuminate\Http\JsonResponse
    {
        $modelClass = self::MODEL_MAP[$modelType];
        $model      = $modelClass::findOrFail($modelId);

        // CLA-498: this route has no Eloquent-bound route parameter, so
        // EnforceFieldOpsTenantAccess never authorizes it — the check has to happen
        // here, once the model is resolved, and strictly before addMediaFromRequest()
        // so no file/row persists when authorization fails.
        Gate::authorize('media', $model);

        $media = $model
            ->addMediaFromRequest('file')
            ->toMediaCollection($request->validated('collection'));

        return response()->json([
            'success' => true,
            'data'    => $this->mediaPayload($media),
        ], 201);
    }

    public function show(\Illuminate\Http\Request $request, Media $media): HttpResponse
    {
        $this->assertFieldOpsMedia($media);

        $conversion = $request->query('conversion');
        $path       = $conversion && $media->hasGeneratedConversion($conversion)
            ? $media->getPath($conversion)
            : $media->getPath();

        return response()->file($path);
    }

    public function destroy(Media $media): \Illuminate\Http\Response
    {
        $this->assertFieldOpsMedia($media);

        // CLA-813 (LightAtlas B1b): deleting a photo needs the same `media`
        // ability as uploading one (in scope + fieldops.media); the tenant
        // middleware only proves the owner is visible.
        Gate::authorize('media', $media->model);

        $media->delete();

        return response()->noContent();
    }

    private function assertFieldOpsMedia(Media $media): void
    {
        abort_unless(in_array($media->model_type, self::MODEL_MAP, true), 404);
    }

    // CLA-503 (2/2): relative, not url() — see HasMediaPayload for the full
    // rationale (same root cause, frontend resolver already deployed first).
    private function mediaPayload(Media $media): array
    {
        return [
            'id'        => $media->id,
            'name'      => $media->file_name,
            'mime_type' => $media->mime_type,
            'size'      => $media->size,
            'url'       => "/api/v1/fieldops/media/{$media->id}",
            'thumb_url' => $media->hasGeneratedConversion('thumb')
                ? "/api/v1/fieldops/media/{$media->id}?conversion=thumb"
                : null,
        ];
    }
}

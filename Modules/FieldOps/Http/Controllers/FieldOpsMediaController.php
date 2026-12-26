<?php

namespace Modules\FieldOps\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\FieldOps\Http\Requests\StoreFieldOpsMediaRequest;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Support\FieldOpsIdempotency;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class FieldOpsMediaController extends Controller
{
    private const MODEL_MAP = [
        'complexes' => Complex::class,
        'terrains' => Terrain::class,
        'structures' => Structure::class,
        'electrical-boards' => ElectricalBoard::class,
        'luminaires' => Luminaire::class,
    ];

    public function store(StoreFieldOpsMediaRequest $request, string $modelType, int $modelId): JsonResponse
    {
        $modelClass = self::MODEL_MAP[$modelType];
        $model = $modelClass::findOrFail($modelId);

        // CLA-498: this route has no Eloquent-bound route parameter, so
        // EnforceFieldOpsTenantAccess never authorizes it — the check has to happen
        // here, once the model is resolved, and strictly before addMediaFromRequest()
        // so no file/row persists when authorization fails.
        Gate::authorize('media', $model);

        $validated = $request->validated();
        $clientUuid = $validated['client_uuid'] ?? null;

        if ($existingResponse = $this->resolveExistingMedia($clientUuid, $request->user()->getKey(), $modelClass, $model->getKey())) {
            return $existingResponse;
        }

        $customProperties = array_filter([
            'taken_at' => isset($validated['taken_at']) && $validated['taken_at'] !== null
                ? Carbon::parse((string) $validated['taken_at'])->toIso8601String()
                : null,
            'lat' => array_key_exists('lat', $validated) && $validated['lat'] !== null
                ? (float) $validated['lat']
                : null,
            'lng' => array_key_exists('lng', $validated) && $validated['lng'] !== null
                ? (float) $validated['lng']
                : null,
            'accuracy_m' => array_key_exists('accuracy_m', $validated) && $validated['accuracy_m'] !== null
                ? (float) $validated['accuracy_m']
                : null,
        ], fn ($value): bool => $value !== null);

        $adder = $model->addMediaFromRequest('file');
        if ($customProperties !== []) {
            $adder->withCustomProperties($customProperties);
        }

        $media = $adder->toMediaCollection($validated['collection']);

        try {
            $media->forceFill([
                'client_uuid' => $clientUuid,
                'uploaded_by_user_id' => $request->user()->getKey(),
            ])->save();
        } catch (UniqueConstraintViolationException $e) {
            $media->delete();

            if ($existingResponse = $this->resolveExistingMedia($clientUuid, $request->user()->getKey(), $modelClass, $model->getKey())) {
                return $existingResponse;
            }

            throw $e;
        }

        return response()->json([
            'success' => true,
            'data' => $this->mediaPayload($media),
        ], 201);
    }

    public function show(Request $request, Media $media): HttpResponse
    {
        $this->assertFieldOpsMedia($media);

        $conversion = $request->query('conversion');
        $path = $conversion && $media->hasGeneratedConversion($conversion)
            ? $media->getPath($conversion)
            : $media->getPath();

        return response()->file($path);
    }

    public function destroy(Media $media): Response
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

    private function resolveExistingMedia(?string $clientUuid, int|string $userId, string $modelClass, int|string $modelId): ?JsonResponse
    {
        if ($clientUuid === null || $clientUuid === '') {
            return null;
        }

        $existing = Media::query()->where('client_uuid', $clientUuid)->first();

        if ($existing === null) {
            return null;
        }

        $sameUploader = (int) ($existing->getAttribute('uploaded_by_user_id') ?? 0) === (int) $userId;
        $sameTarget = $existing->model_type === $modelClass
            && (string) $existing->model_id === (string) $modelId;

        if (! $sameUploader || ! $sameTarget) {
            return FieldOpsIdempotency::clientUuidConflictResponse('fieldops::resource.media.client_uuid_conflict');
        }

        return response()->json([
            'success' => true,
            'data' => $this->mediaPayload($existing),
        ], 200);
    }

    // CLA-503 (2/2): relative, not url() — see HasMediaPayload for the full
    // rationale (same root cause, frontend resolver already deployed first).
    private function mediaPayload(Media $media): array
    {
        $lat = $media->getCustomProperty('lat');
        $lng = $media->getCustomProperty('lng');
        $accuracyM = $media->getCustomProperty('accuracy_m');

        return [
            'id' => $media->id,
            'name' => $media->file_name,
            'mime_type' => $media->mime_type,
            'size' => $media->size,
            'url' => "/api/v1/fieldops/media/{$media->id}",
            'thumb_url' => $media->hasGeneratedConversion('thumb')
                ? "/api/v1/fieldops/media/{$media->id}?conversion=thumb"
                : null,
            'client_uuid' => $media->getAttribute('client_uuid'),
            'taken_at' => $media->getCustomProperty('taken_at'),
            'lat' => $lat !== null ? (float) $lat : null,
            'lng' => $lng !== null ? (float) $lng : null,
            'accuracy_m' => $accuracyM !== null ? (float) $accuracyM : null,
        ];
    }
}

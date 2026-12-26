<?php

namespace Modules\FieldOps\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\FieldOps\Exceptions\OptimisticVersionConflictException;
use Modules\FieldOps\Exceptions\ReplacementClientUuidReplay;
use Modules\FieldOps\Http\Requests\IndexLuminaireRequest;
use Modules\FieldOps\Http\Requests\ReplaceLuminaireRequest;
use Modules\FieldOps\Http\Requests\StoreLuminaireRequest;
use Modules\FieldOps\Http\Requests\UpdateLuminaireRequest;
use Modules\FieldOps\Http\Resources\LuminaireResource;
use Modules\FieldOps\Http\Resources\MaintenanceRecordResource;
use Modules\FieldOps\Models\FoMaintenanceRecord;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminairePosition;
use Modules\FieldOps\Services\FieldOpsTenantService;
use Modules\FieldOps\Services\FrameTerrainService;
use Modules\FieldOps\Services\LuminaireReplacementService;
use Modules\FieldOps\Support\FieldOpsClientApp;
use Modules\FieldOps\Support\FieldOpsIdempotency;

class LuminaireController extends Controller
{
    /**
     * CLA-813 (LightAtlas B1c): set by the backoffice editor routes so their
     * edits are always recorded as 'backoffice', even when the same browser
     * session also carries the field-login marker.
     */
    private bool $backofficeEditor = false;

    public function showFromBackoffice(Request $request, Luminaire $luminaire): JsonResponse
    {
        $this->authorizeBackofficeEditor($request);

        return $this->show($luminaire);
    }

    public function storeFromBackoffice(StoreLuminaireRequest $request): JsonResponse
    {
        $this->authorizeBackofficeEditor($request);
        $this->backofficeEditor = true;

        return $this->store($request);
    }

    public function updateFromBackoffice(UpdateLuminaireRequest $request, Luminaire $luminaire): JsonResponse
    {
        $this->authorizeBackofficeEditor($request);
        $this->backofficeEditor = true;

        return $this->update($request, $luminaire);
    }

    public function replaceFromBackoffice(
        ReplaceLuminaireRequest $request,
        Luminaire $luminaire,
        LuminaireReplacementService $replacementService,
    ): JsonResponse {
        $this->authorizeBackofficeEditor($request);

        return $this->replace($request, $luminaire, $replacementService);
    }

    /**
     * Luminaire index (CLA-578). The route only accepted POST before, so the
     * Assets screen had nothing to read. Tenant-scoped through
     * FieldOpsTenantService, like every other FieldOps listing.
     */
    public function index(IndexLuminaireRequest $request, FieldOpsTenantService $tenants): JsonResponse
    {
        $query = Luminaire::query()->with(['luminaireType', 'subgroup', 'position', 'luminaireFrame']);

        $tenants->scopeForUser($query, $request->user(), Luminaire::class);

        $query->when(
            $request->filled('search'),
            fn ($builder) => $builder->where('serial_number', 'like', '%'.$request->string('search').'%')
        );

        $query->when(
            $request->filled('luminaire_frame_id'),
            fn ($builder) => $builder->where('luminaire_frame_id', $request->integer('luminaire_frame_id'))
        );

        $query->when(
            $request->filled('luminaire_type_id'),
            fn ($builder) => $builder->where('luminaire_type_id', $request->integer('luminaire_type_id'))
        );

        $query->when(
            $request->filled('structure_id'),
            fn ($builder) => $builder->whereHas(
                'luminaireFrame.structures',
                fn ($related) => $related->where('fo_structures.id', $request->integer('structure_id'))
            )
        );

        $query->when(
            $request->filled('terrain_id'),
            fn ($builder) => $builder->whereHas(
                'luminaireFrame.structures.terrains',
                fn ($related) => $related->where('fo_terrains.id', $request->integer('terrain_id'))
            )
        );

        $query->when(
            $request->filled('complex_id'),
            function ($builder) use ($request): void {
                $complexId = $request->integer('complex_id');

                $builder->whereHas('luminaireFrame.structures', function ($structures) use ($complexId): void {
                    $structures->where('fo_structures.complex_id', $complexId)
                        ->orWhere(function ($legacy) use ($complexId): void {
                            $legacy->whereNull('fo_structures.complex_id')
                                ->whereHas('terrains', fn ($terrains) => $terrains->where('fo_terrains.complex_id', $complexId));
                        });
                });
            }
        );

        // "Equipment I serviced": anything this user's employee has an assigned
        // work order for, which is what the Assets screen actually lists.
        $query->when(
            $request->boolean('serviced_by_me'),
            function ($builder) use ($request) {
                $employeeId = $request->user()->employee_id;

                return $builder->whereHas(
                    'maintenanceWorkOrders',
                    fn ($related) => $related->where('assigned_employee_id', $employeeId ?: '__unlinked__')
                );
            }
        );

        // CLA-865: fo_luminaires has no is_current column. "Current" is the rule
        // Luminaire::scopeCurrent() and LuminaireResource use: not removed and
        // on an active position; false returns the replaced or removed ones.
        $query->when(
            $request->has('is_current'),
            fn ($builder) => $request->boolean('is_current')
                ? $builder->whereNull('fo_luminaires.removed_at')->whereNotNull('fo_luminaires.active_position_id')
                : $builder->where(fn ($historical) => $historical
                    ->whereNotNull('fo_luminaires.removed_at')
                    ->orWhereNull('fo_luminaires.active_position_id'))
        );

        $luminaires = $query->latest('fo_luminaires.id')->paginate($request->perPage())->withQueryString();

        return LuminaireResource::collection($luminaires)
            ->additional(['success' => true])
            ->response();
    }

    public function show(Luminaire $luminaire): JsonResponse
    {
        $luminaire->load('luminaireType', 'subgroup', 'createdBy', 'position', 'luminaireFrame');

        return response()->json([
            'success' => true,
            'data' => new LuminaireResource($luminaire),
        ]);
    }

    public function store(StoreLuminaireRequest $request): JsonResponse
    {
        $data = $request->validated();
        $clientUuid = $data['client_uuid'] ?? null;

        if ($existing = FieldOpsIdempotency::resolveExistingForCreate(Luminaire::class, $clientUuid, $request->user())) {
            if ($existing['status'] === 409) {
                return FieldOpsIdempotency::clientUuidConflictResponse();
            }

            /** @var Luminaire $luminaire */
            $luminaire = $existing['model'];
            $luminaire->load('luminaireType', 'subgroup', 'createdBy', 'position', 'luminaireFrame');

            return response()->json([
                'success' => true,
                'data' => new LuminaireResource($luminaire),
            ], 200);
        }

        $hasTerrainOverride = array_key_exists('terrain_override_id', $data);
        $terrainOverrideId = $data['terrain_override_id'] ?? null;
        unset($data['terrain_override_id']);

        $data['serial_number'] = $this->resolveSerialNumber($data['serial_number'] ?? null);
        $data = $this->applyPositionAuditMetadata($data, $this->resolveEditorSource($request), null, $request->user()?->id);

        $create = function () use ($data, $request, $hasTerrainOverride, $terrainOverrideId): Luminaire {
            $luminaire = Luminaire::create(array_merge(
                $data,
                ['created_by_user_id' => $request->user()->id],
            ));

            if ($hasTerrainOverride && $luminaire->luminaire_position_id) {
                LuminairePosition::whereKey($luminaire->luminaire_position_id)
                    ->update(['terrain_id' => $terrainOverrideId]);
            }

            return $luminaire;
        };

        try {
            $luminaire = isset($data['luminaire_position_id'])
                ? DB::transaction(function () use ($data, $create): Luminaire {
                    $position = LuminairePosition::query()->lockForUpdate()->findOrFail($data['luminaire_position_id']);

                    if ($position->currentInstallation()->exists()) {
                        throw ValidationException::withMessages([
                            'luminaire_position_id' => __('fieldops::resource.luminaires.position_not_vacant'),
                        ]);
                    }

                    return $create();
                })
                : DB::transaction($create);
        } catch (UniqueConstraintViolationException $exception) {
            if ($clientUuid !== null && ($existing = FieldOpsIdempotency::resolveExistingForCreate(Luminaire::class, $clientUuid, $request->user()))) {
                if ($existing['status'] === 409) {
                    return FieldOpsIdempotency::clientUuidConflictResponse();
                }

                /** @var Luminaire $luminaire */
                $luminaire = $existing['model'];
                $luminaire->load('luminaireType', 'subgroup', 'createdBy', 'position', 'luminaireFrame');

                return response()->json([
                    'success' => true,
                    'data' => new LuminaireResource($luminaire),
                ], 200);
            }

            throw $exception;
        }

        $luminaire->load('luminaireType', 'subgroup', 'createdBy', 'position', 'luminaireFrame');

        return response()->json([
            'success' => true,
            'data' => new LuminaireResource($luminaire),
        ], 201);
    }

    public function update(UpdateLuminaireRequest $request, Luminaire $luminaire): JsonResponse
    {
        $data = $request->validated();
        $expectedVersion = array_key_exists('expected_version', $data) && $data['expected_version'] !== null
            ? (int) $data['expected_version']
            : null;
        unset($data['expected_version']);

        $hasTerrainOverride = array_key_exists('terrain_override_id', $data);
        $terrainOverrideId = $data['terrain_override_id'] ?? null;
        unset($data['terrain_override_id']);

        $touchesPosition = array_key_exists('frame_x', $data) || array_key_exists('frame_y', $data);

        $preparePayload = function (Luminaire $target, array $payload): array {
            $frameChanged = isset($payload['luminaire_frame_id'])
                && (int) $payload['luminaire_frame_id'] !== (int) $target->luminaire_frame_id;

            // Merge info translations locale-by-locale to avoid overwriting untouched locales
            if (isset($payload['info'])) {
                $payload['info'] = array_merge($target->getTranslations('info'), $payload['info']);
            }

            // When moving to a different frame without an explicit frame_position,
            // auto-assign max+1 within the destination frame.
            if ($frameChanged && ! array_key_exists('frame_position', $payload)) {
                $max = LuminairePosition::where('luminaire_frame_id', $payload['luminaire_frame_id'])->max('frame_position');
                $payload['frame_position'] = $max ? $max + 1 : 1;
            }

            return [$payload, $frameChanged];
        };

        $syncPositionTerrain = function (Luminaire $target, bool $frameChanged) use ($hasTerrainOverride, $terrainOverrideId): bool {
            if (! $target->luminaire_position_id) {
                return false;
            }

            if ($hasTerrainOverride) {
                $position = LuminairePosition::find($target->luminaire_position_id);
                if (! $position) {
                    return false;
                }

                $previous = $position->terrain_id !== null ? (int) $position->terrain_id : null;
                $next = $terrainOverrideId !== null ? (int) $terrainOverrideId : null;
                if ($previous === $next) {
                    return false;
                }

                $position->forceFill(['terrain_id' => $next])->save();

                return true;
            }

            if ($frameChanged) {
                $position = LuminairePosition::find($target->luminaire_position_id);
                if ($position) {
                    $previous = $position->terrain_id;
                    app(FrameTerrainService::class)->pruneInvalidPositionTerrain($position);

                    return $position->fresh()?->terrain_id !== $previous;
                }
            }

            return false;
        };

        if (! $touchesPosition) {
            try {
                $luminaire = DB::transaction(function () use ($luminaire, $data, $expectedVersion, $preparePayload, $syncPositionTerrain): Luminaire {
                    $locked = Luminaire::query()->lockForUpdate()->findOrFail($luminaire->getKey());
                    FieldOpsIdempotency::assertExpectedVersion($locked, $expectedVersion);

                    $versionBefore = (int) ($locked->version ?? 1);
                    [$payload, $frameChanged] = $preparePayload($locked, $data);

                    if ($payload !== []) {
                        $locked->update($payload);
                    }

                    if ($syncPositionTerrain($locked, $frameChanged)) {
                        $locked->bumpVersionIfUnchanged($versionBefore);
                    }

                    return $locked;
                });
            } catch (OptimisticVersionConflictException $exception) {
                $current = $exception->currentModel->load('luminaireType', 'subgroup', 'createdBy', 'position', 'luminaireFrame');

                return FieldOpsIdempotency::versionConflictResponse($current, new LuminaireResource($current));
            }

            $luminaire->load('luminaireType', 'subgroup', 'createdBy', 'position', 'luminaireFrame');

            return response()->json([
                'success' => true,
                'data' => new LuminaireResource($luminaire),
            ]);
        }

        // CLA-501: editorSource is derived from the server's own auth context
        // (see resolveEditorSource()), never from the client-supplied
        // X-FieldOps-Editor header. The version check below now runs
        // unconditionally — it used to be skipped entirely whenever the
        // (spoofable) header claimed 'frontend', which defeated the guard for
        // exactly the client most exposed to lost updates (poor field
        // connectivity). Locking the row inside a transaction (mirroring
        // store()'s existing pattern) closes the remaining TOCTOU: without it,
        // two near-simultaneous requests could both read the same version and
        // both write, each unaware of the other.
        $editorSource = $this->resolveEditorSource($request);
        $expectedPositionVersion = (int) ($request->input('position_version') ?? $this->normalizePositionVersion(
            $luminaire->position?->position_version ?? $luminaire->position_version,
        ));

        try {
            $result = DB::transaction(function () use ($luminaire, $data, $expectedVersion, $editorSource, $request, $expectedPositionVersion, $preparePayload, $syncPositionTerrain) {
                $locked = Luminaire::query()->lockForUpdate()->findOrFail($luminaire->getKey());
                FieldOpsIdempotency::assertExpectedVersion($locked, $expectedVersion);

                $currentPositionVersion = $this->normalizePositionVersion($locked->position?->position_version ?? $locked->position_version);

                if ($expectedPositionVersion !== $currentPositionVersion) {
                    return ['conflict' => true, 'current_version' => $currentPositionVersion];
                }

                $versionBefore = (int) ($locked->version ?? 1);
                [$payload, $frameChanged] = $preparePayload($locked, $data);

                $locked->update($this->applyPositionAuditMetadata($payload, $editorSource, $locked, $request->user()?->id));

                if ($syncPositionTerrain($locked, $frameChanged)) {
                    $locked->bumpVersionIfUnchanged($versionBefore);
                }

                return ['conflict' => false, 'luminaire' => $locked];
            });
        } catch (OptimisticVersionConflictException $exception) {
            $current = $exception->currentModel->load('luminaireType', 'subgroup', 'createdBy', 'position', 'luminaireFrame');

            return FieldOpsIdempotency::versionConflictResponse($current, new LuminaireResource($current));
        }

        if ($result['conflict']) {
            return response()->json([
                'message' => __('fieldops::resource.luminaires.position_conflict'),
                'current_position_version' => $result['current_version'],
            ], 409);
        }

        $luminaire = $result['luminaire'];
        $luminaire->load('luminaireType', 'subgroup', 'createdBy', 'position', 'luminaireFrame');

        return response()->json([
            'success' => true,
            'data' => new LuminaireResource($luminaire),
        ]);
    }

    public function replace(
        ReplaceLuminaireRequest $request,
        Luminaire $luminaire,
        LuminaireReplacementService $replacementService,
    ): JsonResponse {
        $data = $request->validated();
        $clientUuid = ($data['client_uuid'] ?? null) ?: null;

        // CLA-874: authorize() already ran (FormRequest), so a 200/409 never leaks to a caller without `update`.
        if ($existing = FieldOpsIdempotency::resolveExistingReplacement($luminaire, $clientUuid, $request->user())) {
            return $this->replacementReplayResponse($existing);
        }

        try {
            $result = $replacementService->replace($luminaire, $data, $request->user()?->id);
        } catch (ReplacementClientUuidReplay $replay) {
            // A concurrent request committed this uuid between the pre-check and the row lock.
            return $this->replacementReplayResponse(
                FieldOpsIdempotency::classifyExistingReplacement($replay->luminaire, $luminaire, $request->user()),
            );
        } catch (UniqueConstraintViolationException $exception) {
            if (
                $clientUuid !== null
                && str_contains($exception->getMessage(), 'fo_luminaires_client_uuid_unique')
                && ($existing = FieldOpsIdempotency::resolveExistingReplacement($luminaire, $clientUuid, $request->user()))
            ) {
                return $this->replacementReplayResponse($existing);
            }

            throw $exception;
        }

        return $this->replacementResponse($result, 201);
    }

    /**
     * @param  array{status: 200|409, result: ?array{previous: Luminaire, current: Luminaire, maintenance: FoMaintenanceRecord}}  $resolved
     */
    private function replacementReplayResponse(array $resolved): JsonResponse
    {
        if ($resolved['status'] === 409) {
            return FieldOpsIdempotency::clientUuidConflictResponse('fieldops::resource.luminaires.replacement.client_uuid_conflict');
        }

        return $this->replacementResponse($resolved['result'], 200);
    }

    /**
     * @param  array{previous: Luminaire, current: Luminaire, maintenance: FoMaintenanceRecord}  $result
     */
    private function replacementResponse(array $result, int $status): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'previous_luminaire' => new LuminaireResource($result['previous']),
                'current_luminaire' => new LuminaireResource($result['current']),
                'maintenance_record' => new MaintenanceRecordResource($result['maintenance']),
            ],
        ], $status);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyPositionAuditMetadata(array $data, string $source, ?Luminaire $current, ?int $userId): array
    {
        $touchesPosition = array_key_exists('frame_x', $data) || array_key_exists('frame_y', $data);

        if (! $touchesPosition && $current === null) {
            return $data;
        }

        $effectiveSource = $source === 'frontend' ? 'frontend' : 'backoffice';
        $data['position_version'] = $current ? ($this->normalizePositionVersion($current->position_version) + 1) : 1;
        $data['position_source'] = $effectiveSource;

        if ($effectiveSource === 'frontend') {
            $data['position_verified_at'] = now();
            $data['position_verified_by_user_id'] = $userId;
        } else {
            $data['position_verified_at'] = null;
            $data['position_verified_by_user_id'] = null;
        }

        return $data;
    }

    // CLA-501: the previous X-FieldOps-Editor request header was entirely
    // client-supplied and trivially spoofable — any caller could claim
    // 'frontend' and have their position marked field-verified, or bypass the
    // optimistic-concurrency check outright (it only ran for non-'frontend').
    //
    // CLA-813 (LightAtlas B1c): the field app (Claesen-Sport-updateing) does
    // NOT use a Bearer token: it signs in through /api/v1/auth/login/sport and
    // keeps a cookie session, so the old token-only check recorded every field
    // position as 'backoffice'. A request is 'frontend' when it carries a real
    // PersonalAccessToken, or when its session holds the server-side marker
    // that the Sport login sets for this same user (FieldOpsClientApp). The
    // backoffice editor routes always record 'backoffice'. None of this can be
    // forged with a header — a caller must authenticate through the channel.
    private function resolveEditorSource(Request $request): string
    {
        if ($this->backofficeEditor) {
            return 'backoffice';
        }

        if ($request->user()?->currentAccessToken() instanceof PersonalAccessToken) {
            return 'frontend';
        }

        return FieldOpsClientApp::isFieldSession($request) ? 'frontend' : 'backoffice';
    }

    private function normalizePositionVersion(mixed $version): int
    {
        $numeric = (int) ($version ?? 0);

        return $numeric > 0 ? $numeric : 1;
    }

    private function resolveSerialNumber(mixed $serialNumber): string
    {
        $serial = trim((string) $serialNumber);

        if ($serial !== '') {
            return mb_substr($serial, 0, 50);
        }

        return 'AUTO-'.now()->format('YmdHis').'-'.Str::upper(Str::random(6));
    }

    private function authorizeBackofficeEditor(Request $request): void
    {
        abort_unless(
            $request->user()?->hasAnyRole(['super_admin', 'admin']) ?? false,
            403,
        );
    }

    public function destroy(Luminaire $luminaire): Response
    {
        $luminaire->delete();

        return response()->noContent();
    }
}

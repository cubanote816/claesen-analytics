<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Modules\Core\Models\User;
use Modules\FieldOps\Exceptions\OptimisticVersionConflictException;
use Modules\FieldOps\Models\FoMaintenanceRecord;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Services\FieldOpsTenantService;

final class FieldOpsIdempotency
{
    /**
     * Resolve an existing record by `client_uuid` for idempotent POST creates.
     *
     * Returns:
     * - `null` when no record holds the UUID yet;
     * - `['status' => 200, 'model' => $existing]` when the same user retries an active visible record;
     * - `['status' => 409, 'model' => null]` when another user owns it, it is soft-deleted, or out of scope.
     *
     * @param  class-string<Model>  $modelClass
     * @return array{status: 200|409, model: ?Model}|null
     */
    public static function resolveExistingForCreate(string $modelClass, ?string $clientUuid, User $user): ?array
    {
        if ($clientUuid === null || $clientUuid === '') {
            return null;
        }

        /** @var Model|null $existing */
        $existing = $modelClass::withTrashed()->where('client_uuid', $clientUuid)->first();

        if ($existing === null) {
            return null;
        }

        $isTrashed = method_exists($existing, 'trashed') && $existing->trashed();
        $ownedByCaller = (int) ($existing->getAttribute('created_by_user_id') ?? 0) === (int) $user->getKey();

        if ($isTrashed || ! $ownedByCaller || ! app(FieldOpsTenantService::class)->canView($user, $existing)) {
            return ['status' => 409, 'model' => null];
        }

        return ['status' => 200, 'model' => $existing];
    }

    /**
     * CLA-874: resolve a replacement retry by `client_uuid` (luminaire replacement).
     *
     * Returns:
     * - `null` when no luminaire holds the UUID yet;
     * - `['status' => 200, 'result' => [...]]` when it is the same user's live replacement result of
     *   `$routeLuminaire` (the original `previous`, `current` and `maintenance`, loaded like the 201);
     * - `['status' => 409, 'result' => null]` for anything else (other user, other luminaire, a luminaire
     *   not created by a replacement, soft-deleted).
     *
     * @return array{status: 200|409, result: ?array{previous: Luminaire, current: Luminaire, maintenance: FoMaintenanceRecord}}|null
     */
    public static function resolveExistingReplacement(Luminaire $routeLuminaire, ?string $clientUuid, User $user): ?array
    {
        if ($clientUuid === null || $clientUuid === '') {
            return null;
        }

        $existing = Luminaire::withTrashed()->where('client_uuid', $clientUuid)->first();

        return $existing === null ? null : self::classifyExistingReplacement($existing, $routeLuminaire, $user);
    }

    /**
     * @return array{status: 200|409, result: ?array{previous: Luminaire, current: Luminaire, maintenance: FoMaintenanceRecord}}
     */
    public static function classifyExistingReplacement(Luminaire $existing, Luminaire $routeLuminaire, User $user): array
    {
        $conflict = ['status' => 409, 'result' => null];

        if ($existing->trashed() || (int) ($existing->created_by_user_id ?? 0) !== (int) $user->getKey()) {
            return $conflict;
        }

        $previous = Luminaire::withTrashed()->where('replaced_by_luminaire_id', $existing->getKey())->first();

        if ($previous === null || (int) $previous->getKey() !== (int) $routeLuminaire->getKey()) {
            return $conflict;
        }

        $maintenance = FoMaintenanceRecord::query()->where('replacement_to_luminaire_id', $existing->getKey())->first();

        if ($maintenance === null) {
            return $conflict;
        }

        return [
            'status' => 200,
            'result' => [
                'previous' => $previous->fresh(['luminaireType', 'subgroup', 'position', 'luminaireFrame']),
                'current' => $existing->fresh(['luminaireType', 'subgroup', 'position', 'luminaireFrame', 'createdBy']),
                'maintenance' => $maintenance->fresh(['maintenanceType', 'employee', 'createdBy']),
            ],
        ];
    }

    public static function assertExpectedVersion(Model $locked, ?int $expectedVersion): void
    {
        if ($expectedVersion === null) {
            return;
        }

        $currentVersion = max((int) ($locked->getAttribute('version') ?? 1), 1);

        if ($currentVersion !== $expectedVersion) {
            throw new OptimisticVersionConflictException($locked, $currentVersion);
        }
    }

    public static function clientUuidConflictResponse(string $translationKey = 'fieldops::resource.client_uuid_conflict'): JsonResponse
    {
        return response()->json([
            'message' => __($translationKey),
        ], 409);
    }

    public static function versionConflictResponse(Model $current, mixed $resource): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => __('fieldops::resource.version_conflict'),
            'current_version' => max((int) ($current->getAttribute('version') ?? 1), 1),
            'data' => $resource,
        ], 409);
    }

    /**
     * Check whether an Eloquent `sync()` result attached or detached any pivot rows.
     *
     * @param  array{attached?: array<mixed>, detached?: array<mixed>, updated?: array<mixed>}  $changes
     */
    public static function syncChanged(array $changes): bool
    {
        return ($changes['attached'] ?? []) !== [] || ($changes['detached'] ?? []) !== [];
    }
}

<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Modules\Core\Models\User;
use Modules\FieldOps\Exceptions\OptimisticVersionConflictException;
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

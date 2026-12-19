<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\KnxStaff;

use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\Core\Models\User;
use Modules\Knx\Models\KnxEmployee;

/**
 * KNX-75: the server-side rules of the KNX staff screen. The pages run every save through
 * validated(), so they hold even when the form state is forged; the form only mirrors them.
 * This screen never changes roles: a mismatch is refused with the role to assign in Users.
 */
final class KnxStaffRules
{
    /** Spatie role each kind needs on the linked account (what KnxAuthService checks). */
    public const ROLE_FOR_KIND = [
        KnxEmployee::KIND_OFFICE => 'knx_office',
        KnxEmployee::KIND_FIELD => 'knx_field',
    ];

    /**
     * @param  array<string, mixed>  $data  raw form state
     * @return array<string, mixed> only the attributes that may reach the model
     *
     * @throws ValidationException
     */
    public static function validated(array $data, ?KnxEmployee $record): array
    {
        $organizationId = KnxStaffResource::organizationId();
        abort_if($organizationId === null, 403);

        $name = trim((string) ($data['name'] ?? ''));
        self::refuseIf($name === '', 'name', __('knx_staff.errors.name'));

        $kind = $data['kind'] ?? null;
        self::refuseIf(! is_string($kind) || ! isset(self::ROLE_FOR_KIND[$kind]), 'kind', __('knx_staff.errors.kind'));

        $knxRole = filled($data['knx_role'] ?? null) ? $data['knx_role'] : null;
        self::refuseIf($knxRole !== null && ! in_array($knxRole, KnxEmployee::ROLES, true), 'knx_role', __('knx_staff.errors.knx_role'));

        $initials = trim((string) ($data['initials'] ?? ''));
        if ($initials === '') {
            $initials = KnxEmployee::initialsFromName($name);
        }
        self::refuseIf($initials === '' || mb_strlen($initials) > 8, 'initials', __('knx_staff.errors.initials'));

        $active = (bool) ($data['active'] ?? false);

        $userId = filled($data['user_id'] ?? null) ? (int) $data['user_id'] : null;
        if ($userId !== null) {
            self::validateUser($userId, $kind, $active, $organizationId, $record);
        }

        $cafcaId = filled($data['cafca_employee_id'] ?? null) ? (int) $data['cafca_employee_id'] : null;
        if ($cafcaId !== null) {
            self::refuseIf(! BertelsMirrorEmployee::query()->whereKey($cafcaId)->exists(), 'cafca_employee_id', __('knx_staff.errors.cafca_unknown'));
            self::refuseIf(
                self::otherRows($organizationId, $record)->where('cafca_employee_id', $cafcaId)->exists(),
                'cafca_employee_id',
                __('knx_staff.errors.cafca_already_linked'),
            );
        }

        return [
            'organization_id' => $organizationId,
            'name' => $name,
            'initials' => $initials,
            'kind' => $kind,
            'knx_role' => $knxRole,
            'active' => $active,
            'user_id' => $userId,
            'cafca_employee_id' => $cafcaId,
        ];
    }

    private static function validateUser(int $userId, string $kind, bool $active, int $organizationId, ?KnxEmployee $record): void
    {
        $user = User::query()->whereKey($userId)->where('organization_id', $organizationId)->first();
        self::refuseIf($user === null, 'user_id', __('knx_staff.errors.user_other_organization'));

        self::refuseIf(
            // user_id is unique across the whole table, not only within the organization.
            KnxEmployee::query()->where('user_id', $userId)->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->exists(),
            'user_id',
            __('knx_staff.errors.user_already_linked'),
        );

        // Deactivating an untouched row must always work, even if its account lost the role since.
        $untouched = $record !== null && $record->user_id === $userId && $record->kind === $kind;
        if ($untouched && ! $active) {
            return;
        }

        $role = self::ROLE_FOR_KIND[$kind];
        self::refuseIf(! $user->hasRole($role), 'user_id', __('knx_staff.errors.user_role_mismatch', ['role' => $role]));
    }

    private static function otherRows(int $organizationId, ?KnxEmployee $record): Builder
    {
        return KnxEmployee::query()
            ->where('organization_id', $organizationId)
            ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()));
    }

    private static function refuseIf(bool $condition, string $field, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages(['data.'.$field => $message]);
        }
    }

    /** Non-blocking: the linked account has no password (Microsoft), so the KNX app login can never work. */
    public static function hasNoPassword(?int $userId): bool
    {
        return $userId !== null
            && User::query()->whereKey($userId)->whereNull('password')->exists();
    }

    /** Non-blocking: the linked CAFCA employee is inactive in CAFCA. */
    public static function cafcaInactive(?int $cafcaId): bool
    {
        return $cafcaId !== null
            && BertelsMirrorEmployee::query()->whereKey($cafcaId)->where('fl_active', false)->exists();
    }

    /** After a save: one warning notification per non-blocking problem. */
    public static function notifyWarnings(KnxEmployee $employee): void
    {
        if (self::hasNoPassword($employee->user_id)) {
            Notification::make()->warning()
                ->title(__('knx_staff.warnings.no_password_title'))
                ->body(__('knx_staff.warnings.no_password'))
                ->persistent()
                ->send();
        }

        if (self::cafcaInactive($employee->cafca_employee_id)) {
            Notification::make()->warning()
                ->title(__('knx_staff.warnings.cafca_inactive_title'))
                ->body(__('knx_staff.warnings.cafca_inactive'))
                ->persistent()
                ->send();
        }
    }
}

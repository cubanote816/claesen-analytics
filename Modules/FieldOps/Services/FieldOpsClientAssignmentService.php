<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\FoClient;

/**
 * CLA-814 (LightAtlas B2): the only backoffice writer of fo_client_user.
 *
 * Two kinds of account carry client assignments: client contacts (portal access, the
 * four toggles apply) and technicians (scope of the clients they work on, fixed
 * capabilities). Any other role is refused here, on the server, whatever the form showed.
 */
class FieldOpsClientAssignmentService
{
    /** Roles that make a technician a broad-access / portal account: never combined with assignments. */
    private const TECHNICIAN_EXCLUDED_ROLES = ['client', 'project_manager', 'admin', 'super_admin'];

    /**
     * Assignment category of a set of role names, using the same rules as sync():
     * 'technician' (a valid technician: no client, no broad role), 'client' (client
     * without technician) or 'other'. Any change of category invalidates the rows.
     *
     * @param  iterable<int, string>  $roleNames
     */
    public function categoryForRoles(iterable $roleNames): string
    {
        $names = collect($roleNames);

        if ($names->contains('technician')) {
            return $names->intersect(self::TECHNICIAN_EXCLUDED_ROLES)->isEmpty() ? 'technician' : 'other';
        }

        return $names->contains('client') ? 'client' : 'other';
    }

    /**
     * @param  array<int, int|string>  $clientIds
     * @param  array<string, mixed>  $clientToggles  is_active, can_view, can_report, can_manage_contacts (client accounts only)
     *
     * @throws ValidationException
     */
    public function sync(User $user, array $clientIds, array $clientToggles = []): void
    {
        $clientIds = collect($clientIds)->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();

        $isTechnician = $user->hasRole('technician');
        $isClient = $user->hasRole('client');

        if (! $isTechnician && ! $isClient) {
            $this->refuseIf($clientIds !== [], 'role_not_allowed');

            return;
        }

        $this->refuseIf($clientIds !== [] && $isTechnician && $user->hasAnyRole(self::TECHNICIAN_EXCLUDED_ROLES), 'role_conflict');
        $this->refuseIf(
            $clientIds !== [] && FoClient::query()->whereKey($clientIds)->count() !== count($clientIds),
            'unknown_client',
        );

        $pivot = $isTechnician
            ? [
                'is_active' => true,
                'can_view' => true,
                'can_report' => false,
                'can_manage_contacts' => false,
            ]
            : [
                'is_active' => (bool) ($clientToggles['is_active'] ?? true),
                'can_view' => (bool) ($clientToggles['can_view'] ?? true),
                'can_report' => (bool) ($clientToggles['can_report'] ?? true),
                'can_manage_contacts' => (bool) ($clientToggles['can_manage_contacts'] ?? false),
            ];

        $user->fieldOpsClients()->sync(
            collect($clientIds)->mapWithKeys(fn (int $id): array => [$id => $pivot])->all(),
        );
    }

    private function refuseIf(bool $condition, string $reason): void
    {
        if ($condition) {
            throw ValidationException::withMessages([
                'data.client_ids' => __('users/resource.client_assignment.'.$reason),
            ]);
        }
    }
}

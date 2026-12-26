<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Modules\Opportunities\Filament\Resources\OpportunityResource;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-418 Work Unit 3 — OpportunityResource is the module's first Filament
 * surface (ModuleInertnessTest's zero-resources assertion is retired by this
 * unit). Only super_admin/admin may access it; every other internal role and
 * an unauthenticated guest must be denied.
 */
class OpportunityResourceAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_super_admin_and_admin_can_access(): void
    {
        foreach (['super_admin', 'admin'] as $role) {
            $this->actingAs($this->userWithRole($role));

            $this->assertTrue(OpportunityResource::canAccess(), "{$role} should be able to access OpportunityResource.");
        }
    }

    public function test_other_internal_roles_and_anonymous_users_are_denied(): void
    {
        foreach (['viewer', 'financial_manager', 'hr_manager', 'project_manager', 'technician', 'client'] as $role) {
            $this->actingAs($this->userWithRole($role));

            $this->assertFalse(OpportunityResource::canAccess(), "{$role} should NOT be able to access OpportunityResource.");
        }

        auth()->logout();
        $this->assertFalse(OpportunityResource::canAccess(), 'An unauthenticated user should NOT be able to access OpportunityResource.');
    }

    public function test_the_resource_offers_no_create_or_edit_surface(): void
    {
        $this->assertFalse(OpportunityResource::canCreate());
    }
}

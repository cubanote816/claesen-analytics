<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Services\ProductMirror;
use Modules\Magazijn\Tests\BertelsAccess;
use Modules\Magazijn\Tests\FakeCafca;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * KNX-84 S5: roles `seller` and `warehouse_worker`. warehouse_worker (alone) uses only the
 * Magazijn app — never a Filament panel; seller is an office user with the Bertels panel.
 */
final class BertelsSellerWarehouseRolesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $bertels;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        foreach (['super_admin', 'admin', 'viewer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->bertels = BertelsAccess::organization();
    }

    private function user(array $roles, ?int $organizationId = null): User
    {
        $user = User::factory()->create([
            'organization_id' => $organizationId ?? $this->bertels->id,
            'is_active' => true,
            'password_set_at' => now(),
        ]);
        foreach ($roles as $role) {
            $user->assignRole(Role::findOrCreate($role, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_the_migration_creates_the_roles_idempotently(): void
    {
        Role::whereIn('name', ['seller', 'warehouse_worker'])->delete();
        $migration = require base_path('database/migrations/2026_12_23_100000_create_seller_and_warehouse_worker_roles.php');

        $migration->up();
        $migration->up();

        foreach (['seller', 'warehouse_worker'] as $name) {
            $this->assertSame(1, Role::where('name', $name)->where('guard_name', 'web')->count(), $name);
        }
    }

    public function test_the_seeder_creates_the_roles_idempotently(): void
    {
        Role::whereIn('name', ['seller', 'warehouse_worker'])->delete();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (['seller', 'warehouse_worker'] as $name) {
            $this->assertSame(1, Role::where('name', $name)->where('guard_name', 'web')->count(), $name);
        }
    }

    public function test_a_warehouse_worker_alone_cannot_enter_any_panel(): void
    {
        $user = $this->user(['warehouse_worker']);

        $this->actingAs($user)->get('/bertels')->assertRedirect(route('auth.no-access'));
        $this->actingAs($user)->get('/bertels/users')->assertRedirect(route('auth.no-access'));
        $this->actingAs($user)->getJson('/bertels')->assertForbidden();
        $this->actingAs($user)->get('/')->assertForbidden();
        $this->assertFalse($user->hasPanelAccess());
    }

    public function test_a_warehouse_worker_alone_without_organization_cannot_enter_the_admin_panel(): void
    {
        $user = User::factory()->create(['organization_id' => null, 'is_active' => true, 'password_set_at' => now()]);
        $user->assignRole(Role::findOrCreate('warehouse_worker', 'web'));

        $this->actingAs($user)->get('/')->assertRedirect(route('auth.no-access'));
    }

    public function test_a_warehouse_worker_alone_uses_the_magazijn_api(): void
    {
        FakeCafca::use();
        app(ProductMirror::class)->sync();
        $user = $this->user(['warehouse_worker']);

        $this->actingAs($user)->getJson('/api/v1/magazijn/summary')->assertOk();
        $this->actingAs($user)->getJson('/api/v1/magazijn/me')->assertOk();
    }

    public function test_a_seller_enters_the_bertels_panel_and_not_the_admin_panel(): void
    {
        $user = $this->user(['seller']);

        $this->actingAs($user)->get('/bertels')->assertSuccessful();
        $this->actingAs($user)->get('/')->assertForbidden();
    }

    public function test_a_warehouse_worker_with_an_office_role_keeps_the_panel(): void
    {
        $this->actingAs($this->user(['warehouse_worker', 'seller']))->get('/bertels')->assertSuccessful();
    }

    public function test_the_claesen_create_form_does_not_offer_the_bertels_roles(): void
    {
        foreach (['internal', 'external'] as $type) {
            $offered = array_values(\Modules\Core\Filament\Resources\Users\Schemas\CreateUserForm::roleOptions($type));
            $this->assertNotContains('Seller', $offered, $type);
            $this->assertNotContains('Warehouse Worker', $offered, $type);
        }
    }

    public function test_the_roles_widen_nothing_on_the_claesen_side(): void
    {
        foreach (['seller', 'warehouse_worker'] as $role) {
            $user = $this->user([$role], Organization::claesenId());

            $this->assertFalse($user->hasPanelAccess(), $role);
            $this->actingAs($user)->get('/')->assertRedirect(route('auth.no-access'));
            $this->actingAs($user)->get('/bertels')->assertForbidden();
            $this->actingAs($user)->getJson('/api/v1/magazijn/summary')->assertForbidden();
        }
    }
}

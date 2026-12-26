<?php

namespace Modules\Magazijn\Tests;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Services\CafcaWriteBack;
use Modules\Magazijn\Support\MagazijnAccess;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** KNX-85 S2, S6.2: `magazijn.write_cafca`, created idempotently, for admin and not for warehouse_worker. */
class CafcaWritePermissionTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private function migration(): object
    {
        return require base_path('Modules/Magazijn/database/migrations/2026_12_24_120000_create_magazijn_write_cafca_permission.php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        foreach (['admin', 'warehouse_worker', 'super_admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    public function test_the_migration_creates_the_permission_for_admin_only_and_is_idempotent(): void
    {
        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(1, Permission::where('name', 'magazijn.write_cafca')->where('guard_name', 'web')->count());
        $this->assertTrue(Role::findByName('admin', 'web')->hasPermissionTo('magazijn.write_cafca'));
        $this->assertFalse(Role::findByName('warehouse_worker', 'web')->hasPermissionTo('magazijn.write_cafca'));
    }

    public function test_the_seeder_grants_it_to_admin_and_not_to_warehouse_worker(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(1, Permission::where('name', 'magazijn.write_cafca')->count());
        $this->assertTrue(Role::findByName('admin', 'web')->hasPermissionTo('magazijn.write_cafca'));
        $this->assertFalse(Role::findByName('warehouse_worker', 'web')->hasPermissionTo('magazijn.write_cafca'));
    }

    public function test_an_admin_a_user_with_the_permission_and_a_super_admin_may_write_a_worker_may_not(): void
    {
        $this->migration()->up();
        $this->switchOn();
        $service = app(CafcaWriteBack::class);

        $this->assertTrue($service->mayWrite($this->officeUser([], ['admin'])));
        $this->assertTrue($service->mayWrite($this->officeUser([], ['super_admin'])));
        $worker = $this->officeUser([], ['warehouse_worker']);
        $this->assertFalse($service->mayWrite($worker));

        $worker->givePermissionTo('magazijn.write_cafca'); // grantable per user (S2)
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertTrue($service->mayWrite($worker->fresh()));
        $this->assertFalse($service->mayWrite(null));
    }

    public function test_the_switch_off_overrules_the_permission_and_inactive_or_foreign_users_never_write(): void
    {
        $this->migration()->up();
        $admin = $this->officeUser([], ['admin']);
        $this->assertFalse(app(CafcaWriteBack::class)->mayWrite($admin), 'switch off by default');

        $this->switchOn();
        $this->assertFalse(app(CafcaWriteBack::class)->mayWrite($this->officeUser(['is_active' => false], ['admin'])));
        $foreign = User::factory()->create(['is_active' => true, 'organization_id' => Organization::factory()->create()->id]);
        $foreign->assignRole('admin');
        $this->assertFalse(MagazijnAccess::mayWriteCafca($foreign));
    }
}

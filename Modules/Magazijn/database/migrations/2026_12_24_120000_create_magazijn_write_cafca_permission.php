<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * KNX-85 S6.2: the permission to write a stock count to CAFCA. deploy.sh only runs `migrate`, never
 * the seeder, so it is created here too (RolesAndPermissionsSeeder keeps the same grant for fresh
 * installs). Granted to `admin` by default, never to `warehouse_worker`; super_admin passes through
 * the Gate. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('magazijn.write_cafca', 'web');

        Role::query()->where('name', 'admin')->where('guard_name', 'web')->first()?->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Deliberately non-destructive: users may already hold the permission. */
    public function down(): void {}
};

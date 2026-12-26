<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * KNX-84 S5: the Electro Bertels office role `seller` and the Magazijn-app-only role
     * `warehouse_worker`. deploy.sh only runs `migrate`, never the seeder, so the roles are
     * created here too (RolesAndPermissionsSeeder keeps the same two rows for fresh installs).
     * Idempotent, and never touches the sort of a role that already exists.
     */
    public function up(): void
    {
        foreach (['seller' => 11, 'warehouse_worker' => 12] as $name => $sort) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['sort' => $sort]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Deliberately non-destructive: users may already hold these roles. */
    public function down(): void {}
};

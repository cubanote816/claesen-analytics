<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // Create standard roles with logical sorting
        $roles = [
            'super_admin' => 1,
            'admin' => 2,
            'project_manager' => 3,
            'financial_manager' => 4,
            'hr_manager' => 5,
            'viewer' => 6,
            'client' => 7,
            'technician' => 8,
            // CLA-604: app access for the Electro Bertels KNX domain. These grant
            // NO Filament panel access on purpose — User::hasPanelAccess() does
            // not list them, so a Bertels employee gets no panel access
            // (→ /auth/no-access): Kantoor and Veld are their own apps. What someone *is*
            // inside that domain (lead/planner/technician) is
            // knx_employees.knx_role, a business role, not a permission.
            'knx_office' => 9,
            'knx_field' => 10,
            // KNX-84: Electro Bertels office seller (Bertels panel, like the other office roles)
            // and warehouse worker (Magazijn app only — User::isWarehouseWorkerOnly() keeps the
            // panels shut). Neither is in User::hasPanelAccess(), so neither enters Claesen's admin.
            'seller' => 11,
            'warehouse_worker' => 12,
        ];

        foreach ($roles as $roleName => $sort) {
            Role::updateOrCreate(
                ['name' => $roleName, 'guard_name' => 'web'],
                ['sort' => $sort]
            );
        }

        // CLA-364: broad (unscoped) FieldOps data access is the exception, not the
        // default — only these roles keep seeing every client's data. Everyone else
        // (technician included) is scoped to whichever FoClient records get
        // assigned to them via Users > fieldOpsClients in Filament.
        // CLA-377: project_manager was moved back into the unscoped group (business
        // decision) so PMs see every client without needing an explicit
        // fieldOpsClients assignment.
        $viewAllClients = Permission::findOrCreate('fieldops.view-all-clients', 'web');
        foreach (['super_admin', 'admin', 'project_manager', 'financial_manager', 'hr_manager', 'viewer'] as $roleName) {
            Role::findByName($roleName, 'web')->givePermissionTo($viewAllClients);
        }

        // CLA-496: write capabilities on FieldOps infrastructure (Complex/Terrain/
        // Structure/LuminaireFrame/Luminaire/ElectricalBoard) are separate from
        // fieldops.view-all-clients above — a role can see everything and still not
        // be allowed to mutate it (financial_manager/hr_manager/viewer). Mirrors the
        // grants already applied by migration 2026_08_28_036 for a fresh install
        // where that migration ran before these roles existed.
        $infrastructurePermissions = [
            'fieldops.create',
            'fieldops.update',
            'fieldops.delete-infrastructure',
            'fieldops.media',
            'fieldops.ai',
        ];
        foreach ($infrastructurePermissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        Role::findByName('super_admin', 'web')->givePermissionTo($infrastructurePermissions);
        Role::findByName('admin', 'web')->givePermissionTo($infrastructurePermissions);

        $scopedWritePermissions = ['fieldops.create', 'fieldops.update', 'fieldops.media', 'fieldops.ai'];
        Role::findByName('project_manager', 'web')->givePermissionTo($scopedWritePermissions);
        Role::findByName('technician', 'web')->givePermissionTo($scopedWritePermissions);

        // F4/CLA-476: bulk PII export and on-demand GDPR erasure are sensitive
        // enough to keep to the same two roles CLA-496 already trusted with
        // FieldOps infrastructure writes.
        $leadPrivacyPermissions = [
            'website.export-consultation-requests',
            'website.erase-consultation-pii',
        ];
        foreach ($leadPrivacyPermissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        Role::findByName('super_admin', 'web')->givePermissionTo($leadPrivacyPermissions);
        Role::findByName('admin', 'web')->givePermissionTo($leadPrivacyPermissions);

        // KNX-85: writing a stock count to CAFCA. Admin by default (super_admin passes through the
        // Gate); never warehouse_worker, but grantable per user or role. Same grant as the migration
        // Modules/Magazijn/database/migrations/2026_12_24_120000_create_magazijn_write_cafca_permission.php.
        Role::findByName('admin', 'web')->givePermissionTo(Permission::findOrCreate('magazijn.write_cafca', 'web'));

        $superAdminRole = Role::findByName('super_admin');

        // Create a Super Admin User
        $user = User::firstOrCreate([
            'email' => 'admin@claesen-analytics.com',
        ], [
            'name' => 'Super Admin',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            // F1/P2 (docs/ai/adr-multi-organization.md).
            'organization_id' => Organization::claesenId(),
        ]);

        $user->assignRole($superAdminRole);
    }
}

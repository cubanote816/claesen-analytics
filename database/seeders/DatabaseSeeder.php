<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Core\Models\User;
use Modules\FieldOps\Database\Seeders\FieldOpsCatalogSeeder;
use Modules\FieldOps\Database\Seeders\FieldOpsDemoDataSeeder;
use Modules\FieldOps\Database\Seeders\FoMaintenanceTypeSeeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Development/QA only (CLA-878): it creates named super_admin accounts and demo FieldOps
     * data. Production catalogs load through FieldOpsInitialCatalogSeeder instead.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DatabaseSeeder creates demo users and demo data and must never run in production.');
        }

        $user1 = User::factory()->create([
            'name' => 'Bert Bertels',
            'email' => 'bert.Bertels@claesen-verlichting.be',
        ]);
        $user2 = User::factory()->create([
            'name' => 'Bert Kenis',
            'email' => 'bert.kenis@claesen-verlichting.be',
        ]);
        $user3 = User::factory()->create([
            'name' => 'Orelvys Cuellar',
            'email' => 'orelvys.cuellar@claesen-verlichting.be',
        ]);

        $this->call([
            RolesAndPermissionsSeeder::class,
            ProjectInsightSeeder::class,
            FieldOpsCatalogSeeder::class,
            FoMaintenanceTypeSeeder::class,
            FieldOpsDemoDataSeeder::class,
        ]);

        $user1->syncRoles(['super_admin']);
        $user2->syncRoles(['admin']);
        $user3->syncRoles(['super_admin']);
    }
}

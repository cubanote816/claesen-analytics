<?php

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Models\FoMaintenanceType;

class FoMaintenanceTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = FieldOpsCatalogValues::maintenanceTypes();

        foreach ($types as $code => $name) {
            FoMaintenanceType::firstOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}

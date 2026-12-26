<?php

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Models\LuminaireSubgroup;

class LuminaireSubgroupSeeder extends Seeder
{
    public function run(): void
    {
        $subgroups = FieldOpsCatalogValues::luminaireSubgroups();

        foreach ($subgroups as $subgroup) {
            LuminaireSubgroup::updateOrCreate($subgroup, $subgroup);
        }
    }
}

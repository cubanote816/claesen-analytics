<?php

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Models\ElectricalBoardType;

// Ported from the deprecated satellite (api-claesen-sport-app) — original data
// also had an 'es' locale, dropped per FO-008 (canonical FieldOps locales are
// nl/en/fr/de). 'de' values are new, not present in the old seeder.
class ElectricalBoardTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = FieldOpsCatalogValues::electricalBoardTypes();

        foreach ($types as $name) {
            ElectricalBoardType::firstOrCreate(['name->en' => $name['en']], ['name' => $name]);
        }
    }
}

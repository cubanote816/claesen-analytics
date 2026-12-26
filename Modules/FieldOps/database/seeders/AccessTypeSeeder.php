<?php

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Models\AccessType;

// Ported from the deprecated satellite (api-claesen-sport-app) — original data
// also had an 'es' locale, dropped per FO-008 (canonical FieldOps locales are
// nl/en/fr/de). 'de' values are new, not present in the old seeder.
class AccessTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = FieldOpsCatalogValues::accessTypes();

        foreach ($types as $name) {
            AccessType::firstOrCreate(['name->en' => $name['en']], ['name' => $name]);
        }
    }
}

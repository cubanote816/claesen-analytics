<?php

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Models\StructureType;

// Ported from the deprecated satellite (api-claesen-sport-app) — original data
// also had an 'es' locale, dropped per FO-008 (canonical FieldOps locales are
// nl/en/fr/de). 'de' values are new, not present in the old seeder.
//
// CLA-878: the old `hinged` row mixed two masts, so the catalog is now seeded already
// split: `lattice` (Vakwerkmast) and `hinged` (Kantelmast). Environments that still hold
// the old rows get them converted by the 2026_12_30_043 migration, not by this seeder.
class StructureTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = FieldOpsCatalogValues::structureTypes();

        foreach ($types as $type) {
            $this->seedType($type);
        }
    }

    /**
     * Create-only per row, safe to re-run: never overwrites names or colour edited in the
     * panel, never duplicates a row. Looks at soft-deleted rows too (`code` is unique across
     * them, and a type deleted on purpose stays deleted). Models events are off: every locale
     * is already filled, so there is nothing for the AI translation job to do.
     *
     * @param  array{en: string, nl: string, fr: string, de: string, code: ?string, pin_color: ?string}  $type
     */
    private function seedType(array $type): void
    {
        ['code' => $code, 'pin_color' => $pinColor] = $type;
        $name = collect($type)->only(['en', 'nl', 'fr', 'de'])->all();

        if ($code !== null && StructureType::withTrashed()->where('code', $code)->exists()) {
            return;
        }

        // An old row without a code (e.g. «Conical» from before CLA-277) is reused, so
        // it only gets its code filled in, plus the catalog colour when it has none (a colour
        // already set is never touched). A soft-deleted one is left as it is. «Other» has no
        // code and is matched this way only.
        $existing = StructureType::withTrashed()->whereNull('code')->where('name->en', $name['en'])->first();

        if ($existing !== null) {
            if ($code !== null && ! $existing->trashed()) {
                StructureType::withoutEvents(fn () => $existing->forceFill([
                    'code' => $code,
                    'pin_color' => $existing->pin_color ?? $pinColor,
                ])->save());
            }

            return;
        }

        StructureType::withoutEvents(fn () => StructureType::create([
            'name' => $name,
            'code' => $code,
            'pin_color' => $pinColor,
            'ai_translation_status' => 'complete',
        ]));
    }
}

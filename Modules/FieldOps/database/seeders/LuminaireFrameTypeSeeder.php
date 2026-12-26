<?php

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Models\LuminaireFrameType;

// Unlike the old satellite (api-claesen-sport-app), LuminaireFrameType here is a
// plain string (no HasTranslations) — no locale variants to port. The name of
// each type is the name of its reference image (CLA-278), not an arbitrary label.
class LuminaireFrameTypeSeeder extends Seeder
{
    public function run(): void
    {
        // Superseded by the real headframe catalog below. Soft-deleted (not
        // force-deleted): existing fo_luminaire_frames rows can already reference
        // these ids (FK constraint), and the admin table hides trashed rows by
        // default while still allowing a manual Restore (LuminaireFrameTypeResource).
        LuminaireFrameType::whereIn('name', FieldOpsCatalogValues::supersededLuminaireFrameTypeNames())
            ->get()
            ->each(fn (LuminaireFrameType $type) => $type->delete());

        $types = FieldOpsCatalogValues::luminaireFrameTypes();

        foreach ($types as $type) {
            LuminaireFrameType::updateOrCreate(['name' => $type['name']], ['image' => $type['image']]);
        }
    }
}

<?php

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Models\LuminaireSubgroup;
use Modules\FieldOps\Models\LuminaireType;

class LuminaireTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = FieldOpsCatalogValues::luminaireTypes();

        foreach ($types as $type) {
            $subgroup = LuminaireSubgroup::query()
                ->where('group_name', $type['group_name'])
                ->where('brand', $type['brand'])
                ->first();

            if (! $subgroup) {
                continue;
            }

            LuminaireType::updateOrCreate(
                [
                    'luminaire_subgroup_id' => $subgroup->id,
                    'model_reference' => $type['model_reference'],
                ],
                [
                    'name' => $type['model_reference'],
                    'product_family' => $type['product_family'],
                    'typical_application' => $type['typical_application'],
                    'image' => $type['image'],
                    'image_source_url' => $type['image_source_url'],
                ],
            );
        }
    }
}

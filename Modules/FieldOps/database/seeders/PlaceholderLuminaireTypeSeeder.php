<?php

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Models\LuminaireSubgroup;
use Modules\FieldOps\Models\LuminaireType;

/**
 * CLA-391 (CLA-390 Fase 2) — a single, deliberately generic catalog entry
 * used for luminaires detected by the AI in a frame photo whose type could
 * not be identified. It is never presented to the technician as a real
 * product choice in the normal "add luminaire" flow (it lives outside the
 * real brand subgroups) — it only gets assigned automatically when
 * confirming an unidentified detection, so the installation still records a
 * real position instead of being skipped, until it's swapped for the real
 * type via the existing "Replace luminaire" flow (CLA-265).
 */
class PlaceholderLuminaireTypeSeeder extends Seeder
{
    public const SUBGROUP_BRAND = FieldOpsCatalogValues::PLACEHOLDER_BRAND;

    public const TYPE_NAME = FieldOpsCatalogValues::PLACEHOLDER_TYPE_NAME;

    public function run(): void
    {
        $subgroupValues = FieldOpsCatalogValues::placeholderLuminaireSubgroup();
        $subgroup = LuminaireSubgroup::updateOrCreate($subgroupValues, $subgroupValues);

        $typeValues = FieldOpsCatalogValues::placeholderLuminaireType();

        LuminaireType::updateOrCreate(
            [
                'luminaire_subgroup_id' => $subgroup->id,
                'name' => $typeValues['name'],
            ],
            [
                'product_family' => $typeValues['product_family'],
                'model_reference' => $typeValues['model_reference'],
                'typical_application' => $typeValues['typical_application'],
                'image' => $typeValues['image'],
                'image_source_url' => $typeValues['image_source_url'],
            ],
        );
    }

    /**
     * @return array{luminaire_type_id: int, luminaire_subgroup_id: int}|null
     *                                                                        Null when the one-time seed hasn't run yet in this environment.
     */
    public static function resolveIds(): ?array
    {
        $type = LuminaireType::whereHas('subgroup', function ($query): void {
            $query->where('group_name', FieldOpsCatalogValues::PLACEHOLDER_GROUP_NAME)->where('brand', self::SUBGROUP_BRAND);
        })
            ->where('name', self::TYPE_NAME)
            ->first();

        return $type ? [
            'luminaire_type_id' => $type->id,
            'luminaire_subgroup_id' => $type->luminaire_subgroup_id,
        ] : null;
    }
}

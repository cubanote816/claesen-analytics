<?php

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Models\TerrainType;

// Ported from the deprecated satellite (api-claesen-sport-app) — original data
// also had an 'es' locale, dropped per FO-008 (canonical FieldOps locales are
// nl/en/fr/de). 'de' values are new, not present in the old seeder. Note the
// translatable attribute here is 'type', not 'name' (see TerrainType model).
//
// `code` + `pin_color` (CLA-256) are the single source of truth for the Leaflet
// pin rendered per terrain type — Filament (TerrainResource::resolveTerrainPinVariants())
// and the Claesen-Sport frontend both key off `code` and read `pin_color` instead of
// hardcoding their own palettes. Colors are drawn from each sport's real surface
// (grass, Belgian blue hockey turf, athletics track red, etc.), approved in the pin
// design review 2026-07-11/12.
class TerrainTypeSeeder extends Seeder
{
    /**
     * Alias of the shared source, kept so existing callers of `TerrainTypeSeeder::DEFAULT_DIMENSIONS` keep working.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    public const DEFAULT_DIMENSIONS = FieldOpsCatalogValues::TERRAIN_DEFAULT_DIMENSIONS;

    public function run(): void
    {
        $types = FieldOpsCatalogValues::terrainTypes();

        foreach ($types as $type) {
            $translations = [
                'en' => $type['en'],
                'nl' => $type['nl'],
                'fr' => $type['fr'],
                'de' => $type['de'],
            ];

            // Backfill existing rows from the original (pre-CLA-256) seeder run, which had
            // no `code` yet and matched only on the translated 'en' value.
            $existing = TerrainType::query()->where('code', $type['code'])->first()
                ?? TerrainType::query()->whereNull('code')->where('type->en', $type['en'])->first();

            $dimensions = self::DEFAULT_DIMENSIONS[$type['code']] ?? null;

            if ($existing) {
                $attributes = ['code' => $type['code'], 'pin_color' => $type['pin_color']];

                if ($dimensions !== null && $existing->default_length_m === null && $existing->default_width_m === null) {
                    $attributes['default_length_m'] = $dimensions[0];
                    $attributes['default_width_m'] = $dimensions[1];
                }

                $existing->fill($attributes)->save();

                continue;
            }

            TerrainType::create([
                'code' => $type['code'],
                'pin_color' => $type['pin_color'],
                'default_length_m' => $dimensions[0] ?? null,
                'default_width_m' => $dimensions[1] ?? null,
                'type' => $translations,
            ]);
        }
    }
}

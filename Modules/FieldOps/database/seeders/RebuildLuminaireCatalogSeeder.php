<?php

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Models\FoMaintenanceRecord;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminairePosition;
use Modules\FieldOps\Models\LuminaireSubgroup;
use Modules\FieldOps\Models\LuminaireType;
use RuntimeException;

/**
 * Destructively rebuilds only the luminaire catalog and its dependent records.
 * Luminaire frames and maintenance belonging to other equipment are preserved.
 *
 * Never in production (CLA-878): it deletes every luminaire. Production gets its catalog from
 * FieldOpsInitialCatalogSeeder, which only creates.
 */
class RebuildLuminaireCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('RebuildLuminaireCatalogSeeder deletes every luminaire and must never run in production.');
        }

        DB::transaction(function (): void {
            FoMaintenanceRecord::withTrashed()
                ->where('maintainable_type', Luminaire::class)
                ->forceDelete();

            Luminaire::withTrashed()->forceDelete();
            LuminairePosition::query()->delete();
            LuminaireType::query()->delete();
            LuminaireSubgroup::query()->delete();

            $this->call([
                LuminaireSubgroupSeeder::class,
                LuminaireTypeSeeder::class,
                PlaceholderLuminaireTypeSeeder::class,
            ]);
        });
    }
}

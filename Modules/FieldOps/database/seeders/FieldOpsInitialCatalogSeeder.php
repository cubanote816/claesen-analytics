<?php

declare(strict_types=1);

namespace Modules\FieldOps\Database\Seeders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Models\AccessType;
use Modules\FieldOps\Models\ElectricalBoardType;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\LuminaireFrameType;
use Modules\FieldOps\Models\LuminaireSubgroup;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Models\SafetyType;
use Modules\FieldOps\Models\StructureType;
use Modules\FieldOps\Models\TerrainType;
use RuntimeException;

/**
 * CLA-878 / S7: the one-time catalog load for an environment that has none (production).
 *
 * Unlike the regular catalog seeders it never updates anything:
 *  - every group is loaded only when its table is empty, soft-deleted rows included; a table
 *    with any row is skipped and reported, so panel edits and rows deleted on purpose survive;
 *  - maintenance types create only the codes that do not exist (trashed ones included); the
 *    `replacement` and `removal` rows written by the migrations are never touched;
 *  - the luminaire block (subgroups + types + the «unidentified» placeholder) is all or nothing:
 *    loaded only when both fo_luminaire_subgroups and fo_luminaire_types are empty;
 *  - everything runs in one transaction with model events off, so no translation job is
 *    queued (every locale is already filled) and a failure leaves no partial load;
 *  - before writing anything, every catalog image must exist under public_path(); if one is
 *    missing it throws, naming them, and writes nothing.
 *
 * It prints the created ids per table, then a single JSON line {"table": [ids]} so the undo SQL
 * can delete by id instead of by a timestamp. The values come from FieldOpsCatalogValues, the
 * same source the regular seeders use.
 *
 * Run: php artisan db:seed --class="Modules\FieldOps\Database\Seeders\FieldOpsInitialCatalogSeeder" --force
 */
class FieldOpsInitialCatalogSeeder extends Seeder
{
    private const ACCESS = 'fo_access_types';

    private const ELECTRICAL_BOARD = 'fo_electrical_board_types';

    private const SAFETY = 'fo_safety_types';

    private const STRUCTURE = 'fo_structure_types';

    private const TERRAIN = 'fo_terrain_types';

    private const FRAME = 'fo_luminaire_frame_types';

    private const SUBGROUP = 'fo_luminaire_subgroups';

    private const LUMINAIRE = 'fo_luminaire_types';

    private const MAINTENANCE = 'fo_maintenance_types';

    /** @var array<string, list<int>> created ids per table, in report order */
    private array $created = [];

    /** @var list<string> */
    private array $lines = [];

    public function run(): void
    {
        $missing = $this->missingImages();

        if ($missing !== []) {
            throw new RuntimeException(
                'FieldOpsInitialCatalogSeeder: '.count($missing).' catalog image(s) missing under public/, nothing was written: '
                .implode(', ', $missing)
            );
        }

        $this->created = array_fill_keys([
            self::ACCESS, self::ELECTRICAL_BOARD, self::SAFETY, self::STRUCTURE, self::TERRAIN,
            self::FRAME, self::SUBGROUP, self::LUMINAIRE, self::MAINTENANCE,
        ], []);
        $this->lines = [];

        DB::transaction(function (): void {
            Model::withoutEvents(function (): void {
                $this->loadNamed(self::ACCESS, AccessType::class, FieldOpsCatalogValues::accessTypes());
                $this->loadNamed(self::ELECTRICAL_BOARD, ElectricalBoardType::class, FieldOpsCatalogValues::electricalBoardTypes());
                $this->loadNamed(self::SAFETY, SafetyType::class, FieldOpsCatalogValues::safetyTypes());
                $this->loadStructureTypes();
                $this->loadTerrainTypes();
                $this->loadFrameTypes();
                $this->loadLuminaireBlock();
                $this->loadMaintenanceTypes();
            });
        });

        // Report after the commit: a rolled-back load must not print ids that do not exist.
        foreach ($this->lines as $line) {
            $this->command?->line($line);
        }
        $this->command?->line(json_encode($this->created, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * @return list<string> catalog image paths (as stored, with leading slash) with no file under public_path()
     */
    private function missingImages(): array
    {
        $images = array_merge(
            array_column(FieldOpsCatalogValues::luminaireFrameTypes(), 'image'),
            array_column(FieldOpsCatalogValues::luminaireTypes(), 'image'),
        );

        return array_values(array_filter(
            array_unique($images),
            fn (string $image) => ! is_file(public_path(ltrim($image, '/'))),
        ));
    }

    /** Rows in the table, soft-deleted included. */
    private function existingRows(string $table): int
    {
        return DB::table($table)->count();
    }

    /** Reports the table as skipped when it already has rows. */
    private function skipIfNotEmpty(string $table): bool
    {
        $existing = $this->existingRows($table);

        if ($existing === 0) {
            return false;
        }

        $this->lines[] = "{$table}: skipped ({$existing} existing rows)";

        return true;
    }

    /** @param  list<int>  $ids */
    private function reportCreated(string $table, array $ids): void
    {
        $this->created[$table] = $ids;
        $this->lines[] = $ids === []
            ? "{$table}: created 0"
            : sprintf('%s: created %d [ids %s]', $table, count($ids), implode(',', $ids));
    }

    /**
     * `ai_translation_status = complete` for the tables that have the column: every locale
     * is already filled, so there is nothing for the translation job to do.
     *
     * @return array<string, string>
     */
    private function completeStatus(string $table): array
    {
        return Schema::hasColumn($table, 'ai_translation_status') ? ['ai_translation_status' => 'complete'] : [];
    }

    /**
     * @param  class-string<Model>  $model
     * @param  list<array{en: string, nl: string, fr: string, de: string}>  $names
     */
    private function loadNamed(string $table, string $model, array $names): void
    {
        if ($this->skipIfNotEmpty($table)) {
            return;
        }

        $ids = [];
        foreach ($names as $name) {
            $ids[] = (int) $model::query()->create(['name' => $name] + $this->completeStatus($table))->getKey();
        }

        $this->reportCreated($table, $ids);
    }

    private function loadStructureTypes(): void
    {
        if ($this->skipIfNotEmpty(self::STRUCTURE)) {
            return;
        }

        $ids = [];
        foreach (FieldOpsCatalogValues::structureTypes() as $type) {
            $ids[] = (int) StructureType::query()->create([
                'name' => $this->translations($type),
                'code' => $type['code'],
                'pin_color' => $type['pin_color'],
            ] + $this->completeStatus(self::STRUCTURE))->getKey();
        }

        $this->reportCreated(self::STRUCTURE, $ids);
    }

    private function loadTerrainTypes(): void
    {
        if ($this->skipIfNotEmpty(self::TERRAIN)) {
            return;
        }

        $dimensions = FieldOpsCatalogValues::terrainDefaultDimensions();

        $ids = [];
        foreach (FieldOpsCatalogValues::terrainTypes() as $type) {
            $ids[] = (int) TerrainType::query()->create([
                'code' => $type['code'],
                'pin_color' => $type['pin_color'],
                'default_length_m' => $dimensions[$type['code']][0] ?? null,
                'default_width_m' => $dimensions[$type['code']][1] ?? null,
                'type' => $this->translations($type),
            ] + $this->completeStatus(self::TERRAIN))->getKey();
        }

        $this->reportCreated(self::TERRAIN, $ids);
    }

    private function loadFrameTypes(): void
    {
        if ($this->skipIfNotEmpty(self::FRAME)) {
            return;
        }

        $ids = [];
        foreach (FieldOpsCatalogValues::luminaireFrameTypes() as $type) {
            $ids[] = (int) LuminaireFrameType::query()->create([
                'name' => $type['name'],
                'image' => $type['image'],
            ] + $this->completeStatus(self::FRAME))->getKey();
        }

        $this->reportCreated(self::FRAME, $ids);
    }

    /** Subgroups, types and the placeholder: all of it, or none of it. */
    private function loadLuminaireBlock(): void
    {
        $subgroupRows = $this->existingRows(self::SUBGROUP);
        $typeRows = $this->existingRows(self::LUMINAIRE);

        if ($subgroupRows > 0 || $typeRows > 0) {
            $this->lines[] = self::SUBGROUP.": skipped ({$subgroupRows} existing rows)";
            $this->lines[] = self::LUMINAIRE.": skipped ({$typeRows} existing rows)";
            $this->lines[] = 'luminaire block not loaded: subgroups, types and the placeholder load only when both tables are empty';

            return;
        }

        $subgroupIds = [];
        $subgroups = array_merge(
            FieldOpsCatalogValues::luminaireSubgroups(),
            [FieldOpsCatalogValues::placeholderLuminaireSubgroup()],
        );

        foreach ($subgroups as $subgroup) {
            $subgroupIds[$this->subgroupKey($subgroup)] = (int) LuminaireSubgroup::query()
                ->create($subgroup + $this->completeStatus(self::SUBGROUP))
                ->getKey();
        }

        $typeIds = [];
        foreach (FieldOpsCatalogValues::luminaireTypes() as $type) {
            $typeIds[] = (int) LuminaireType::query()->create([
                'luminaire_subgroup_id' => $subgroupIds[$this->subgroupKey($type)],
                'name' => $type['model_reference'],
                'product_family' => $type['product_family'],
                'model_reference' => $type['model_reference'],
                'typical_application' => $type['typical_application'],
                'image' => $type['image'],
                'image_source_url' => $type['image_source_url'],
            ] + $this->completeStatus(self::LUMINAIRE))->getKey();
        }

        $placeholder = FieldOpsCatalogValues::placeholderLuminaireType();
        $typeIds[] = (int) LuminaireType::query()->create([
            'luminaire_subgroup_id' => $subgroupIds[$this->subgroupKey(FieldOpsCatalogValues::placeholderLuminaireSubgroup())],
        ] + $placeholder + $this->completeStatus(self::LUMINAIRE))->getKey();

        $this->reportCreated(self::SUBGROUP, array_values($subgroupIds));
        $this->reportCreated(self::LUMINAIRE, $typeIds);
    }

    /**
     * Creates only the codes that do not exist. A code that exists, active or trashed, is left
     * exactly as it is: `replacement` and `removal` come from migrations (and `replacement` is
     * deliberately `completed`, not `complete`), and a trashed type was deleted on purpose.
     */
    private function loadMaintenanceTypes(): void
    {
        $existing = FoMaintenanceType::withTrashed()
            ->whereIn('code', array_keys(FieldOpsCatalogValues::maintenanceTypes()))
            ->get()
            ->keyBy('code');

        $ids = [];
        $untouched = [];

        foreach (FieldOpsCatalogValues::maintenanceTypes() as $code => $name) {
            if ($existing->has($code)) {
                $row = $existing->get($code);
                $untouched[] = sprintf('%s (id %d%s)', $code, $row->id, $row->trashed() ? ', trashed' : '');

                continue;
            }

            $ids[] = (int) FoMaintenanceType::query()->create(
                ['code' => $code, 'name' => $name] + $this->completeStatus(self::MAINTENANCE)
            )->getKey();
        }

        $this->reportCreated(self::MAINTENANCE, $ids);

        if ($untouched !== []) {
            $this->lines[] = self::MAINTENANCE.': left untouched '.implode(', ', $untouched);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{en: string, nl: string, fr: string, de: string}
     */
    private function translations(array $values): array
    {
        return [
            'en' => $values['en'],
            'nl' => $values['nl'],
            'fr' => $values['fr'],
            'de' => $values['de'],
        ];
    }

    /** @param  array<string, mixed>  $values */
    private function subgroupKey(array $values): string
    {
        return $values['group_name'].'|'.$values['brand'];
    }
}

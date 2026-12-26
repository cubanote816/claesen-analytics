<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Modules\FieldOps\Database\Seeders\AccessTypeSeeder;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Database\Seeders\ElectricalBoardTypeSeeder;
use Modules\FieldOps\Database\Seeders\FieldOpsCatalogSeeder;
use Modules\FieldOps\Database\Seeders\FieldOpsInitialCatalogSeeder;
use Modules\FieldOps\Database\Seeders\FoMaintenanceTypeSeeder;
use Modules\FieldOps\Database\Seeders\LuminaireFrameTypeSeeder;
use Modules\FieldOps\Database\Seeders\PlaceholderLuminaireTypeSeeder;
use Modules\FieldOps\Database\Seeders\TerrainTypeSeeder;
use Modules\FieldOps\Models\AccessType;
use Modules\FieldOps\Models\ElectricalBoardType;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Services\GeminiService;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-878 / S7-S9: the production initial catalog load.
 *
 * Production starts with every catalog table empty except fo_maintenance_types, which holds
 * the two rows the migrations wrote (replacement, removal). The load must create the rest
 * once, never touch what exists (panel edits, soft-deleted rows, the two migration rows),
 * queue no translation job, and print the created ids so the undo SQL can delete by id.
 */
class FieldOpsInitialCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    /** Tables of the load, in the order the seeder reports them. */
    private const TABLES = [
        'fo_access_types',
        'fo_electrical_board_types',
        'fo_safety_types',
        'fo_structure_types',
        'fo_terrain_types',
        'fo_luminaire_frame_types',
        'fo_luminaire_subgroups',
        'fo_luminaire_types',
        'fo_maintenance_types',
    ];

    /** Expected rows after the first load on an empty database. */
    private const EXPECTED_COUNTS = [
        'fo_access_types' => 4,
        'fo_electrical_board_types' => 3,
        'fo_safety_types' => 4,
        'fo_structure_types' => 5,
        'fo_terrain_types' => 19,
        'fo_luminaire_frame_types' => 6,
        'fo_luminaire_subgroups' => 6,
        'fo_luminaire_types' => 11,
        'fo_maintenance_types' => 5,
    ];

    private ?string $scratchPublicPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->mock(GeminiService::class, fn ($m) => $m->shouldNotReceive('translateAndDetect'));
    }

    protected function tearDown(): void
    {
        if ($this->scratchPublicPath !== null) {
            File::deleteDirectory($this->scratchPublicPath);
        }

        parent::tearDown();
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    /** Runs the seeder through the real `db:seed` command and returns what it printed. */
    private function load(): string
    {
        $exit = Artisan::call('db:seed', ['--class' => FieldOpsInitialCatalogSeeder::class, '--no-interaction' => true]);
        $this->assertSame(0, $exit);

        return Artisan::output();
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
    }

    /** @return list<int> */
    private function ids(string $table): array
    {
        return DB::table($table)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The JSON summary: the last output line that is a JSON object. `db:seed` itself prints a
     * trailing "... DONE" line after the seeder's own output.
     *
     * @return array<string, mixed>
     */
    private function summary(string $output): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $output)), fn (string $l) => str_starts_with($l, '{') && str_ends_with($l, '}')));
        $this->assertNotEmpty($lines, 'the output must contain the JSON summary line');

        return json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, object> maintenance rows keyed by code */
    private function maintenanceRows(): array
    {
        return DB::table('fo_maintenance_types')->get()->keyBy('code')->all();
    }

    /** Makes public_path() point at a scratch dir holding every catalog image except `$omit`. */
    private function usePublicPathWithoutImages(array $omit): void
    {
        $this->scratchPublicPath = sys_get_temp_dir().'/lightatlas-public-'.bin2hex(random_bytes(6));
        $images = array_merge(
            array_column(FieldOpsCatalogValues::luminaireFrameTypes(), 'image'),
            array_column(FieldOpsCatalogValues::luminaireTypes(), 'image'),
        );

        foreach ($images as $image) {
            if (in_array($image, $omit, true)) {
                continue;
            }
            File::ensureDirectoryExists(dirname($this->scratchPublicPath.$image));
            File::put($this->scratchPublicPath.$image, 'x');
        }

        File::ensureDirectoryExists($this->scratchPublicPath);
        $this->app->usePublicPath($this->scratchPublicPath);
    }

    // ── S7: the load on production's starting state ───────────────────────────

    public function test_production_starting_state_is_what_the_load_assumes(): void
    {
        $counts = $this->counts();

        $this->assertSame(2, $counts['fo_maintenance_types']);
        $this->assertEqualsCanonicalizing(['replacement', 'removal'], array_keys($this->maintenanceRows()));
        $this->assertSame(0, array_sum($counts) - $counts['fo_maintenance_types']);
    }

    public function test_it_loads_the_exact_counts_on_an_empty_catalog(): void
    {
        $this->load();

        $this->assertSame(self::EXPECTED_COUNTS, $this->counts());
        $this->assertEqualsCanonicalizing(
            ['conical', 'lattice', 'hinged', 'roof', null],
            DB::table('fo_structure_types')->pluck('code')->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['preventive', 'corrective', 'emergency', 'replacement', 'removal'],
            DB::table('fo_maintenance_types')->pluck('code')->all(),
        );
    }

    public function test_it_queues_no_translation_job_and_marks_every_created_row_complete(): void
    {
        $this->load();

        Queue::assertNothingPushed();
        $this->assertSame(0, DB::table('jobs')->count());

        foreach (['fo_access_types', 'fo_electrical_board_types', 'fo_safety_types', 'fo_structure_types', 'fo_terrain_types'] as $table) {
            $this->assertSame(0, DB::table($table)->where('ai_translation_status', '!=', 'complete')->count(), $table);
        }

        $created = DB::table('fo_maintenance_types')->whereIn('code', ['preventive', 'corrective', 'emergency'])->pluck('ai_translation_status');
        $this->assertCount(3, $created);
        $this->assertSame(['complete'], $created->unique()->values()->all());
    }

    public function test_control_creating_a_row_with_model_events_does_queue_the_translation_job(): void
    {
        // Without this, "no job pushed" above could be true for the wrong reason.
        AccessType::create(['name' => ['en' => 'Probe']]);

        Queue::assertPushed(TranslateModelAttributesJob::class);
    }

    public function test_the_two_migration_maintenance_rows_are_left_exactly_as_they_were(): void
    {
        $before = $this->maintenanceRows();
        $this->assertSame('completed', $before['replacement']->ai_translation_status);

        $this->load();

        $after = $this->maintenanceRows();
        $this->assertEquals($before['replacement'], $after['replacement']);
        $this->assertEquals($before['removal'], $after['removal']);
        // assertEquals: MySQL reorders the keys of a JSON column.
        $this->assertEquals(
            ['nl' => 'Vervanging', 'en' => 'Replacement', 'fr' => 'Remplacement', 'de' => 'Austausch'],
            json_decode($after['replacement']->name, true),
        );
    }

    public function test_it_prints_the_created_ids_per_table_and_a_json_summary_matching_the_database(): void
    {
        $existingMaintenanceIds = $this->ids('fo_maintenance_types');

        $output = $this->load();

        $summary = $this->summary($output);
        $this->assertSame(self::TABLES, array_keys($summary));

        foreach (self::TABLES as $table) {
            $expected = array_values(array_diff($this->ids($table), $table === 'fo_maintenance_types' ? $existingMaintenanceIds : []));
            $this->assertSame($expected, $summary[$table], $table);
            $this->assertSame(self::EXPECTED_COUNTS[$table] - ($table === 'fo_maintenance_types' ? 2 : 0), count($expected), $table);

            $this->assertStringContainsString(
                sprintf('%s: created %d [ids %s]', $table, count($expected), implode(',', $expected)),
                $output,
            );
        }

        // Example from the brief: "fo_access_types: created 4 [ids 1,2,3,4]" on a fresh table.
        $this->assertMatchesRegularExpression('/^fo_access_types: created 4 \[ids \d+,\d+,\d+,\d+\]$/m', $output);
        $this->assertMatchesRegularExpression('/^fo_maintenance_types: left untouched replacement \(id \d+\), removal \(id \d+\)$/m', $output);
    }

    public function test_a_second_run_creates_nothing_and_reports_the_skips(): void
    {
        $this->load();
        $after = $this->counts();
        $firstIds = array_map(fn (string $t) => $this->ids($t), self::TABLES);

        $output = $this->load();

        $this->assertSame($after, $this->counts());
        $this->assertSame($firstIds, array_map(fn (string $t) => $this->ids($t), self::TABLES));
        Queue::assertNothingPushed();

        foreach (['fo_access_types' => 4, 'fo_electrical_board_types' => 3, 'fo_safety_types' => 4, 'fo_structure_types' => 5, 'fo_terrain_types' => 19, 'fo_luminaire_frame_types' => 6, 'fo_luminaire_subgroups' => 6, 'fo_luminaire_types' => 11] as $table => $rows) {
            $this->assertStringContainsString("{$table}: skipped ({$rows} existing rows)", $output);
        }
        $this->assertStringContainsString('fo_maintenance_types: created 0', $output);
        $this->assertSame(array_fill_keys(self::TABLES, []), $this->summary($output));
    }

    public function test_a_row_edited_in_the_panel_survives_a_second_run(): void
    {
        $this->load();

        $access = AccessType::query()->where('name->en', 'Steps')->firstOrFail();
        DB::table('fo_access_types')->where('id', $access->id)->update(['name' => json_encode(['nl' => 'Trap', 'en' => 'Stairs', 'fr' => 'Escalier', 'de' => 'Treppe'])]);
        DB::table('fo_terrain_types')->where('code', 'soccer')->update(['pin_color' => '#123456']);
        DB::table('fo_maintenance_types')->where('code', 'preventive')->update(['name' => json_encode(['nl' => 'Onderhoud', 'en' => 'Servicing', 'fr' => 'Entretien', 'de' => 'Wartung'])]);
        $snapshot = array_map(fn (string $t) => DB::table($t)->orderBy('id')->get()->all(), self::TABLES);

        $this->load();

        $this->assertEquals($snapshot, array_map(fn (string $t) => DB::table($t)->orderBy('id')->get()->all(), self::TABLES));
        $this->assertSame('Stairs', AccessType::findOrFail($access->id)->getTranslation('name', 'en'));
    }

    public function test_a_table_holding_only_a_soft_deleted_row_is_skipped(): void
    {
        AccessType::withoutEvents(function (): void {
            $row = AccessType::create(['name' => ['nl' => 'Oud', 'en' => 'Old', 'fr' => 'Ancien', 'de' => 'Alt'], 'ai_translation_status' => 'complete']);
            $row->delete();
        });
        $this->assertSame(0, AccessType::query()->count());
        $this->assertSame(1, AccessType::withTrashed()->count());

        $output = $this->load();

        $this->assertSame(1, DB::table('fo_access_types')->count());
        $this->assertStringContainsString('fo_access_types: skipped (1 existing rows)', $output);
        $this->assertSame([], $this->summary($output)['fo_access_types']);
        $this->assertSame(3, DB::table('fo_electrical_board_types')->count());
    }

    public function test_a_soft_deleted_maintenance_code_is_not_recreated(): void
    {
        $id = DB::table('fo_maintenance_types')->insertGetId([
            'code' => 'preventive',
            'name' => json_encode(['nl' => 'Preventief', 'en' => 'Preventive', 'fr' => 'Préventif', 'de' => 'Präventiv']),
            'ai_translation_status' => 'complete',
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => now(),
        ]);
        $before = DB::table('fo_maintenance_types')->where('id', $id)->first();

        $output = $this->load();

        $this->assertSame(1, FoMaintenanceType::withTrashed()->where('code', 'preventive')->count());
        $this->assertEquals($before, DB::table('fo_maintenance_types')->where('id', $id)->first());
        $this->assertSame(0, FoMaintenanceType::query()->where('code', 'preventive')->count());
        $this->assertSame(5, FoMaintenanceType::withTrashed()->count());
        $this->assertStringContainsString("preventive (id {$id}, trashed)", $output);
        $this->assertNotContains($id, $this->summary($output)['fo_maintenance_types']);
    }

    // ── S7: a missing image stops the whole load ──────────────────────────────

    public function test_a_missing_image_throws_listing_it_and_writes_nothing_in_any_table(): void
    {
        $missingFrame = '/assets/frame-types/lowering-headframe.png';
        $missingLuminaire = '/assets/luminaire-types/omnistar-led.png';
        $this->usePublicPathWithoutImages([$missingFrame, $missingLuminaire]);
        $before = $this->counts();

        try {
            Artisan::call('db:seed', ['--class' => FieldOpsInitialCatalogSeeder::class, '--no-interaction' => true]);
            $this->fail('the seeder must throw when an image is missing');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($missingFrame, $e->getMessage());
            $this->assertStringContainsString($missingLuminaire, $e->getMessage());
            $this->assertStringNotContainsString('/assets/frame-types/curved-stadium-headframe.png', $e->getMessage());
        }

        $this->assertSame($before, $this->counts());
        $this->assertSame(0, $before['fo_access_types']);
        Queue::assertNothingPushed();
    }

    public function test_the_image_check_applies_even_when_the_image_tables_would_be_skipped(): void
    {
        $this->usePublicPathWithoutImages(['/assets/luminaire-types/tlc-for-led.jpg']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('/assets/luminaire-types/tlc-for-led.jpg');

        $this->app->make(FieldOpsInitialCatalogSeeder::class)->run();
    }

    public function test_every_catalog_image_exists_in_the_repository_public_folder(): void
    {
        $images = array_merge(
            array_column(FieldOpsCatalogValues::luminaireFrameTypes(), 'image'),
            array_column(FieldOpsCatalogValues::luminaireTypes(), 'image'),
        );

        $this->assertCount(16, $images);
        foreach ($images as $image) {
            $this->assertFileExists(public_path(ltrim($image, '/')));
        }
    }

    public function test_the_load_is_one_transaction_a_failure_in_the_last_group_rolls_everything_back(): void
    {
        $before = $this->counts();

        DB::listen(function ($query): void {
            if (str_starts_with($query->sql, 'insert into `fo_maintenance_types`')) {
                throw new RuntimeException('simulated failure after the first maintenance insert');
            }
        });

        try {
            $this->app->make(FieldOpsInitialCatalogSeeder::class)->run();
            $this->fail('the simulated failure must propagate');
        } catch (RuntimeException $e) {
            $this->assertSame('simulated failure after the first maintenance insert', $e->getMessage());
        }

        $this->assertSame($before, $this->counts());
    }

    // ── S7: the groups ────────────────────────────────────────────────────────

    public function test_the_luminaire_block_is_loaded_only_when_subgroups_and_types_are_both_empty(): void
    {
        DB::table('fo_luminaire_subgroups')->insert(['group_name' => 'LED', 'brand' => 'Panel brand', 'created_at' => now(), 'updated_at' => now()]);

        $output = $this->load();

        $this->assertSame(1, DB::table('fo_luminaire_subgroups')->count());
        $this->assertSame(0, DB::table('fo_luminaire_types')->count());
        $this->assertStringContainsString('fo_luminaire_subgroups: skipped (1 existing rows)', $output);
        $this->assertStringContainsString('fo_luminaire_types: skipped (0 existing rows)', $output);
        $this->assertStringContainsString('luminaire block not loaded', $output);
        $this->assertSame([], $this->summary($output)['fo_luminaire_types']);
        $this->assertNull(PlaceholderLuminaireTypeSeeder::resolveIds());
        // The frame types are their own group and still load.
        $this->assertSame(6, DB::table('fo_luminaire_frame_types')->count());
    }

    public function test_luminaire_types_hang_from_their_subgroup_and_the_placeholder_resolves(): void
    {
        $this->load();

        $ids = PlaceholderLuminaireTypeSeeder::resolveIds();
        $this->assertNotNull($ids);

        $bvp518 = DB::table('fo_luminaire_types')->where('model_reference', 'BVP518')->first();
        $subgroup = DB::table('fo_luminaire_subgroups')->where('id', $bvp518->luminaire_subgroup_id)->first();
        $this->assertSame(['LED', 'Philips / Signify'], [$subgroup->group_name, $subgroup->brand]);
        $this->assertSame('BVP518', $bvp518->name);
        $this->assertSame('/assets/luminaire-types/bvp518-optivision-led-gen3-5.png', $bvp518->image);

        $this->assertSame(0, DB::table('fo_luminaire_types')->whereNull('luminaire_subgroup_id')->count());
    }

    public function test_terrain_types_carry_their_default_dimensions(): void
    {
        $this->load();

        $soccer = DB::table('fo_terrain_types')->where('code', 'soccer')->first();
        $this->assertEqualsWithDelta(105.0, (float) $soccer->default_length_m, 0.001);
        $this->assertEqualsWithDelta(68.0, (float) $soccer->default_width_m, 0.001);
        $baseball = DB::table('fo_terrain_types')->where('code', 'baseball')->first();
        $this->assertNull($baseball->default_length_m);
        $this->assertSame('#4c8c4a', $soccer->pin_color);
    }

    // ── S7 / L5: the confirmed names, single source ───────────────────────────

    public function test_the_electrical_board_cabinet_row_is_kast_in_dutch_and_armoire_in_french(): void
    {
        $this->load();

        $cabinet = ElectricalBoardType::query()->where('name->en', 'Cabinet')->firstOrFail();
        $this->assertSame('Kast', $cabinet->getTranslation('name', 'nl'));
        $this->assertSame('Armoire', $cabinet->getTranslation('name', 'fr'));
        $this->assertSame('Cabinet', $cabinet->getTranslation('name', 'en'));
        $this->assertSame('Schrank', $cabinet->getTranslation('name', 'de'));
    }

    public function test_the_regular_electrical_board_seeder_also_writes_kast_and_armoire(): void
    {
        $this->seed(ElectricalBoardTypeSeeder::class);

        $cabinet = ElectricalBoardType::query()->where('name->en', 'Cabinet')->firstOrFail();
        $this->assertSame('Kast', $cabinet->getTranslation('name', 'nl'));
        $this->assertSame('Armoire', $cabinet->getTranslation('name', 'fr'));
        $this->assertSame(3, ElectricalBoardType::query()->count());
    }

    public function test_the_regular_catalog_seeders_find_every_row_the_initial_load_created(): void
    {
        $this->load();
        $before = $this->counts();
        $snapshot = array_map(fn (string $t) => DB::table($t)->orderBy('id')->get()->all(), self::TABLES);

        $this->seed(FieldOpsCatalogSeeder::class);
        $this->seed(FoMaintenanceTypeSeeder::class);

        // Same match keys and same values: nothing duplicated and nothing rewritten.
        $this->assertSame($before, $this->counts());
        $this->assertEquals($snapshot, array_map(fn (string $t) => DB::table($t)->orderBy('id')->get()->all(), self::TABLES));
        Queue::assertNothingPushed();
    }

    public function test_terrain_default_dimensions_constant_is_an_alias_of_the_shared_source(): void
    {
        $this->assertSame(FieldOpsCatalogValues::terrainDefaultDimensions(), TerrainTypeSeeder::DEFAULT_DIMENSIONS);
    }

    public function test_the_legacy_access_seeder_still_uses_first_or_create_on_the_english_name(): void
    {
        DB::table('fo_access_types')->insert([
            'name' => json_encode(['nl' => 'Aangepast', 'en' => 'Steps', 'fr' => 'Marches', 'de' => 'Stufen']),
            'ai_translation_status' => 'complete',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(AccessTypeSeeder::class);

        $this->assertSame(4, AccessType::query()->count());
        $this->assertSame('Aangepast', AccessType::query()->where('name->en', 'Steps')->firstOrFail()->getTranslation('name', 'nl'));
    }

    public function test_the_frame_type_seeder_still_soft_deletes_superseded_traverse_types(): void
    {
        DB::table('fo_luminaire_frame_types')->insert(['name' => 'Traverse 1', 'created_at' => now(), 'updated_at' => now()]);

        $this->seed(LuminaireFrameTypeSeeder::class);

        $this->assertSame(1, DB::table('fo_luminaire_frame_types')->where('name', 'Traverse 1')->whereNotNull('deleted_at')->count());
        $this->assertSame(6, DB::table('fo_luminaire_frame_types')->whereNull('deleted_at')->count());
    }
}

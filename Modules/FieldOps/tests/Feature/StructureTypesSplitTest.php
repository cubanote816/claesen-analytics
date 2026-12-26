<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Database\Seeders\StructureTypeSeeder;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\StructureType;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-878: `code` + `pin_color` in GET /structure-types, the split of the old
 * `hinged` row into `lattice` (same row, same id) + a new `hinged` row, and the
 * StructureTypeSeeder that creates the split catalog.
 *
 * Production has 0 structure types, so the migration must be a no-op on an empty table;
 * environments that already hold the old rows must keep every structure on its type.
 * Fixtures go through DB::table so no model event (translation job) can hide a defect.
 */
class StructureTypesSplitTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'Modules/FieldOps/database/migrations/2026_12_30_043_split_lattice_and_hinged_structure_types.php';

    private const OLD_HINGED_NAME = ['nl' => 'Vakwerk mast', 'en' => 'Hinged', 'fr' => 'À charnière', 'de' => 'Gittermast'];

    private const LATTICE_NAME = ['nl' => 'Vakwerkmast', 'en' => 'Lattice', 'fr' => 'Treillis', 'de' => 'Gittermast'];

    private const NEW_HINGED_NAME = ['nl' => 'Kantelmast', 'en' => 'Hinged', 'fr' => 'À charnière', 'de' => 'Klappmast'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    private function migration(): object
    {
        return require base_path(self::MIGRATION);
    }

    private function token(): string
    {
        return UserFactory::new()->create()->createToken('test')->plainTextToken;
    }

    /** @param array<string, string> $name */
    private function insertType(array $name, ?string $code, ?string $color = '#f5a524', bool $deleted = false): int
    {
        return DB::table('fo_structure_types')->insertGetId([
            'name' => json_encode($name, JSON_UNESCAPED_UNICODE),
            'code' => $code,
            'pin_color' => $color,
            'ai_translation_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => $deleted ? now() : null,
        ]);
    }

    /**
     * The rows the pre-CLA-878 StructureTypeSeeder created (hinged row = the mixed one).
     *
     * @return array{conical: int, hinged: int, roof: int, other: int}
     */
    private function oldState(): array
    {
        return [
            'conical' => $this->insertType(['nl' => 'Conische mast', 'en' => 'Conical', 'fr' => 'Conique', 'de' => 'Konischer Mast'], 'conical'),
            'hinged' => $this->insertType(self::OLD_HINGED_NAME, 'hinged'),
            'roof' => $this->insertType(['nl' => 'Dakconstructie', 'en' => 'Roof', 'fr' => 'Toit', 'de' => 'Dachkonstruktion'], 'roof'),
            'other' => $this->insertType(['nl' => 'Andere', 'en' => 'Other', 'fr' => 'Autre', 'de' => 'Andere'], null, null),
        ];
    }

    private function insertStructure(int $typeId, bool $deleted = false): int
    {
        return DB::table('fo_structures')->insertGetId([
            'structure_type_id' => $typeId,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => $deleted ? now() : null,
        ]);
    }

    private function row(int|string $idOrCode): ?object
    {
        $query = DB::table('fo_structure_types');

        return is_int($idOrCode) ? $query->where('id', $idOrCode)->first() : $query->where('code', $idOrCode)->first();
    }

    /** @param array<string, string> $expected */
    private function assertNames(array $expected, object $row): void
    {
        // MySQL JSON columns do not keep key order, so compare as maps.
        $this->assertEquals($expected, json_decode($row->name, true));
    }

    private function totalRows(): int
    {
        return DB::table('fo_structure_types')->count();
    }

    // ── S1: GET /structure-types ──────────────────────────────────────────────

    public function test_structure_types_returns_code_and_pin_color_for_the_known_types_and_null_for_other(): void
    {
        foreach (['conical', 'lattice', 'hinged', 'roof'] as $code) {
            StructureType::factory()->create(['code' => $code, 'pin_color' => '#f5a524']);
        }
        StructureType::factory()->create(['code' => null, 'pin_color' => null]);

        $response = $this->withToken($this->token())->getJson('/api/v1/fieldops/structure-types');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(5, 'data');

        $data = $response->json('data');
        $this->assertSame(['conical', 'lattice', 'hinged', 'roof', null], array_column($data, 'code'));
        $this->assertSame(['#f5a524', '#f5a524', '#f5a524', '#f5a524', null], array_column($data, 'pin_color'));

        foreach ($data as $item) {
            $this->assertSame(['id', 'name', 'code', 'pin_color'], array_keys($item));
        }
    }

    public function test_structure_types_requires_authentication(): void
    {
        StructureType::factory()->create(['code' => 'conical']);

        $this->getJson('/api/v1/fieldops/structure-types')->assertUnauthorized();
    }

    public function test_client_users_still_read_the_structure_types_catalog(): void
    {
        Role::firstOrCreate(['name' => 'client', 'guard_name' => 'web']);
        $type = StructureType::factory()->create(['code' => 'roof', 'pin_color' => '#f5a524']);
        $user = UserFactory::new()->create();
        $user->assignRole('client');
        $user->fieldOpsClients()->attach(FoClient::factory()->create()->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);
        $token = $user->createToken('client-portal')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/fieldops/structure-types')
            ->assertOk()
            ->assertJsonPath('data.0.id', $type->id)
            ->assertJsonPath('data.0.code', 'roof')
            ->assertJsonPath('data.0.pin_color', '#f5a524');
    }

    // ── S3/S4: split migration ────────────────────────────────────────────────

    public function test_migration_on_an_empty_table_inserts_nothing(): void
    {
        $this->assertSame(0, $this->totalRows());

        $this->migration()->up();

        $this->assertSame(0, $this->totalRows());
    }

    public function test_migration_turns_the_hinged_row_into_lattice_and_adds_the_new_hinged_row(): void
    {
        $ids = $this->oldState();
        DB::table('fo_structure_types')->where('id', $ids['hinged'])->update(['pin_color' => '#123456']);
        $live = $this->insertStructure($ids['hinged']);
        $deleted = $this->insertStructure($ids['hinged'], deleted: true);

        $this->migration()->up();

        $this->assertSame(5, $this->totalRows());

        $lattice = $this->row('lattice');
        $this->assertSame($ids['hinged'], $lattice->id);
        $this->assertNames(self::LATTICE_NAME, $lattice);
        $this->assertSame('#123456', $lattice->pin_color);
        $this->assertSame(
            [$ids['hinged'], $ids['hinged']],
            DB::table('fo_structures')->whereIn('id', [$live, $deleted])->orderBy('id')->pluck('structure_type_id')->map(fn ($id) => (int) $id)->all(),
        );

        $hinged = $this->row('hinged');
        $this->assertNotSame($ids['hinged'], $hinged->id);
        $this->assertNames(self::NEW_HINGED_NAME, $hinged);
        $this->assertSame('#f5a524', $hinged->pin_color);
        $this->assertSame('complete', $hinged->ai_translation_status);
        $this->assertNotNull($hinged->created_at);
        $this->assertNotNull($hinged->updated_at);
        $this->assertNull($hinged->deleted_at);
        $this->assertSame(0, DB::table('fo_structures')->where('structure_type_id', $hinged->id)->count());

        // The three untouched rows keep their data.
        $this->assertSame('conical', $this->row($ids['conical'])->code);
        $this->assertSame('roof', $this->row($ids['roof'])->code);
        $this->assertNull($this->row($ids['other'])->code);
    }

    public function test_running_the_migration_twice_changes_nothing_the_second_time(): void
    {
        $this->oldState();

        $this->migration()->up();
        $after = DB::table('fo_structure_types')->orderBy('id')->get()->all();

        $this->migration()->up();

        $this->assertEquals($after, DB::table('fo_structure_types')->orderBy('id')->get()->all());
    }

    public function test_a_soft_deleted_lattice_row_blocks_the_split(): void
    {
        $ids = $this->oldState();
        $this->insertType(self::LATTICE_NAME, 'lattice', deleted: true);
        $before = DB::table('fo_structure_types')->orderBy('id')->get()->all();

        $this->migration()->up();

        $this->assertEquals($before, DB::table('fo_structure_types')->orderBy('id')->get()->all());
        $this->assertNames(self::OLD_HINGED_NAME, $this->row($ids['hinged']));
    }

    public function test_a_soft_deleted_hinged_row_is_converted_like_a_live_one(): void
    {
        $id = $this->insertType(self::OLD_HINGED_NAME, 'hinged', deleted: true);

        $this->migration()->up();

        $this->assertSame(2, $this->totalRows());
        $this->assertSame($id, $this->row('lattice')->id);
        $this->assertNotNull($this->row('lattice')->deleted_at);
        $this->assertNull($this->row('hinged')->deleted_at);
    }

    public function test_migration_changes_nothing_when_live_hinged_and_lattice_rows_both_exist(): void
    {
        $ids = $this->oldState();
        $latticeId = $this->insertType(self::LATTICE_NAME, 'lattice');
        $this->insertStructure($ids['hinged']);
        $this->insertStructure($latticeId);
        $types = DB::table('fo_structure_types')->orderBy('id')->get()->all();
        $structures = DB::table('fo_structures')->orderBy('id')->get()->all();

        $this->migration()->up();

        $this->assertEquals($types, DB::table('fo_structure_types')->orderBy('id')->get()->all());
        $this->assertEquals($structures, DB::table('fo_structures')->orderBy('id')->get()->all());
    }

    public function test_down_restores_the_old_state_and_moves_the_structures_back(): void
    {
        $ids = $this->oldState();
        $this->insertStructure($ids['hinged']);
        $this->migration()->up();
        $newHinged = $this->row('hinged');
        $onNew = $this->insertStructure($newHinged->id);
        $onNewDeleted = $this->insertStructure($newHinged->id, deleted: true);

        $this->migration()->down();

        $this->assertSame(4, $this->totalRows());
        $this->assertNull($this->row('lattice'));
        $restored = $this->row('hinged');
        $this->assertSame($ids['hinged'], $restored->id);
        $this->assertNames(self::OLD_HINGED_NAME, $restored);
        $this->assertNull($this->row($newHinged->id));
        $this->assertSame(3, DB::table('fo_structures')->where('structure_type_id', $ids['hinged'])->count());
        $this->assertSame($ids['hinged'], (int) DB::table('fo_structures')->where('id', $onNew)->value('structure_type_id'));
        $this->assertSame($ids['hinged'], (int) DB::table('fo_structures')->where('id', $onNewDeleted)->value('structure_type_id'));
    }

    public function test_down_does_nothing_unless_both_rows_exist(): void
    {
        $this->migration()->down();
        $this->assertSame(0, $this->totalRows());

        $ids = $this->oldState();
        $before = DB::table('fo_structure_types')->orderBy('id')->get()->all();

        $this->migration()->down();

        $this->assertEquals($before, DB::table('fo_structure_types')->orderBy('id')->get()->all());
        $this->assertSame($ids['hinged'], $this->row('hinged')->id);
    }

    // ── S4/S5: StructureTypeSeeder ────────────────────────────────────────────

    public function test_seeder_creates_the_five_split_types_and_is_idempotent(): void
    {
        $this->seed(StructureTypeSeeder::class);
        $this->seed(StructureTypeSeeder::class);

        $this->assertSame(5, $this->totalRows());

        foreach (['conical', 'lattice', 'hinged', 'roof'] as $code) {
            $this->assertSame('#f5a524', $this->row($code)->pin_color, $code);
        }
        $this->assertNames(self::LATTICE_NAME, $this->row('lattice'));
        $this->assertNames(self::NEW_HINGED_NAME, $this->row('hinged'));
        $this->assertNames(['nl' => 'Conische mast', 'en' => 'Conical', 'fr' => 'Conique', 'de' => 'Konischer Mast'], $this->row('conical'));
        $this->assertNames(['nl' => 'Dakconstructie', 'en' => 'Roof', 'fr' => 'Toit', 'de' => 'Dachkonstruktion'], $this->row('roof'));

        $other = DB::table('fo_structure_types')->whereNull('code')->get();
        $this->assertCount(1, $other);
        $this->assertNames(['nl' => 'Andere', 'en' => 'Other', 'fr' => 'Autre', 'de' => 'Andere'], $other->first());
        $this->assertNull($other->first()->pin_color);

        $this->assertSame(0, DB::table('fo_structure_types')->where('ai_translation_status', '!=', 'complete')->count());
    }

    public function test_seeder_reuses_an_old_row_without_a_code_instead_of_duplicating_it(): void
    {
        $conical = $this->insertType(['nl' => 'Conische mast', 'en' => 'Conical', 'fr' => 'Conique', 'de' => 'Konischer Mast'], null, null);
        $other = $this->insertType(['nl' => 'Andere', 'en' => 'Other', 'fr' => 'Autre', 'de' => 'Andere'], null, null);

        $this->seed(StructureTypeSeeder::class);

        $this->assertSame(5, $this->totalRows());
        $this->assertSame($conical, $this->row('conical')->id);
        $this->assertSame('#f5a524', $this->row('conical')->pin_color);
        $this->assertSame(1, DB::table('fo_structure_types')->where('name->en', 'Conical')->count());
        $this->assertSame(1, DB::table('fo_structure_types')->where('name->en', 'Other')->count());
        $this->assertNull($this->row($other)->code);
    }

    public function test_seeder_keeps_the_colour_of_an_old_row_without_a_code(): void
    {
        $conical = $this->insertType(['nl' => 'Conische mast', 'en' => 'Conical', 'fr' => 'Conique', 'de' => 'Konischer Mast'], null, '#abcdef');

        $this->seed(StructureTypeSeeder::class);

        $this->assertSame(5, $this->totalRows());
        $this->assertSame($conical, $this->row('conical')->id);
        $this->assertSame('#abcdef', $this->row('conical')->pin_color);
    }

    public function test_seeder_leaves_a_soft_deleted_old_row_without_a_code_alone_and_creates_no_duplicate(): void
    {
        $conical = $this->insertType(['nl' => 'Conische mast', 'en' => 'Conical', 'fr' => 'Conique', 'de' => 'Konischer Mast'], null, null, deleted: true);

        $this->seed(StructureTypeSeeder::class);

        // The trashed row stays as it was; the other four types are created, none for «Conical».
        $this->assertSame(5, $this->totalRows());
        $this->assertNull($this->row('conical'));
        $this->assertSame([$conical], DB::table('fo_structure_types')->where('name->en', 'Conical')->pluck('id')->all());
        $trashed = $this->row($conical);
        $this->assertNull($trashed->code);
        $this->assertNull($trashed->pin_color);
        $this->assertNotNull($trashed->deleted_at);
    }

    public function test_seeder_does_not_overwrite_names_or_colour_edited_in_the_panel(): void
    {
        $this->seed(StructureTypeSeeder::class);
        $roofId = $this->row('roof')->id;
        DB::table('fo_structure_types')->where('id', $roofId)->update([
            'name' => json_encode(['nl' => 'Dak', 'en' => 'Rooftop', 'fr' => 'Toiture', 'de' => 'Dach']),
            'pin_color' => '#abcdef',
        ]);
        $edited = $this->row($roofId);

        $this->seed(StructureTypeSeeder::class);

        $this->assertSame(5, $this->totalRows());
        $this->assertEquals($edited, $this->row($roofId));
    }

    public function test_seeder_leaves_a_soft_deleted_row_alone_and_does_not_duplicate_its_code(): void
    {
        $id = $this->insertType(self::NEW_HINGED_NAME, 'hinged', deleted: true);

        $this->seed(StructureTypeSeeder::class);

        $this->assertSame(5, $this->totalRows());
        $this->assertSame(1, DB::table('fo_structure_types')->where('code', 'hinged')->count());
        $this->assertNotNull($this->row($id)->deleted_at);
        $this->assertSame(1, DB::table('fo_structure_types')->whereNull('deleted_at')->where('code', 'lattice')->count());
    }

    public function test_old_state_then_migration_then_seeder_keeps_five_rows_and_the_structures_on_lattice(): void
    {
        $ids = $this->oldState();
        $this->insertStructure($ids['hinged']);
        $this->insertStructure($ids['hinged'], deleted: true);

        $this->migration()->up();
        $this->seed(StructureTypeSeeder::class);
        $this->seed(StructureTypeSeeder::class);

        $this->assertSame(5, $this->totalRows());
        $this->assertSame($ids['hinged'], $this->row('lattice')->id);
        $this->assertSame(2, DB::table('fo_structures')->where('structure_type_id', $ids['hinged'])->count());
        $this->assertNames(self::NEW_HINGED_NAME, $this->row('hinged'));
    }
}

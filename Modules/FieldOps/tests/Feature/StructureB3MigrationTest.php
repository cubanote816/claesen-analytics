<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\StructureType;
use Modules\FieldOps\Models\Terrain;
use Tests\TestCase;

/**
 * CLA-836 (LightAtlas B3, S27/S31): fo_structures.complex_id / code / height_cm.
 *
 * Production has 0 structures (L32), but the backfill must still be correct. The schema
 * change already ran once as part of RefreshDatabase's normal migration stack, with no rows;
 * re-invoking up() over fixtures exercises the backfill (same pattern as
 * FieldOpsInfrastructurePermissionsMigrationTest). Fixtures bypass the model so the
 * saving/creating hooks cannot do the migration's job.
 */
class StructureB3MigrationTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = 'Modules/FieldOps/database/migrations/2026_12_16_038_add_complex_code_height_cm_to_fo_structures.php';

    private ?int $typeId = null;

    private function migration(): object
    {
        return require base_path(self::FILE);
    }

    private function structure(?int $height, bool $deleted = false, array $terrainIds = []): int
    {
        $this->typeId ??= StructureType::factory()->create()->id;

        $id = DB::table('fo_structures')->insertGetId([
            'structure_type_id' => $this->typeId,
            'height' => $height,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => $deleted ? now() : null,
        ]);

        foreach ($terrainIds as $terrainId) {
            DB::table('fo_structure_terrain')->insert([
                'structure_id' => $id, 'terrain_id' => $terrainId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    private function row(int $id): object
    {
        return DB::table('fo_structures')->where('id', $id)->first(['complex_id', 'code', 'height', 'height_cm']);
    }

    public function test_schema_has_the_new_columns_and_the_composite_unique_index(): void
    {
        $this->assertTrue(Schema::hasColumns('fo_structures', ['complex_id', 'code', 'height_cm']));

        $unique = collect(Schema::getIndexes('fo_structures'))->firstWhere('name', 'fo_structures_complex_code_unique');
        $this->assertNotNull($unique);
        $this->assertTrue($unique['unique']);
        $this->assertSame(['complex_id', 'code'], $unique['columns']);
    }

    public function test_the_unique_index_is_per_complex_and_ignores_nulls(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();
        $type = StructureType::factory()->create();
        $insert = fn (?int $complexId, ?string $code) => DB::table('fo_structures')->insert([
            'structure_type_id' => $type->id, 'complex_id' => $complexId, 'code' => $code,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $insert($a->id, 'P1');
        $insert($b->id, 'P1');
        $insert(null, null);
        $insert(null, null);
        $this->assertSame(4, DB::table('fo_structures')->count());

        $this->expectException(QueryException::class);
        $insert($a->id, 'P1');
    }

    public function test_hard_deleting_a_complex_nulls_the_pole_complex_instead_of_failing(): void
    {
        $complex = Complex::factory()->create();
        $type = StructureType::factory()->create();
        $id = DB::table('fo_structures')->insertGetId([
            'structure_type_id' => $type->id, 'complex_id' => $complex->id, 'code' => 'P1',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $complex->forceDelete();

        $this->assertNull($this->row($id)->complex_id);
    }

    public function test_backfill_assigns_complex_and_sequential_codes_including_soft_deleted_rows(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();
        $ta = Terrain::factory()->create(['complex_id' => $a->id]);
        $ta2 = Terrain::factory()->create(['complex_id' => $a->id]);
        $tb = Terrain::factory()->create(['complex_id' => $b->id]);

        $s1 = $this->structure(8, false, [$ta->id]);
        $s2 = $this->structure(8, true, [$ta->id]);              // soft-deleted still takes P2
        $s3 = $this->structure(8, false, [$ta->id, $ta2->id]);   // two terrains, one complex
        $s4 = $this->structure(8, false, [$tb->id]);

        $this->migration()->up();

        $this->assertSame([$a->id, 'P1'], [$this->row($s1)->complex_id, $this->row($s1)->code]);
        $this->assertSame([$a->id, 'P2'], [$this->row($s2)->complex_id, $this->row($s2)->code]);
        $this->assertSame([$a->id, 'P3'], [$this->row($s3)->complex_id, $this->row($s3)->code]);
        $this->assertSame([$b->id, 'P1'], [$this->row($s4)->complex_id, $this->row($s4)->code]);
    }

    public function test_backfill_leaves_unresolvable_poles_null_and_lists_them(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();
        $dead = Complex::factory()->create();
        $ta = Terrain::factory()->create(['complex_id' => $a->id]);
        $tb = Terrain::factory()->create(['complex_id' => $b->id]);
        $deadTerrain = Terrain::factory()->create(['complex_id' => $a->id]);
        $inDeadComplex = Terrain::factory()->create(['complex_id' => $dead->id]);
        $deadTerrain->delete();
        $dead->delete();

        $ambiguous = $this->structure(8, false, [$ta->id, $tb->id]);
        $noTerrain = $this->structure(8);
        $onlyDeletedTerrain = $this->structure(8, false, [$deadTerrain->id]);
        $onlyDeletedComplex = $this->structure(8, false, [$inDeadComplex->id]);
        $resolved = $this->structure(8, false, [$ta->id, $deadTerrain->id]); // the deleted terrain does not count

        Log::spy();
        $this->migration()->up();

        foreach ([$ambiguous, $noTerrain, $onlyDeletedTerrain, $onlyDeletedComplex] as $id) {
            $this->assertNull($this->row($id)->complex_id, "structure {$id}");
            $this->assertNull($this->row($id)->code, "structure {$id}");
        }
        $this->assertSame([$a->id, 'P1'], [$this->row($resolved)->complex_id, $this->row($resolved)->code]);

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context = []) use ($ambiguous, $noTerrain, $onlyDeletedTerrain, $onlyDeletedComplex, $resolved): bool {
            $ids = $context['structure_ids'] ?? [];

            return str_contains($message, 'complex')
                && array_diff([$ambiguous, $noTerrain, $onlyDeletedTerrain, $onlyDeletedComplex], $ids) === []
                && ! in_array($resolved, $ids, true);
        })->once();
    }

    public function test_backfill_converts_height_by_range_and_lists_out_of_range_values(): void
    {
        $a = Complex::factory()->create();
        $t = Terrain::factory()->create(['complex_id' => $a->id]);

        $metres = $this->structure(8, false, [$t->id]);
        $lowEdge = $this->structure(1, false, [$t->id]);
        $highEdge = $this->structure(60, false, [$t->id]);
        $cm = $this->structure(850, false, [$t->id]);
        $cmLow = $this->structure(300, false, [$t->id]);
        $cmHigh = $this->structure(8000, false, [$t->id]);
        $cmOdd = $this->structure(1050, false, [$t->id]);
        $zero = $this->structure(0, false, [$t->id]);
        $gap = $this->structure(150, false, [$t->id]);
        $tooHigh = $this->structure(8001, false, [$t->id]);
        $none = $this->structure(null, false, [$t->id]);

        Log::spy();
        $this->migration()->up();

        $expected = [
            [$metres, 8, 800], [$lowEdge, 1, 100], [$highEdge, 60, 6000],
            [$cm, 9, 850], [$cmLow, 3, 300], [$cmHigh, 80, 8000], [$cmOdd, 11, 1050],
            [$zero, 0, null], [$gap, 150, null], [$tooHigh, 8001, null], [$none, null, null],
        ];
        foreach ($expected as [$id, $height, $heightCm]) {
            $row = $this->row($id);
            $this->assertSame($height, $row->height === null ? null : (int) $row->height, "height of {$id}");
            $this->assertSame($heightCm, $row->height_cm === null ? null : (int) $row->height_cm, "height_cm of {$id}");
        }

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context = []) use ($zero, $gap, $tooHigh, $none, $metres): bool {
            $ids = $context['structure_ids'] ?? [];

            return str_contains($message, 'height')
                && array_diff([$zero, $gap, $tooHigh], $ids) === []
                && ! in_array($none, $ids, true)
                && ! in_array($metres, $ids, true);
        })->once();
    }

    public function test_backfill_is_idempotent_and_never_renumbers_existing_codes(): void
    {
        $a = Complex::factory()->create();
        $t = Terrain::factory()->create(['complex_id' => $a->id]);
        $first = $this->structure(8, false, [$t->id]);

        $this->migration()->up();
        $second = $this->structure(450, false, [$t->id]);
        $this->migration()->up();

        $this->assertSame('P1', $this->row($first)->code);
        $this->assertSame(800, (int) $this->row($first)->height_cm);
        $this->assertSame('P2', $this->row($second)->code);
        $this->assertSame(450, (int) $this->row($second)->height_cm);
        $this->assertSame(5, (int) $this->row($second)->height);
    }

    public function test_it_runs_cleanly_on_an_empty_table(): void
    {
        $this->assertSame(0, DB::table('fo_structures')->count());

        $this->migration()->up();

        $this->assertSame(0, DB::table('fo_structures')->count());
    }
}

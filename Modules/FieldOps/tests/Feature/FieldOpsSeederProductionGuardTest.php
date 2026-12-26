<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Core\Models\User;
use Modules\FieldOps\Database\Seeders\FieldOpsDemoDataSeeder;
use Modules\FieldOps\Database\Seeders\RebuildLuminaireCatalogSeeder;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Models\Terrain;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-878 / S8: seeders that delete data, create demo data on a real complex, or create demo
 * users must never run in production. They refuse before any write; in every other
 * environment they behave as before.
 *
 * `db:seed --force` is used because it is the real entry point: without --force the command
 * itself refuses in production, which would hide whether the seeder's own guard works.
 */
class FieldOpsSeederProductionGuardTest extends TestCase
{
    use RefreshDatabase;

    /** Every table the guarded seeders could touch. */
    private const TABLES = [
        'users', 'fo_clients', 'fo_complexes', 'fo_terrains', 'fo_structures', 'fo_electrical_boards',
        'fo_luminaire_frames', 'fo_luminaire_frame_types', 'fo_luminaire_subgroups', 'fo_luminaire_types',
        'fo_luminaire_positions', 'fo_luminaires', 'fo_maintenance_records',
    ];

    private function production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertTrue($this->app->environment('production'));
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn (string $t) => [$t => DB::table($t)->count()])->all();
    }

    private function seedDemoTarget(): void
    {
        $client = FoClient::factory()->create(['name' => 'Balen Verbroederingsclub']);
        Complex::factory()->create(['client_id' => $client->id, 'name' => 'Stadion Bleukens']);
    }

    // ── production: refuse, write nothing ─────────────────────────────────────

    public function test_rebuild_luminaire_catalog_seeder_refuses_in_production_and_deletes_nothing(): void
    {
        $luminaire = Luminaire::factory()->create();
        $typeId = LuminaireType::factory()->create()->id;
        $before = $this->counts();
        $this->production();

        try {
            Artisan::call('db:seed', ['--class' => RebuildLuminaireCatalogSeeder::class, '--force' => true]);
            $this->fail('RebuildLuminaireCatalogSeeder must refuse in production');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('production', $e->getMessage());
            $this->assertStringContainsString('RebuildLuminaireCatalogSeeder', $e->getMessage());
        }

        $this->assertSame($before, $this->counts());
        $this->assertDatabaseHas('fo_luminaires', ['id' => $luminaire->id]);
        $this->assertDatabaseHas('fo_luminaire_types', ['id' => $typeId]);
    }

    public function test_demo_data_seeder_refuses_in_production_even_with_the_real_complex_present(): void
    {
        $this->seedDemoTarget();
        $before = $this->counts();
        $this->production();

        try {
            Artisan::call('db:seed', ['--class' => FieldOpsDemoDataSeeder::class, '--force' => true]);
            $this->fail('FieldOpsDemoDataSeeder must refuse in production');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('production', $e->getMessage());
            $this->assertStringContainsString('FieldOpsDemoDataSeeder', $e->getMessage());
        }

        $this->assertSame($before, $this->counts());
        $this->assertSame(0, Terrain::query()->count());
    }

    public function test_database_seeder_refuses_in_production_and_creates_no_users_or_catalog_rows(): void
    {
        $before = $this->counts();
        $roles = DB::table('roles')->count();
        $this->production();

        try {
            Artisan::call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);
            $this->fail('DatabaseSeeder must refuse in production');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('production', $e->getMessage());
            $this->assertStringContainsString('DatabaseSeeder', $e->getMessage());
        }

        $this->assertSame($before, $this->counts());
        $this->assertSame($roles, DB::table('roles')->count());
        $this->assertSame(0, DB::table('fo_luminaire_subgroups')->count());
        $this->assertSame(0, User::query()->where('email', 'like', '%@claesen-verlichting.be')->count());
    }

    // ── other environments: unchanged behaviour ───────────────────────────────

    public function test_the_guarded_seeders_still_run_in_the_testing_environment(): void
    {
        $this->assertTrue($this->app->environment('testing'));

        // Rebuild: seeds the luminaire catalog (also covered in depth by LuminaireCatalogSeederTest).
        $this->seed(RebuildLuminaireCatalogSeeder::class);
        $this->assertSame(6, DB::table('fo_luminaire_subgroups')->count());
        $this->assertSame(11, DB::table('fo_luminaire_types')->count());

        // Demo data: not refused, it runs as before. Without the real complex it only logs and
        // returns; its full demo hierarchy needs hard-coded catalog ids (terrain_type_id 1, ...)
        // that a shared test database cannot guarantee.
        Log::spy();
        $this->seed(FieldOpsDemoDataSeeder::class);
        Log::shouldHaveReceived('info')->withArgs(fn (string $message) => str_contains($message, 'Stadion Bleukens" not found'))->once();
    }

    public function test_database_seeder_still_runs_in_the_testing_environment(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, User::query()->where('email', 'like', '%@claesen-verlichting.be')->count());
        $this->assertGreaterThan(0, DB::table('fo_luminaire_types')->count());
    }
}

<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\User;
use Modules\FieldOps\Database\Seeders\TerrainTypeSeeder;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainType;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TerrainB5Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));

        foreach ([
            'fieldops.view-all-clients',
            'fieldops.create',
            'fieldops.update',
            'fieldops.delete-infrastructure',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        Role::findOrCreate('admin', 'web')->syncPermissions([
            'fieldops.view-all-clients',
            'fieldops.create',
            'fieldops.update',
            'fieldops.delete-infrastructure',
        ]);
        Role::findOrCreate('project_manager', 'web')->syncPermissions([
            'fieldops.view-all-clients',
            'fieldops.create',
            'fieldops.update',
        ]);
        Role::findOrCreate('technician', 'web')->syncPermissions(['fieldops.create', 'fieldops.update']);
        Role::findOrCreate('viewer', 'web')->syncPermissions(['fieldops.view-all-clients']);
        Role::findOrCreate('client', 'web')->syncPermissions([]);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function asUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('b5-test')->plainTextToken);
    }

    private function asGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => '']);
    }

    /**
     * @return array{client: FoClient, complex: Complex, terrain: Terrain, structure: Structure, frame: LuminaireFrame, luminaire: Luminaire}
     */
    private function topology(string $label = 'B5'): array
    {
        $client = FoClient::factory()->create(['name' => $label]);
        $complex = Complex::factory()->create(['client_id' => $client->id, 'name' => "{$label} Complex"]);
        $terrain = Terrain::factory()->create([
            'complex_id' => $complex->id,
            'lat' => 50.8500000,
            'lng' => 4.7000000,
        ]);
        $structure = Structure::factory()->create([
            'complex_id' => $complex->id,
            'lat' => 50.8510000,
            'lng' => 4.7010000,
        ]);
        $structure->terrains()->attach($terrain->id);
        $frame = LuminaireFrame::factory()->create(['terrain_id' => $terrain->id]);
        $frame->structures()->attach($structure->id);
        $luminaire = Luminaire::factory()->create(['luminaire_frame_id' => $frame->id]);

        return compact('client', 'complex', 'terrain', 'structure', 'frame', 'luminaire');
    }

    private function outlinePayload(array $overrides = []): array
    {
        return array_merge([
            'lat' => 50.871883,
            'lng' => 4.721764,
            'length_m' => 105,
            'width_m' => 68,
            'rotation_deg' => 12.5,
            'visible_on_imagery' => true,
            'source' => 'imagery',
        ], $overrides);
    }

    public function test_b5_migration_schema_exists_and_is_reversible(): void
    {
        $this->assertTrue(Schema::hasTable('fo_terrain_outlines'));
        $this->assertTrue(Schema::hasColumns('fo_terrain_outlines', [
            'terrain_id', 'version', 'lat', 'lng', 'length_m', 'width_m',
            'rotation_deg', 'visible_on_imagery', 'source', 'geojson', 'created_by_user_id', 'created_at',
        ]));
        $this->assertTrue(Schema::hasColumn('fo_terrains', 'archived_at'));
        $this->assertTrue(Schema::hasColumns('fo_terrain_types', ['default_length_m', 'default_width_m']));

        $migration = require base_path('Modules/FieldOps/database/migrations/2026_12_17_040_add_outlines_archive_and_terrain_type_defaults.php');
        $migration->down();

        $this->assertFalse(Schema::hasTable('fo_terrain_outlines'));
        $this->assertFalse(Schema::hasColumn('fo_terrains', 'archived_at'));
        $this->assertFalse(Schema::hasColumn('fo_terrain_types', 'default_length_m'));
        $this->assertFalse(Schema::hasColumn('fo_terrain_types', 'default_width_m'));

        $migration->up();

        $this->assertTrue(Schema::hasTable('fo_terrain_outlines'));
        $this->assertTrue(Schema::hasColumn('fo_terrains', 'archived_at'));
        $this->assertTrue(Schema::hasColumns('fo_terrain_types', ['default_length_m', 'default_width_m']));
    }

    public function test_put_outline_creates_versions_syncs_terrain_coords_without_moving_structures_and_lists_newest_first(): void
    {
        $t = $this->topology();

        // Initially outline is null and history is empty
        $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/terrains/{$t['terrain']->id}")
            ->assertOk()
            ->assertJsonPath('data.outline', null)
            ->assertJsonPath('data.archived_at', null);

        $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/outlines")
            ->assertOk()
            ->assertJsonPath('data', []);

        // Save v1 (visible_on_imagery omitted -> defaults to true)
        $payloadV1 = $this->outlinePayload(['lat' => 50.871883, 'lng' => 4.721764, 'rotation_deg' => 0]);
        unset($payloadV1['visible_on_imagery']);

        $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/outline", $payloadV1)
            ->assertOk()
            ->assertJsonPath('data.lat', 50.871883)
            ->assertJsonPath('data.lng', 4.721764)
            ->assertJsonPath('data.outline.version', 1)
            ->assertJsonPath('data.outline.visible_on_imagery', true)
            ->assertJsonPath('data.outline.source', 'imagery')
            ->assertJsonPath('data.outline.created_by.id', $this->admin->id);

        // Structures never move when an outline is saved
        $structureFresh = $t['structure']->fresh();
        $this->assertEquals(50.851, $structureFresh->lat);
        $this->assertEquals(4.701, $structureFresh->lng);

        // Save v2 with matching base_version = 1 and visible_on_imagery = false
        $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/outline", $this->outlinePayload([
                'lat' => 50.880000,
                'lng' => 4.730000,
                'length_m' => 100.5,
                'width_m' => 64.25,
                'rotation_deg' => 179.5,
                'visible_on_imagery' => false,
                'source' => 'survey',
                'base_version' => 1,
            ]))
            ->assertOk()
            ->assertJsonPath('data.lat', 50.88)
            ->assertJsonPath('data.lng', 4.73)
            ->assertJsonPath('data.outline.version', 2)
            ->assertJsonPath('data.outline.visible_on_imagery', false)
            ->assertJsonPath('data.outline.source', 'survey');

        // Stale base_version = 1 returns 409 with current outline and creates no v3
        $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/outline", $this->outlinePayload([
                'lat' => 50.900000,
                'lng' => 4.750000,
                'base_version' => 1,
            ]))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('current_version', 2)
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.source', 'survey');

        // Terrain coords unchanged after 409
        $this->assertEquals(50.88, $t['terrain']->fresh()->lat);

        // History is newest-first: [2, 1]
        $history = $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/outlines")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertSame([2, 1], collect($history->json('data'))->pluck('version')->all());
    }

    public function test_outline_validation_enforces_domain_bounds_and_base_version_on_empty_terrain(): void
    {
        $t = $this->topology();

        // base_version = 1 on a terrain with no outline yet -> 409 (current_version 0, data null)
        $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/outline", $this->outlinePayload([
                'base_version' => 1,
            ]))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('current_version', 0)
            ->assertJsonPath('data', null);

        // Invalid rotation_deg (180 is out of 0 <= x < 180), length_m <= 0, unknown source
        $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/outline", $this->outlinePayload([
                'rotation_deg' => 180,
                'length_m' => 0,
                'width_m' => -5,
                'source' => 'satellite_guess',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rotation_deg', 'length_m', 'width_m', 'source']);
    }

    public function test_archive_and_restore_terrain_updates_lists_counts_and_client_portal_without_breaking_history(): void
    {
        $t = $this->topology('ArchiveTest');
        $otherTerrain = Terrain::factory()->create(['complex_id' => $t['complex']->id]);

        $clientUser = User::factory()->create();
        $clientUser->assignRole('client');
        $clientUser->fieldOpsClients()->attach($t['client']->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        // Archive terrain (idempotent on second call)
        $archived = $this->asUser($this->admin)
            ->postJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/archive")
            ->assertOk();
        $this->assertNotNull($archived->json('data.archived_at'));
        $firstArchivedAt = $archived->json('data.archived_at');

        $this->asUser($this->admin)
            ->postJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.archived_at', $firstArchivedAt);

        // Excluded from default GET /terrains and GET /terrains/count
        $list = $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/terrains?complex_id={$t['complex']->id}")
            ->assertOk();
        $this->assertSame([$otherTerrain->id], collect($list->json('data'))->pluck('id')->all());

        $this->asUser($this->admin)
            ->getJson('/api/v1/fieldops/terrains/count')
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        // Included when include_archived=1
        $withArchived = $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/terrains?complex_id={$t['complex']->id}&include_archived=1")
            ->assertOk();
        $this->assertCount(2, $withArchived->json('data'));

        $this->asUser($this->admin)
            ->getJson('/api/v1/fieldops/terrains/count?include_archived=1')
            ->assertOk()
            ->assertJsonPath('data.total', 2);

        // GET /terrains/{id} still answers for archived terrain
        $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/terrains/{$t['terrain']->id}")
            ->assertOk()
            ->assertJsonPath('data.archived_at', $firstArchivedAt);

        // Complex counts exclude archived terrain but STILL count structure and luminaire
        $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/complexes/{$t['complex']->id}")
            ->assertOk()
            ->assertJsonPath('data.counts.terrains', 1)
            ->assertJsonPath('data.counts.structures', 1)
            ->assertJsonPath('data.counts.luminaires', 1);

        // Client portal hides archived terrain
        $portal = $this->asUser($clientUser)
            ->getJson('/api/v1/fieldops/client-portal/infrastructure')
            ->assertOk();
        $portalTerrainIds = collect($portal->json('data.0.terrains'))->pluck('id')->all();
        $this->assertSame([$otherTerrain->id], $portalTerrainIds);

        // Archiving never detaches pivots or clears frame.terrain_id
        $this->assertSame($t['terrain']->id, $t['frame']->fresh()->terrain_id);
        $this->assertTrue($t['structure']->terrains()->whereKey($t['terrain']->id)->exists());

        // Restore (idempotent) brings it back everywhere
        $this->asUser($this->admin)
            ->postJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.archived_at', null);

        $this->asUser($this->admin)
            ->postJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.archived_at', null);

        $this->asUser($this->admin)
            ->getJson('/api/v1/fieldops/terrains/count')
            ->assertOk()
            ->assertJsonPath('data.total', 2);
    }

    public function test_terrain_types_expose_default_dimensions_from_seeder(): void
    {
        $this->seed(TerrainTypeSeeder::class);

        $response = $this->asUser($this->admin)
            ->getJson('/api/v1/fieldops/terrain-types')
            ->assertOk();

        $byCode = collect($response->json('data'))->keyBy('code');

        $this->assertEquals(105.0, $byCode['soccer']['default_length_m']);
        $this->assertEquals(68.0, $byCode['soccer']['default_width_m']);
        $this->assertEquals(20.0, $byCode['padel']['default_length_m']);
        $this->assertEquals(10.0, $byCode['padel']['default_width_m']);
        $this->assertNull($byCode['skatepark']['default_length_m']);
        $this->assertNull($byCode['skatepark']['default_width_m']);

        // Re-running seeder does not overwrite admin-customized dimensions
        TerrainType::where('code', 'soccer')->update(['default_length_m' => 100.0, 'default_width_m' => 64.0]);
        $this->seed(TerrainTypeSeeder::class);
        $soccer = TerrainType::where('code', 'soccer')->firstOrFail();
        $this->assertEquals(100.0, $soccer->default_length_m);
        $this->assertEquals(64.0, $soccer->default_width_m);
    }

    public function test_b5_role_permissions_and_client_isolation(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');

        $assignedTech = User::factory()->create();
        $assignedTech->assignRole('technician');
        $assignedTech->fieldOpsClients()->attach($a['client']->id, [
            'is_active' => true,
            'can_view' => true,
            'can_report' => false,
            'can_manage_contacts' => false,
        ]);

        $viewer = User::factory()->create();
        $viewer->assignRole('viewer');

        $clientUser = User::factory()->create();
        $clientUser->assignRole('client');
        $clientUser->fieldOpsClients()->attach($a['client']->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        // Unauthenticated -> 401
        $this->asGuest()->putJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/outline", $this->outlinePayload())->assertUnauthorized();
        $this->asGuest()->getJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/outlines")->assertUnauthorized();
        $this->asGuest()->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/archive")->assertUnauthorized();
        $this->asGuest()->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/restore")->assertUnauthorized();

        // Viewer (read-only) -> 403 on write routes (including POST archive/restore!), 200 on GET outlines
        $this->asUser($viewer)->putJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/outline", $this->outlinePayload())->assertForbidden();
        $this->asUser($viewer)->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/archive")->assertForbidden();
        $this->asUser($viewer)->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/restore")->assertForbidden();
        $this->asUser($viewer)->getJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/outlines")->assertOk();

        // Client -> 403 on all mutations
        $this->asUser($clientUser)->putJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/outline", $this->outlinePayload())->assertForbidden();
        $this->asUser($clientUser)->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/archive")->assertForbidden();
        $this->asUser($clientUser)->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/restore")->assertForbidden();

        // Assigned technician -> 200 on Client A, 403 on Client B
        $this->asUser($assignedTech)->putJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/outline", $this->outlinePayload())->assertOk();
        $this->asUser($assignedTech)->getJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/outlines")->assertOk();
        $this->asUser($assignedTech)->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/archive")->assertOk();
        $this->asUser($assignedTech)->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/restore")->assertOk();

        $this->asUser($assignedTech)->putJson("/api/v1/fieldops/terrains/{$b['terrain']->id}/outline", $this->outlinePayload())->assertForbidden();
        $this->asUser($assignedTech)->getJson("/api/v1/fieldops/terrains/{$b['terrain']->id}/outlines")->assertForbidden();
        $this->asUser($assignedTech)->postJson("/api/v1/fieldops/terrains/{$b['terrain']->id}/archive")->assertForbidden();
        $this->asUser($assignedTech)->postJson("/api/v1/fieldops/terrains/{$b['terrain']->id}/restore")->assertForbidden();
    }
}

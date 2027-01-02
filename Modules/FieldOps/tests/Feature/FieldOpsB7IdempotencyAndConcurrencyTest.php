<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\EditComplex;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\ElectricalBoardType;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminaireFrameType;
use Modules\FieldOps\Models\LuminairePosition;
use Modules\FieldOps\Models\LuminaireSubgroup;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\StructureType;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainType;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Support\LockedTranslationWriter;
use Modules\Performance\Models\Mirror\MirrorRelationDelivery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FieldOpsB7IdempotencyAndConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));

        foreach ([
            'fieldops.view-all-clients',
            'fieldops.create',
            'fieldops.update',
            'fieldops.delete-infrastructure',
            'fieldops.media',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        Role::findOrCreate('super_admin', 'web')->syncPermissions([
            'fieldops.view-all-clients',
            'fieldops.create',
            'fieldops.update',
            'fieldops.delete-infrastructure',
            'fieldops.media',
        ]);
        Role::findOrCreate('admin', 'web')->syncPermissions([
            'fieldops.view-all-clients',
            'fieldops.create',
            'fieldops.update',
            'fieldops.delete-infrastructure',
            'fieldops.media',
        ]);
        Role::findOrCreate('project_manager', 'web')->syncPermissions([
            'fieldops.view-all-clients',
            'fieldops.create',
            'fieldops.update',
            'fieldops.media',
        ]);
        Role::findOrCreate('technician', 'web')->syncPermissions([
            'fieldops.create',
            'fieldops.update',
            'fieldops.media',
        ]);
        Role::findOrCreate('viewer', 'web')->syncPermissions(['fieldops.view-all-clients']);
        Role::findOrCreate('client', 'web')->syncPermissions([]);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $this->pm = User::factory()->create();
        $this->pm->assignRole('project_manager');
    }

    private function asUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('b7-test')->plainTextToken);
    }

    private function asGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => '']);
    }

    /**
     * @return array{
     *     client: FoClient,
     *     complex: Complex,
     *     terrainType: TerrainType,
     *     terrain: Terrain,
     *     terrain2: Terrain,
     *     structureType: StructureType,
     *     structure: Structure,
     *     frameType: LuminaireFrameType,
     *     frame: LuminaireFrame,
     *     position: LuminairePosition,
     *     subgroup: LuminaireSubgroup,
     *     luminaireType: LuminaireType,
     *     luminaire: Luminaire,
     *     boardType: ElectricalBoardType,
     *     board: ElectricalBoard
     * }
     */
    private function topology(string $label = 'B7'): array
    {
        $client = FoClient::factory()->create(['name' => "{$label} Client"]);
        $complex = Complex::factory()->create([
            'client_id' => $client->id,
            'name' => "{$label} Complex",
            'lat' => 50.9000,
            'lng' => 5.3000,
            'zoom' => 17,
        ]);
        $terrainType = TerrainType::factory()->create();
        $terrain = Terrain::factory()->create([
            'complex_id' => $complex->id,
            'terrain_type_id' => $terrainType->id,
            'lat' => 50.9010,
            'lng' => 5.3010,
        ]);
        $terrain2 = Terrain::factory()->create([
            'complex_id' => $complex->id,
            'terrain_type_id' => $terrainType->id,
            'lat' => 50.9020,
            'lng' => 5.3020,
        ]);
        $structureType = StructureType::factory()->create();
        $structure = Structure::factory()->create([
            'complex_id' => $complex->id,
            'structure_type_id' => $structureType->id,
            'height_cm' => 1200,
            'lat' => 50.9015,
            'lng' => 5.3015,
        ]);
        $structure->terrains()->attach($terrain->id);

        $frameType = LuminaireFrameType::factory()->create();
        $frame = LuminaireFrame::factory()->create([
            'luminaire_frame_type_id' => $frameType->id,
            'terrain_id' => $terrain->id,
            'sort_order' => 1,
        ]);
        $frame->structures()->attach($structure->id);

        $position = LuminairePosition::query()->create([
            'luminaire_frame_id' => $frame->id,
            'terrain_id' => $terrain->id,
            'frame_position' => 1,
            'frame_x' => 0.5,
            'frame_y' => 0.5,
            'position_version' => 1,
        ]);

        $subgroup = LuminaireSubgroup::factory()->create();
        $luminaireType = LuminaireType::factory()->create(['luminaire_subgroup_id' => $subgroup->id]);
        $luminaire = Luminaire::factory()->create([
            'luminaire_frame_id' => $frame->id,
            'luminaire_position_id' => $position->id,
            'active_position_id' => $position->id,
            'luminaire_subgroup_id' => $subgroup->id,
            'luminaire_type_id' => $luminaireType->id,
            'frame_position' => 1,
            'frame_x' => 0.5,
            'frame_y' => 0.5,
            'position_version' => 1,
        ]);

        $boardType = ElectricalBoardType::factory()->create();
        $board = ElectricalBoard::factory()->create([
            'electrical_board_type_id' => $boardType->id,
            'lat' => 50.9005,
            'lng' => 5.3005,
        ]);
        $board->complexes()->attach($complex->id);

        return compact(
            'client',
            'complex',
            'terrainType',
            'terrain',
            'terrain2',
            'structureType',
            'structure',
            'frameType',
            'frame',
            'position',
            'subgroup',
            'luminaireType',
            'luminaire',
            'boardType',
            'board',
        );
    }

    public function test_b7_migration_adds_client_uuid_and_version_columns_and_is_reversible(): void
    {
        foreach (['fo_terrains', 'fo_structures', 'fo_luminaire_frames', 'fo_luminaires', 'media'] as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'client_uuid'), "Expected client_uuid on {$table}");
        }
        $this->assertTrue(Schema::hasColumn('media', 'uploaded_by_user_id'));

        foreach (['fo_complexes', 'fo_terrains', 'fo_structures', 'fo_luminaire_frames', 'fo_luminaires', 'fo_electrical_boards'] as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'version'), "Expected version on {$table}");
        }

        $migration = require base_path('Modules/FieldOps/database/migrations/2026_12_18_042_add_client_uuid_and_optimistic_version_to_fieldops.php');
        $migration->down();

        foreach (['fo_terrains', 'fo_structures', 'fo_luminaire_frames', 'fo_luminaires', 'media'] as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'client_uuid'));
        }
        $this->assertFalse(Schema::hasColumn('media', 'uploaded_by_user_id'));
        foreach (['fo_complexes', 'fo_terrains', 'fo_structures', 'fo_luminaire_frames', 'fo_luminaires', 'fo_electrical_boards'] as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'version'));
        }

        $migration->up();

        foreach (['fo_terrains', 'fo_structures', 'fo_luminaire_frames', 'fo_luminaires', 'media'] as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'client_uuid'));
        }
        foreach (['fo_complexes', 'fo_terrains', 'fo_structures', 'fo_luminaire_frames', 'fo_luminaires', 'fo_electrical_boards'] as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'version'));
        }
    }

    public function test_client_uuid_create_idempotency_returns_200_for_same_user_and_409_for_foreign_or_trashed(): void
    {
        $t = $this->topology('Idem');

        // 1. Terrain
        $terrainUuid = (string) Str::uuid();
        $terrainPayload = [
            'complex_id' => $t['complex']->id,
            'terrain_type_id' => $t['terrainType']->id,
            'name' => ['nl' => 'Veld Retry'],
            'client_uuid' => $terrainUuid,
        ];
        $createdTerrain = $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/terrains', $terrainPayload)
            ->assertCreated()
            ->assertJsonPath('data.client_uuid', $terrainUuid)
            ->assertJsonPath('data.version', 1);
        $terrainId = $createdTerrain->json('data.id');

        $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/terrains', $terrainPayload)
            ->assertOk()
            ->assertJsonPath('data.id', $terrainId);
        $this->assertSame(1, Terrain::where('client_uuid', $terrainUuid)->count());

        $this->asUser($this->pm)
            ->postJson('/api/v1/fieldops/terrains', $terrainPayload)
            ->assertStatus(409);

        Terrain::findOrFail($terrainId)->delete();
        $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/terrains', $terrainPayload)
            ->assertStatus(409);

        // 2. Structure
        $structureUuid = (string) Str::uuid();
        $structurePayload = [
            'complex_id' => $t['complex']->id,
            'structure_type_id' => $t['structureType']->id,
            'terrain_ids' => [$t['terrain']->id],
            'height_cm' => 1400,
            'client_uuid' => $structureUuid,
        ];
        $createdStructure = $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/structures', $structurePayload)
            ->assertCreated()
            ->assertJsonPath('data.client_uuid', $structureUuid)
            ->assertJsonPath('data.version', 1);
        $structureId = $createdStructure->json('data.id');

        $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/structures', $structurePayload)
            ->assertOk()
            ->assertJsonPath('data.id', $structureId);
        $this->assertSame(1, Structure::where('client_uuid', $structureUuid)->count());
        $this->asUser($this->pm)->postJson('/api/v1/fieldops/structures', $structurePayload)->assertStatus(409);

        // 3. LuminaireFrame
        $frameUuid = (string) Str::uuid();
        $framePayload = [
            'luminaire_frame_type_id' => $t['frameType']->id,
            'structure_ids' => [$t['structure']->id],
            'terrain_id' => $t['terrain']->id,
            'client_uuid' => $frameUuid,
        ];
        $createdFrame = $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/luminaire-frames', $framePayload)
            ->assertCreated()
            ->assertJsonPath('data.client_uuid', $frameUuid)
            ->assertJsonPath('data.version', 1);
        $frameId = $createdFrame->json('data.id');

        $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/luminaire-frames', $framePayload)
            ->assertOk()
            ->assertJsonPath('data.id', $frameId);
        $this->assertSame(1, LuminaireFrame::where('client_uuid', $frameUuid)->count());
        $this->asUser($this->pm)->postJson('/api/v1/fieldops/luminaire-frames', $framePayload)->assertStatus(409);

        // 4. Luminaire (with explicit serial_number AND vacant luminaire_position_id to prove retry bypasses 422)
        $vacantPos = LuminairePosition::query()->create([
            'luminaire_frame_id' => $t['frame']->id,
            'frame_position' => 2,
            'frame_x' => 0.8,
            'frame_y' => 0.2,
            'position_version' => 1,
        ]);
        $luminaireUuid = (string) Str::uuid();
        $luminairePayload = [
            'luminaire_frame_id' => $t['frame']->id,
            'luminaire_position_id' => $vacantPos->id,
            'luminaire_subgroup_id' => $t['subgroup']->id,
            'luminaire_type_id' => $t['luminaireType']->id,
            'serial_number' => 'SN-B7-RETRY-001',
            'client_uuid' => $luminaireUuid,
        ];
        $createdLuminaire = $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/luminaires', $luminairePayload)
            ->assertCreated()
            ->assertJsonPath('data.client_uuid', $luminaireUuid)
            ->assertJsonPath('data.version', 1);
        $luminaireId = $createdLuminaire->json('data.id');

        $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/luminaires', $luminairePayload)
            ->assertOk()
            ->assertJsonPath('data.id', $luminaireId);
        $this->assertSame(1, Luminaire::where('client_uuid', $luminaireUuid)->count());
        $this->asUser($this->pm)->postJson('/api/v1/fieldops/luminaires', $luminairePayload)->assertStatus(409);

        // Validation: invalid UUID -> 422
        $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/terrains', array_merge($terrainPayload, ['client_uuid' => 'not-a-uuid']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['client_uuid']);
    }

    public function test_optimistic_version_expected_version_guards_all_six_entities_and_keeps_luminaire_position_version_independent(): void
    {
        $t = $this->topology('Version');

        // Map endpoints expose version on all entities
        $this->asUser($this->admin)
            ->getJson('/api/v1/fieldops/complexes/map')
            ->assertOk()
            ->assertJsonPath('data.0.version', 1);

        $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/complexes/{$t['complex']->id}/map")
            ->assertOk()
            ->assertJsonPath('data.complex.version', 1)
            ->assertJsonPath('data.terrains.0.version', 1)
            ->assertJsonPath('data.structures.0.version', 1)
            ->assertJsonPath('data.structures.0.frames.0.version', 1)
            ->assertJsonPath('data.structures.0.frames.0.luminaires.0.version', 1)
            ->assertJsonPath('data.electrical_boards.0.version', 1);

        // 1. Complex
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/complexes/{$t['complex']->id}", ['zoom' => 18, 'expected_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.version', 2);

        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/complexes/{$t['complex']->id}", ['zoom' => 19, 'expected_version' => 1])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('current_version', 2)
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.zoom', 18);

        // Omitting expected_version works for Sport backwards compatibility
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/complexes/{$t['complex']->id}", ['zoom' => 19])
            ->assertOk()
            ->assertJsonPath('data.version', 3);

        // 2. Terrain (+ outline with same lat/lng bumps terrain.version)
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/terrains/{$t['terrain']->id}", ['name' => ['nl' => 'Nieuw'], 'expected_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.version', 2);

        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/terrains/{$t['terrain']->id}", ['name' => ['nl' => 'Stale'], 'expected_version' => 1])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('current_version', 2)
            ->assertJsonPath('data.version', 2);

        $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/terrains/{$t['terrain']->id}/outline", [
                'lat' => $t['terrain']->lat,
                'lng' => $t['terrain']->lng,
                'length_m' => 105,
                'width_m' => 68,
                'rotation_deg' => 0,
                'source' => 'imagery',
            ])
            ->assertOk()
            ->assertJsonPath('data.version', 3);

        // 3. Structure (+ attach/detach terrain bumps version only when pivot actually changes)
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/structures/{$t['structure']->id}", ['height_cm' => 1500, 'expected_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.version', 2);

        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/structures/{$t['structure']->id}", ['height_cm' => 1600, 'expected_version' => 1])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('current_version', 2)
            ->assertJsonPath('data.version', 2);

        $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/structures/{$t['structure']->id}/terrains/{$t['terrain2']->id}")
            ->assertOk()
            ->assertJsonPath('data.version', 3);

        // Idempotent repeat attach does NOT bump version
        $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/structures/{$t['structure']->id}/terrains/{$t['terrain2']->id}")
            ->assertOk()
            ->assertJsonPath('data.version', 3);

        $this->asUser($this->admin)
            ->deleteJson("/api/v1/fieldops/structures/{$t['structure']->id}/terrains/{$t['terrain2']->id}")
            ->assertOk()
            ->assertJsonPath('data.version', 4);

        // 4. LuminaireFrame
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaire-frames/{$t['frame']->id}", ['sort_order' => 2, 'expected_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.version', 2);

        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaire-frames/{$t['frame']->id}", ['sort_order' => 3, 'expected_version' => 1])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('current_version', 2)
            ->assertJsonPath('data.version', 2);

        // 5. Luminaire: expected_version vs position_version independence + terrain_override_id bump
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaires/{$t['luminaire']->id}", ['terrain_override_id' => null, 'expected_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.version', 2);

        // Stale expected_version with valid position_version -> C15 409 (current_version + data)
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaires/{$t['luminaire']->id}", [
                'frame_x' => 0.3,
                'frame_y' => 0.4,
                'position_version' => 1,
                'expected_version' => 1,
            ])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('current_version', 2)
            ->assertJsonPath('data.version', 2);

        // Valid expected_version with stale position_version -> existing PositionConflict 409
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaires/{$t['luminaire']->id}", [
                'frame_x' => 0.3,
                'frame_y' => 0.4,
                'position_version' => 99,
                'expected_version' => 2,
            ])
            ->assertStatus(409)
            ->assertJsonPath('current_position_version', 1);

        // 6. ElectricalBoard
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/electrical-boards/{$t['board']->id}", ['lat' => 50.91, 'expected_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.version', 2);

        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/electrical-boards/{$t['board']->id}", ['lat' => 50.92, 'expected_version' => 1])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('current_version', 2)
            ->assertJsonPath('data.version', 2);
    }

    public function test_version_bumps_on_filament_edit_and_skips_noop_cafca_sync(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');
        $this->actingAs($superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $client = FoClient::factory()->create(['relation_id' => 880]);
        $complex = Complex::factory()->create([
            'client_id' => $client->id,
            'relation_id' => 880,
            'delivery_seq_nr' => 1,
            'name' => 'Sync Sportpark',
            'street' => 'Sportlaan 1',
            'city' => 'Genk',
            'zipcode' => '3600',
            'lat' => 50.96,
            'lng' => 5.50,
            'zoom' => 17,
        ]);
        $this->assertSame(1, $complex->version);

        // Filament edit bumps version (CLA-936: the zoom is only saved when the pin moves)
        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->set('data.lat', 50.97)
            ->set('data.zoom', 18)
            ->call('save')
            ->assertHasNoFormErrors();

        $complex->refresh();
        $this->assertSame(2, $complex->version);

        // No-op CAFCA sync keeps version = 2
        Http::fake();
        $delivery = MirrorRelationDelivery::create([
            'relation_id' => 880,
            'seq_nr' => 1,
            'name' => 'Sync Sportpark',
            'street' => 'Sportlaan 1',
            'city' => 'Genk',
            'zipcode' => '3600',
            'fl_active' => true,
        ]);

        $this->artisan('fieldops:sync-complexes-from-relation-deliveries')->assertExitCode(0);
        $this->assertSame(2, $complex->fresh()->version);

        // Real CAFCA change bumps version to 3
        $delivery->update(['name' => 'Sync Sportpark Renamed']);
        $this->artisan('fieldops:sync-complexes-from-relation-deliveries')->assertExitCode(0);
        $this->assertSame(3, $complex->fresh()->version);

        // Background AI translation write (LockedTranslationWriter) does NOT bump version
        $terrainType = TerrainType::factory()->create();
        $terrain = Terrain::factory()->create([
            'complex_id' => $complex->id,
            'terrain_type_id' => $terrainType->id,
            'name' => ['nl' => 'Veld 1'],
        ]);
        $this->assertSame(1, $terrain->version);

        LockedTranslationWriter::write($terrain, ['name' => ['en' => 'Field 1']]);
        $this->assertSame(1, $terrain->fresh()->version);

        // Single-request frame PATCH changing both scalar field + structure_ids (pruning terrain_id) bumps version once (+1, not +2)
        $structure1 = Structure::factory()->create(['complex_id' => $complex->id]);
        $structure2 = Structure::factory()->create(['complex_id' => $complex->id]);
        $structure1->terrains()->attach($terrain->id);
        $frameType = LuminaireFrameType::factory()->create();
        $frame = LuminaireFrame::factory()->create([
            'luminaire_frame_type_id' => $frameType->id,
            'terrain_id' => $terrain->id,
            'sort_order' => 0,
        ]);
        $frame->structures()->attach($structure1->id);
        $this->assertSame(1, $frame->version);

        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaire-frames/{$frame->id}", [
                'sort_order' => 2,
                'structure_ids' => [$structure2->id],
                'expected_version' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.terrain_id', null);
    }

    public function test_media_upload_supports_client_uuid_idempotency_conflict_and_exif_metadata(): void
    {
        Storage::fake('public');

        $t = $this->topology('Media');
        $otherStructure = Structure::factory()->create(['complex_id' => $t['complex']->id]);
        $photoUuid = (string) Str::uuid();
        $takenAt = '2026-12-18T08:15:00Z';

        $created = $this->asUser($this->admin)
            ->post("/api/v1/fieldops/structures/{$t['structure']->id}/media", [
                'collection' => 'photos',
                'file' => UploadedFile::fake()->image('pole.jpg'),
                'client_uuid' => $photoUuid,
                'taken_at' => $takenAt,
                'lat' => 50.9015,
                'lng' => 5.3015,
                'accuracy_m' => 4.2,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.client_uuid', $photoUuid)
            ->assertJsonPath('data.lat', 50.9015)
            ->assertJsonPath('data.lng', 5.3015)
            ->assertJsonPath('data.accuracy_m', 4.2);
        $mediaId = $created->json('data.id');
        $this->assertNotNull($created->json('data.taken_at'));

        // GET structure exposes client_uuid + EXIF on photos[]
        $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/structures/{$t['structure']->id}")
            ->assertOk()
            ->assertJsonPath('data.photos.0.id', $mediaId)
            ->assertJsonPath('data.photos.0.client_uuid', $photoUuid)
            ->assertJsonPath('data.photos.0.lat', 50.9015)
            ->assertJsonPath('data.photos.0.lng', 5.3015)
            ->assertJsonPath('data.photos.0.accuracy_m', 4.2);

        // Retry by same user on same target -> 200 without duplicating media
        $this->asUser($this->admin)
            ->post("/api/v1/fieldops/structures/{$t['structure']->id}/media", [
                'collection' => 'photos',
                'file' => UploadedFile::fake()->image('pole-retry.jpg'),
                'client_uuid' => $photoUuid,
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.id', $mediaId);
        $this->assertSame(1, $t['structure']->fresh()->getMedia('photos')->count());

        // Same user on a DIFFERENT structure -> 409
        $this->asUser($this->admin)
            ->post("/api/v1/fieldops/structures/{$otherStructure->id}/media", [
                'collection' => 'photos',
                'file' => UploadedFile::fake()->image('other.jpg'),
                'client_uuid' => $photoUuid,
            ], ['Accept' => 'application/json'])
            ->assertStatus(409);

        // Different user on SAME structure -> 409
        $this->asUser($this->pm)
            ->post("/api/v1/fieldops/structures/{$t['structure']->id}/media", [
                'collection' => 'photos',
                'file' => UploadedFile::fake()->image('foreign.jpg'),
                'client_uuid' => $photoUuid,
            ], ['Accept' => 'application/json'])
            ->assertStatus(409);

        // Invalid EXIF / UUID -> 422
        $this->asUser($this->admin)
            ->post("/api/v1/fieldops/structures/{$t['structure']->id}/media", [
                'collection' => 'photos',
                'file' => UploadedFile::fake()->image('bad.jpg'),
                'client_uuid' => 'not-uuid',
                'lat' => 95,
                'accuracy_m' => -1,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['client_uuid', 'lat', 'accuracy_m']);
    }

    public function test_b7_role_permissions_and_client_isolation(): void
    {
        $a = $this->topology('ClientA');
        $b = $this->topology('ClientB');

        $techA = User::factory()->create();
        $techA->assignRole('technician');
        $techA->fieldOpsClients()->attach($a['client']->id, [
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
        $this->asGuest()->patchJson("/api/v1/fieldops/complexes/{$a['complex']->id}", ['zoom' => 18, 'expected_version' => 1])->assertUnauthorized();

        // Viewer and client -> 403 on versioned update
        $this->asUser($viewer)->patchJson("/api/v1/fieldops/complexes/{$a['complex']->id}", ['zoom' => 18, 'expected_version' => 1])->assertForbidden();
        $this->asUser($clientUser)->patchJson("/api/v1/fieldops/complexes/{$a['complex']->id}", ['zoom' => 18, 'expected_version' => 1])->assertForbidden();

        // Technician A cannot update Client B even with expected_version
        $this->asUser($techA)->patchJson("/api/v1/fieldops/complexes/{$b['complex']->id}", ['zoom' => 18, 'expected_version' => 1])->assertForbidden();

        // Admin creates terrain on Client B with UUID; Tech A reusing that UUID on Client A gets 409 (never leaks Client B's record)
        $foreignUuid = (string) Str::uuid();
        $this->asUser($this->admin)->postJson('/api/v1/fieldops/terrains', [
            'complex_id' => $b['complex']->id,
            'terrain_type_id' => $b['terrainType']->id,
            'name' => ['nl' => 'B Secret'],
            'client_uuid' => $foreignUuid,
        ])->assertCreated();

        $this->asUser($techA)->postJson('/api/v1/fieldops/terrains', [
            'complex_id' => $a['complex']->id,
            'terrain_type_id' => $a['terrainType']->id,
            'name' => ['nl' => 'A Probe'],
            'client_uuid' => $foreignUuid,
        ])->assertStatus(409)
            ->assertJsonMissing(['B Secret']);

        // Unauthorized roles (viewer, client) sending an existing client_uuid get 403 (never 200/409 probe)
        $this->asUser($viewer)->postJson('/api/v1/fieldops/terrains', [
            'complex_id' => $a['complex']->id,
            'terrain_type_id' => $a['terrainType']->id,
            'name' => ['nl' => 'Viewer Probe'],
            'client_uuid' => $foreignUuid,
        ])->assertForbidden();

        $this->asUser($clientUser)->postJson('/api/v1/fieldops/terrains', [
            'complex_id' => $a['complex']->id,
            'terrain_type_id' => $a['terrainType']->id,
            'name' => ['nl' => 'Client Probe'],
            'client_uuid' => $foreignUuid,
        ])->assertForbidden();

        // Media client_uuid authorization runs BEFORE UUID lookup: viewer, client, and out-of-scope techA get 403 (not 409)
        Storage::fake('public');
        $mediaUuid = (string) Str::uuid();
        $this->asUser($this->admin)->post("/api/v1/fieldops/structures/{$b['structure']->id}/media", [
            'collection' => 'photos',
            'file' => UploadedFile::fake()->image('b.jpg'),
            'client_uuid' => $mediaUuid,
        ], ['Accept' => 'application/json'])->assertCreated();

        foreach ([$viewer, $clientUser, $techA] as $unauthorized) {
            $this->asUser($unauthorized)->post("/api/v1/fieldops/structures/{$b['structure']->id}/media", [
                'collection' => 'photos',
                'file' => UploadedFile::fake()->image('probe.jpg'),
                'client_uuid' => $mediaUuid,
            ], ['Accept' => 'application/json'])->assertForbidden();
        }

        // Invalid expected_version (0 or non-integer) returns 422
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/complexes/{$a['complex']->id}", ['zoom' => 18, 'expected_version' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expected_version']);

        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/complexes/{$a['complex']->id}", ['zoom' => 18, 'expected_version' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expected_version']);
    }
}

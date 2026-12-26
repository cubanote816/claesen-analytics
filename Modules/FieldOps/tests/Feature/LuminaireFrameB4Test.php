<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminaireFrameType;
use Modules\FieldOps\Models\LuminairePosition;
use Modules\FieldOps\Models\LuminaireSubgroup;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LuminaireFrameB4Test extends TestCase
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
        Role::findOrCreate('technician', 'web')->syncPermissions(['fieldops.create', 'fieldops.update']);
        Role::findOrCreate('viewer', 'web')->syncPermissions(['fieldops.view-all-clients']);
        Role::findOrCreate('client', 'web')->syncPermissions([]);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function asUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('b4-test')->plainTextToken);
    }

    private function asGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => '']);
    }

    /**
     * @return array{client: FoClient, complex: Complex, terrainA: Terrain, terrainB: Terrain, terrainC: Terrain, structure1: Structure, structure2: Structure}
     */
    private function buildComplexTopology(string $label = 'B4'): array
    {
        $client = FoClient::factory()->create(['name' => $label]);
        $complex = Complex::factory()->create(['client_id' => $client->id, 'name' => "{$label} Complex"]);
        $terrainA = Terrain::factory()->create(['complex_id' => $complex->id, 'name' => ['en' => "{$label} Terrain A"]]);
        $terrainB = Terrain::factory()->create(['complex_id' => $complex->id, 'name' => ['en' => "{$label} Terrain B"]]);
        $terrainC = Terrain::factory()->create(['complex_id' => $complex->id, 'name' => ['en' => "{$label} Terrain C"]]);

        $structure1 = Structure::factory()->create(['complex_id' => $complex->id]);
        $structure1->terrains()->attach($terrainA->id);

        $structure2 = Structure::factory()->create(['complex_id' => $complex->id]);
        $structure2->terrains()->attach($terrainB->id);

        return compact('client', 'complex', 'terrainA', 'terrainB', 'terrainC', 'structure1', 'structure2');
    }

    private function createLuminaireType(): array
    {
        $subgroup = LuminaireSubgroup::factory()->create();
        $type = LuminaireType::factory()->create(['luminaire_subgroup_id' => $subgroup->id]);

        return [$subgroup, $type];
    }

    public function test_b4_migration_columns_exist_and_are_reversible(): void
    {
        $this->assertTrue(Schema::hasColumns('fo_luminaire_frames', ['terrain_id', 'sort_order']));
        $this->assertTrue(Schema::hasColumn('fo_luminaire_positions', 'terrain_id'));

        $migration = require base_path('Modules/FieldOps/database/migrations/2026_12_16_039_add_terrain_and_sort_order_to_frames_and_positions.php');
        $migration->down();

        $this->assertFalse(Schema::hasColumn('fo_luminaire_frames', 'terrain_id'));
        $this->assertFalse(Schema::hasColumn('fo_luminaire_frames', 'sort_order'));
        $this->assertFalse(Schema::hasColumn('fo_luminaire_positions', 'terrain_id'));

        $migration->up();

        $this->assertTrue(Schema::hasColumns('fo_luminaire_frames', ['terrain_id', 'sort_order']));
        $this->assertTrue(Schema::hasColumn('fo_luminaire_positions', 'terrain_id'));
    }

    public function test_structure_can_hold_more_than_two_frames_on_create_and_update(): void
    {
        $t = $this->buildComplexTopology();
        $frameType = LuminaireFrameType::factory()->create();

        for ($i = 0; $i < 4; $i++) {
            $this->asUser($this->admin)
                ->postJson('/api/v1/fieldops/luminaire-frames', [
                    'luminaire_frame_type_id' => $frameType->id,
                    'structure_ids' => [$t['structure1']->id],
                    'sort_order' => $i,
                ])
                ->assertCreated()
                ->assertJsonPath('data.sort_order', $i);
        }

        $fifth = LuminaireFrame::factory()->create(['luminaire_frame_type_id' => $frameType->id]);
        $fifth->structures()->attach($t['structure2']->id);

        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaire-frames/{$fifth->id}", [
                'structure_ids' => [$t['structure1']->id],
                'sort_order' => 4,
            ])
            ->assertOk()
            ->assertJsonPath('data.sort_order', 4);

        $this->assertSame(5, $t['structure1']->luminaireFrames()->count());
    }

    public function test_frame_terrain_and_sort_order_validation_and_multi_pole_support(): void
    {
        $t = $this->buildComplexTopology('Primary');
        $other = $this->buildComplexTopology('Other');
        $frameType = LuminaireFrameType::factory()->create();

        // Sport backwards-compatibility: omitting terrain_id and sort_order works
        $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/luminaire-frames', [
                'luminaire_frame_type_id' => $frameType->id,
                'structure_ids' => [$t['structure1']->id],
            ])
            ->assertCreated()
            ->assertJsonPath('data.terrain_id', null)
            ->assertJsonPath('data.sort_order', 0);

        // Multi-pole frame accepts terrain from either attached pole (terrainA or terrainB)
        $created = $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/luminaire-frames', [
                'luminaire_frame_type_id' => $frameType->id,
                'structure_ids' => [$t['structure1']->id, $t['structure2']->id],
                'terrain_id' => $t['terrainB']->id,
                'sort_order' => 2,
            ])
            ->assertCreated()
            ->assertJsonPath('data.terrain_id', $t['terrainB']->id)
            ->assertJsonPath('data.sort_order', 2);

        $frameId = (int) $created->json('data.id');

        // Reject terrain in the same complex that is not on any of the frame's structures
        $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/luminaire-frames', [
                'luminaire_frame_type_id' => $frameType->id,
                'structure_ids' => [$t['structure1']->id, $t['structure2']->id],
                'terrain_id' => $t['terrainC']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['terrain_id']);

        // Reject cross-client terrain
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaire-frames/{$frameId}", [
                'terrain_id' => $other['terrainA']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['terrain_id']);

        // Reject negative sort_order
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaire-frames/{$frameId}", [
                'sort_order' => -1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort_order']);

        // Removing structure2 from the frame clears terrain_id (terrainB is no longer on its poles)
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaire-frames/{$frameId}", [
                'structure_ids' => [$t['structure1']->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.terrain_id', null);
    }

    public function test_structure_show_orders_frames_by_sort_order_then_id(): void
    {
        $t = $this->buildComplexTopology();
        $frameType = LuminaireFrameType::factory()->create();

        $f1 = LuminaireFrame::factory()->create(['luminaire_frame_type_id' => $frameType->id, 'sort_order' => 30]);
        $f2 = LuminaireFrame::factory()->create(['luminaire_frame_type_id' => $frameType->id, 'sort_order' => 10]);
        $f3 = LuminaireFrame::factory()->create(['luminaire_frame_type_id' => $frameType->id, 'sort_order' => 10]);
        $t['structure1']->luminaireFrames()->attach([$f1->id, $f2->id, $f3->id]);

        $response = $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/structures/{$t['structure1']->id}")
            ->assertOk();

        $ids = collect($response->json('data.luminaire_frames'))->pluck('id')->all();
        $this->assertSame([$f2->id, $f3->id, $f1->id], $ids);
    }

    public function test_luminaire_inherits_frame_terrain_supports_override_and_survives_replacement(): void
    {
        $t = $this->buildComplexTopology();
        $t['structure1']->terrains()->syncWithoutDetaching([$t['terrainB']->id]);

        $frameType = LuminaireFrameType::factory()->create();
        $frame = LuminaireFrame::factory()->create([
            'luminaire_frame_type_id' => $frameType->id,
            'terrain_id' => $t['terrainA']->id,
            'sort_order' => 1,
        ]);
        $frame->structures()->attach($t['structure1']->id);

        [$subgroup, $type] = $this->createLuminaireType();
        FoMaintenanceType::query()->firstOrCreate(
            ['code' => FoMaintenanceType::CODE_REPLACEMENT],
            ['name' => ['nl' => 'Vervanging', 'en' => 'Replacement']]
        );

        // 1. Without override -> effective terrain_id inherits frame.terrain_id
        $created = $this->asUser($this->admin)
            ->postJson('/api/v1/fieldops/luminaires', [
                'luminaire_frame_id' => $frame->id,
                'luminaire_type_id' => $type->id,
                'luminaire_subgroup_id' => $subgroup->id,
                'serial_number' => 'B4-SN-001',
            ])
            ->assertCreated()
            ->assertJsonPath('data.terrain_id', $t['terrainA']->id)
            ->assertJsonPath('data.terrain_override_id', null);

        $luminaireId = (int) $created->json('data.id');
        $positionId = (int) $created->json('data.luminaire_position_id');

        // 2. Invalid terrain_override_id (terrainC not on structure1) -> 422
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaires/{$luminaireId}", [
                'terrain_override_id' => $t['terrainC']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['terrain_override_id']);

        // 3. Valid terrain_override_id (terrainB on structure1) -> persisted on fo_luminaire_positions
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaires/{$luminaireId}", [
                'terrain_override_id' => $t['terrainB']->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.terrain_id', $t['terrainB']->id)
            ->assertJsonPath('data.terrain_override_id', $t['terrainB']->id);

        $this->assertSame($t['terrainB']->id, LuminairePosition::findOrFail($positionId)->terrain_id);

        // Also verified on frame show & frame luminaires endpoints
        $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/luminaire-frames/{$frame->id}")
            ->assertOk()
            ->assertJsonPath('data.luminaires.0.terrain_id', $t['terrainB']->id)
            ->assertJsonPath('data.luminaires.0.terrain_override_id', $t['terrainB']->id);

        $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/luminaire-frames/{$frame->id}/luminaires")
            ->assertOk()
            ->assertJsonPath('data.0.terrain_id', $t['terrainB']->id)
            ->assertJsonPath('data.0.terrain_override_id', $t['terrainB']->id);

        // 4. Replace luminaire -> new luminaire keeps terrain_override_id and effective terrain_id
        $replaced = $this->asUser($this->admin)
            ->postJson("/api/v1/fieldops/luminaires/{$luminaireId}/replacement", [
                'luminaire_type_id' => $type->id,
                'luminaire_subgroup_id' => $subgroup->id,
                'serial_number' => 'B4-SN-002',
                'replacement_reason' => 'Lamp failure',
                'position_version' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('data.current_luminaire.terrain_override_id', $t['terrainB']->id)
            ->assertJsonPath('data.current_luminaire.terrain_id', $t['terrainB']->id);

        $newLuminaireId = (int) $replaced->json('data.current_luminaire.id');

        // 5. Clearing terrain_override_id reverts effective terrain_id to frame.terrain_id
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/luminaires/{$newLuminaireId}", [
                'terrain_override_id' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.terrain_override_id', null)
            ->assertJsonPath('data.terrain_id', $t['terrainA']->id);
    }

    public function test_detaching_or_syncing_terrain_from_structure_clears_orphaned_frame_and_position_terrains_only(): void
    {
        $t = $this->buildComplexTopology();
        // Attach terrainA to BOTH structure1 and structure2 for the multi-pole preservation test
        $t['structure2']->terrains()->syncWithoutDetaching([$t['terrainA']->id]);
        $t['structure1']->terrains()->syncWithoutDetaching([$t['terrainB']->id]);

        $frameType = LuminaireFrameType::factory()->create();
        [$subgroup, $type] = $this->createLuminaireType();

        // Single-pole frame on structure1: frame uses terrainA, position overrides to terrainB
        $singleFrame = LuminaireFrame::factory()->create([
            'luminaire_frame_type_id' => $frameType->id,
            'terrain_id' => $t['terrainA']->id,
        ]);
        $singleFrame->structures()->attach($t['structure1']->id);
        $singleLum = Luminaire::factory()->create([
            'luminaire_frame_id' => $singleFrame->id,
            'luminaire_type_id' => $type->id,
            'luminaire_subgroup_id' => $subgroup->id,
        ]);
        $singleLum->position()->update(['terrain_id' => $t['terrainB']->id]);

        // Shared frame on structure1 + structure2: frame & position use terrainA (still present on structure2)
        $sharedFrame = LuminaireFrame::factory()->create([
            'luminaire_frame_type_id' => $frameType->id,
            'terrain_id' => $t['terrainA']->id,
        ]);
        $sharedFrame->structures()->attach([$t['structure1']->id, $t['structure2']->id]);
        $sharedLum = Luminaire::factory()->create([
            'luminaire_frame_id' => $sharedFrame->id,
            'luminaire_type_id' => $type->id,
            'luminaire_subgroup_id' => $subgroup->id,
        ]);
        $sharedLum->position()->update(['terrain_id' => $t['terrainA']->id]);

        // 1. DELETE /structures/{structure1}/terrains/{terrainA}
        $this->asUser($this->admin)
            ->deleteJson("/api/v1/fieldops/structures/{$t['structure1']->id}/terrains/{$t['terrainA']->id}")
            ->assertOk();

        // Single-pole frame loses terrainA; its position override (terrainB) stays intact
        $this->assertNull($singleFrame->fresh()->terrain_id);
        $this->assertSame($t['terrainB']->id, $singleLum->position()->first()->terrain_id);

        // Shared frame KEEPS terrainA because structure2 still has terrainA
        $this->assertSame($t['terrainA']->id, $sharedFrame->fresh()->terrain_id);
        $this->assertSame($t['terrainA']->id, $sharedLum->position()->first()->terrain_id);

        // 2. PUT /structures/{structure1} syncing terrain_ids: [] clears terrainB from singleLum position
        $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/structures/{$t['structure1']->id}", [
                'terrain_ids' => [],
            ])
            ->assertOk();

        $this->assertNull($singleLum->position()->first()->terrain_id);
    }

    public function test_role_permissions_and_client_isolation_for_b4_fields(): void
    {
        $a = $this->buildComplexTopology('Client A');
        $b = $this->buildComplexTopology('Client B');
        $frameType = LuminaireFrameType::factory()->create();
        [$subgroup, $type] = $this->createLuminaireType();

        $assignedTech = User::factory()->create();
        $assignedTech->assignRole('technician');
        $assignedTech->fieldOpsClients()->attach($a['client']->id, [
            'is_active' => true,
            'can_view' => true,
            'can_report' => false,
            'can_manage_contacts' => false,
        ]);

        $unassignedTech = User::factory()->create();
        $unassignedTech->assignRole('technician');

        $viewer = User::factory()->create();
        $viewer->assignRole('viewer');

        $clientUser = User::factory()->create();
        $clientUser->assignRole('client');
        $clientUser->fieldOpsClients()->attach($a['client']->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        $payload = [
            'luminaire_frame_type_id' => $frameType->id,
            'structure_ids' => [$a['structure1']->id],
            'terrain_id' => $a['terrainA']->id,
            'sort_order' => 1,
        ];

        $this->asGuest()->postJson('/api/v1/fieldops/luminaire-frames', $payload)->assertUnauthorized();
        $this->asUser($viewer)->postJson('/api/v1/fieldops/luminaire-frames', $payload)->assertForbidden();
        $this->asUser($clientUser)->postJson('/api/v1/fieldops/luminaire-frames', $payload)->assertForbidden();
        $this->asUser($unassignedTech)->postJson('/api/v1/fieldops/luminaire-frames', $payload)->assertUnprocessable();

        // Assigned tech can create frame with own client's terrain
        $frameId = (int) $this->asUser($assignedTech)
            ->postJson('/api/v1/fieldops/luminaire-frames', $payload)
            ->assertCreated()
            ->assertJsonPath('data.terrain_id', $a['terrainA']->id)
            ->json('data.id');

        // Assigned tech cannot attach Client B's terrain to Client A's frame
        $this->asUser($assignedTech)
            ->patchJson("/api/v1/fieldops/luminaire-frames/{$frameId}", [
                'terrain_id' => $b['terrainA']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['terrain_id']);

        // Assigned tech can set terrain_override_id on Client A luminaire, rejected on Client B terrain
        $lumId = (int) $this->asUser($assignedTech)
            ->postJson('/api/v1/fieldops/luminaires', [
                'luminaire_frame_id' => $frameId,
                'luminaire_type_id' => $type->id,
                'luminaire_subgroup_id' => $subgroup->id,
                'terrain_override_id' => $a['terrainA']->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.terrain_override_id', $a['terrainA']->id)
            ->json('data.id');

        $this->asUser($assignedTech)
            ->patchJson("/api/v1/fieldops/luminaires/{$lumId}", [
                'terrain_override_id' => $b['terrainA']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['terrain_override_id']);
    }
}

<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceRequestStatus;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminairePosition;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainOutline;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ComplexB6Test extends TestCase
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

        return $this->withToken($user->createToken('b6-test')->plainTextToken);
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
     *     terrain: Terrain,
     *     archivedTerrain: Terrain,
     *     structure: Structure,
     *     frame: LuminaireFrame,
     *     luminaire: Luminaire,
     *     board: ElectricalBoard,
     *     openRequest: FoMaintenanceRequest,
     *     closedRequest: FoMaintenanceRequest
     * }
     */
    private function seedComplexTopology(string $label = 'Alpha', array $complexOverrides = []): array
    {
        $client = FoClient::factory()->create(['name' => "{$label} Client"]);
        $complex = Complex::factory()->create(array_merge([
            'client_id' => $client->id,
            'name' => "{$label} Complex",
            'city' => 'Hasselt',
            'street' => 'Kempische Steenweg 1',
            'zipcode' => '3500',
            'lat' => 50.9307,
            'lng' => 5.3325,
            'zoom' => 17,
        ], $complexOverrides));

        $terrain = Terrain::factory()->create([
            'complex_id' => $complex->id,
            'lat' => 50.9310,
            'lng' => 5.3330,
        ]);

        TerrainOutline::query()->create([
            'terrain_id' => $terrain->id,
            'version' => 1,
            'lat' => 50.9310,
            'lng' => 5.3330,
            'length_m' => 105.0,
            'width_m' => 68.0,
            'rotation_deg' => 15.0,
            'visible_on_imagery' => true,
            'source' => 'imagery',
            'created_by_user_id' => $this->admin->id,
        ]);

        $archivedTerrain = Terrain::factory()->create([
            'complex_id' => $complex->id,
            'archived_at' => now()->subDay(),
        ]);

        $structure = Structure::factory()->create([
            'complex_id' => $complex->id,
            'height_cm' => 1500,
            'lat' => 50.9312,
            'lng' => 5.3332,
        ]);
        $structure->terrains()->attach([$terrain->id, $archivedTerrain->id]);

        $frame = LuminaireFrame::factory()->create([
            'terrain_id' => $terrain->id,
            'sort_order' => 1,
        ]);
        $frame->structures()->attach($structure->id);

        $position = LuminairePosition::query()->create([
            'luminaire_frame_id' => $frame->id,
            'terrain_id' => $terrain->id,
            'frame_position' => 1,
            'frame_x' => 0.25,
            'frame_y' => 0.75,
        ]);

        $luminaire = Luminaire::factory()->create([
            'luminaire_frame_id' => $frame->id,
            'luminaire_position_id' => $position->id,
            'active_position_id' => $position->id,
            'frame_position' => 1,
            'frame_x' => 0.25,
            'frame_y' => 0.75,
        ]);

        $board = ElectricalBoard::factory()->create([
            'lat' => 50.9308,
            'lng' => 5.3327,
        ]);
        $board->complexes()->attach($complex->id);
        $board->terrains()->attach([$terrain->id, $archivedTerrain->id]);
        $board->structures()->attach($structure->id);

        $maintenanceType = FoMaintenanceType::query()->firstOrCreate(
            ['code' => 'corrective'],
            ['name' => ['en' => 'Corrective', 'nl' => 'Correctief', 'fr' => 'Correctif', 'de' => 'Korrektiv']]
        );

        FoMaintenanceWorkOrder::factory()->create([
            'fo_maintenance_type_id' => $maintenanceType->id,
            'maintainable_type' => Luminaire::class,
            'maintainable_id' => $luminaire->id,
            'client_id' => $client->id,
            'status' => 'planned',
        ]);

        $openRequest = FoMaintenanceRequest::query()->create([
            'client_id' => $client->id,
            'reported_by_user_id' => $this->admin->id,
            'maintainable_type' => Luminaire::class,
            'maintainable_id' => $luminaire->id,
            'status' => MaintenanceRequestStatus::RECEIVED,
            'category' => 'lamp_out',
            'impact' => 'partial',
            'description' => 'Lamp flickering on pole P1.',
        ]);

        $closedRequest = FoMaintenanceRequest::query()->create([
            'client_id' => $client->id,
            'reported_by_user_id' => $this->admin->id,
            'maintainable_type' => ElectricalBoard::class,
            'maintainable_id' => $board->id,
            'status' => MaintenanceRequestStatus::CLOSED,
            'description' => 'Closed board check.',
        ]);

        return compact(
            'client',
            'complex',
            'terrain',
            'archivedTerrain',
            'structure',
            'frame',
            'luminaire',
            'board',
            'openRequest',
            'closedRequest',
        );
    }

    public function test_b6_migration_adds_country_code_and_location_confirmed_at_and_is_reversible(): void
    {
        $this->assertTrue(Schema::hasColumns('fo_complexes', ['country_code', 'location_confirmed_at']));

        $migration = require base_path('Modules/FieldOps/database/migrations/2026_12_17_041_add_country_code_and_location_confirmed_at_to_fo_complexes.php');
        $migration->down();

        $this->assertFalse(Schema::hasColumn('fo_complexes', 'country_code'));
        $this->assertFalse(Schema::hasColumn('fo_complexes', 'location_confirmed_at'));

        $migration->up();

        $this->assertTrue(Schema::hasColumns('fo_complexes', ['country_code', 'location_confirmed_at']));
    }

    public function test_complexes_map_returns_all_visible_complexes_with_counts_open_requests_and_fixed_query_budget(): void
    {
        $confirmedAt = now()->subHours(2)->startOfSecond();
        $first = $this->seedComplexTopology('Alpha', [
            'country_code' => 'BE',
            'location_confirmed_at' => $confirmedAt,
        ]);

        $unlocatedClient = FoClient::factory()->create(['name' => 'Beta Client']);
        $unlocated = Complex::factory()->create([
            'client_id' => $unlocatedClient->id,
            'name' => 'Beta Unlocated',
            'lat' => null,
            'lng' => null,
            'country_code' => null,
            'location_confirmed_at' => null,
        ]);

        // Warm Spatie permission cache & pre-issue token so auth cache setup is outside the log
        $this->admin->getAllPermissions();
        $token = $this->admin->createToken('b6-map-budget')->plainTextToken;
        $this->app['auth']->forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->withToken($token)
            ->getJson('/api/v1/fieldops/complexes/map')
            ->assertOk()
            ->assertJsonPath('success', true);
        $queriesWithTwo = count(DB::getQueryLog());
        DB::disableQueryLog();

        $byId = collect($response->json('data'))->keyBy('id');
        $this->assertCount(2, $byId);

        $alpha = $byId[$first['complex']->id];
        $this->assertSame('BE', $alpha['country_code']);
        $this->assertSame($confirmedAt->toIso8601String(), $alpha['location_confirmed_at']);
        $this->assertSame(1, $alpha['counts']['terrains']); // archived terrain excluded
        $this->assertSame(1, $alpha['counts']['structures']);
        $this->assertSame(1, $alpha['counts']['luminaires']);
        $this->assertSame(1, $alpha['counts']['open_work_orders']);
        $this->assertSame(1, $alpha['open_requests']); // closed request excluded

        $beta = $byId[$unlocated->id];
        $this->assertNull($beta['lat']);
        $this->assertNull($beta['lng']);
        $this->assertNull($beta['country_code']);
        $this->assertNull($beta['location_confirmed_at']);
        $this->assertSame(0, $beta['open_requests']);

        // Add 4 more complexes and verify query count does not grow linearly (O(1) queries)
        for ($i = 1; $i <= 4; $i++) {
            $this->seedComplexTopology("Extra{$i}");
        }

        $this->app['auth']->forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($token)
            ->getJson('/api/v1/fieldops/complexes/map')
            ->assertOk()
            ->assertJsonCount(6, 'data');
        $queriesWithSix = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(15, $queriesWithTwo);
        $this->assertLessThanOrEqual($queriesWithTwo, $queriesWithSix);
    }

    public function test_complex_detail_map_returns_full_topology_photo_counts_open_requests_and_fixed_query_budget(): void
    {
        Storage::fake('public');

        $t = $this->seedComplexTopology('Detail');

        // Attach photos to terrain, structure, luminaire, and electrical board
        foreach ([$t['terrain'], $t['structure'], $t['luminaire'], $t['board']] as $model) {
            $model->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection('photos');
        }
        $t['structure']->addMedia(UploadedFile::fake()->image('photo2.jpg'))->toMediaCollection('photos');

        $this->admin->getAllPermissions();
        $token = $this->admin->createToken('b6-detail-budget')->plainTextToken;
        $this->app['auth']->forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->withToken($token)
            ->getJson("/api/v1/fieldops/complexes/{$t['complex']->id}/map")
            ->assertOk()
            ->assertJsonPath('success', true);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(28, $queries);

        $data = $response->json('data');

        // Complex header
        $this->assertSame($t['complex']->id, $data['complex']['id']);
        $this->assertSame(1, $data['complex']['counts']['terrains']);
        $this->assertSame(1, $data['complex']['open_requests']);

        // Only active terrain returned, with current outline and photos_count
        $this->assertCount(1, $data['terrains']);
        $this->assertSame($t['terrain']->id, $data['terrains'][0]['id']);
        $this->assertSame(1, $data['terrains'][0]['outline']['version']);
        $this->assertSame(1, $data['terrains'][0]['photos_count']);

        // Structure with active terrain_ids, photos_count, frames, and luminaires
        $this->assertCount(1, $data['structures']);
        $structurePayload = $data['structures'][0];
        $this->assertSame($t['structure']->id, $structurePayload['id']);
        $this->assertSame($t['structure']->code, $structurePayload['code']);
        $this->assertSame(1500, $structurePayload['height_cm']);
        $this->assertSame([$t['terrain']->id], $structurePayload['terrain_ids']);
        $this->assertSame(2, $structurePayload['photos_count']);

        $this->assertCount(1, $structurePayload['frames']);
        $framePayload = $structurePayload['frames'][0];
        $this->assertSame($t['frame']->id, $framePayload['id']);
        $this->assertSame(0, $framePayload['photos_count']);

        $this->assertCount(1, $framePayload['luminaires']);
        $luminairePayload = $framePayload['luminaires'][0];
        $this->assertSame($t['luminaire']->id, $luminairePayload['id']);
        $this->assertSame($t['terrain']->id, $luminairePayload['terrain_id']);
        $this->assertSame($t['terrain']->id, $luminairePayload['terrain_override_id']);
        $this->assertTrue($luminairePayload['is_current']);
        $this->assertSame(1, $luminairePayload['photos_count']);

        // Electrical board with structure_ids, active terrain_ids, and photos_count
        $this->assertCount(1, $data['electrical_boards']);
        $this->assertSame($t['board']->id, $data['electrical_boards'][0]['id']);
        $this->assertSame([$t['structure']->id], $data['electrical_boards'][0]['structure_ids']);
        $this->assertSame([$t['terrain']->id], $data['electrical_boards'][0]['terrain_ids']);
        $this->assertSame(1, $data['electrical_boards'][0]['photos_count']);

        // Open requests only (closed excluded)
        $this->assertCount(1, $data['open_requests']);
        $this->assertSame($t['openRequest']->id, $data['open_requests'][0]['id']);
        $this->assertSame('received', $data['open_requests'][0]['status']);

        // Resolved stays open while rejected/duplicate/cancelled are excluded
        FoMaintenanceRequest::query()->create([
            'client_id' => $t['client']->id,
            'reported_by_user_id' => $this->admin->id,
            'maintainable_type' => ElectricalBoard::class,
            'maintainable_id' => $t['board']->id,
            'status' => MaintenanceRequestStatus::RESOLVED,
            'description' => 'Awaiting client confirmation.',
        ]);
        foreach ([MaintenanceRequestStatus::REJECTED, MaintenanceRequestStatus::DUPLICATE, MaintenanceRequestStatus::CANCELLED] as $terminal) {
            FoMaintenanceRequest::query()->create([
                'client_id' => $t['client']->id,
                'reported_by_user_id' => $this->admin->id,
                'maintainable_type' => ElectricalBoard::class,
                'maintainable_id' => $t['board']->id,
                'status' => $terminal,
                'description' => "Terminal {$terminal->value}.",
            ]);
        }

        $this->app['auth']->forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($token)
            ->getJson("/api/v1/fieldops/complexes/{$t['complex']->id}/map")
            ->assertOk()
            ->assertJsonPath('data.complex.open_requests', 2)
            ->assertJsonCount(2, 'data.open_requests');
        $queriesWithMoreRequests = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual($queries, $queriesWithMoreRequests);
    }

    public function test_complex_update_ignores_name_and_address_and_manages_location_confirmed_at(): void
    {
        $complex = Complex::factory()->create([
            'name' => 'CAFCA Official',
            'street' => 'CAFCA Street 1',
            'city' => 'Hasselt',
            'zipcode' => '3500',
            'lat' => 50.9000,
            'lng' => 5.3000,
            'zoom' => 16,
            'location_confirmed_at' => null,
        ]);

        // D3 + D7 PUT with unchanged coords: accepts name/address without error, ignores them, does NOT confirm
        $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/complexes/{$complex->id}", [
                'name' => 'Attempted Rename',
                'street' => 'Fake Street',
                'city' => 'Fake City',
                'zipcode' => '9999',
                'lat' => 50.9000,
                'lng' => 5.3000,
                'zoom' => 18,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'CAFCA Official')
            ->assertJsonPath('data.street', 'CAFCA Street 1')
            ->assertJsonPath('data.city', 'Hasselt')
            ->assertJsonPath('data.zipcode', '3500')
            ->assertJsonPath('data.zoom', 18)
            ->assertJsonPath('data.location_confirmed_at', null);

        // D7 PUT with CHANGED coords confirms location
        $putConfirmed = $this->asUser($this->admin)
            ->putJson("/api/v1/fieldops/complexes/{$complex->id}", [
                'name' => 'Still Ignored',
                'lat' => 50.9100,
                'lng' => 5.3100,
                'zoom' => 18,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'CAFCA Official');
        $this->assertNotNull($putConfirmed->json('data.location_confirmed_at'));

        // D7 PATCH with lat/lng confirms even when coordinates match current geocoded values
        $geocoded = Complex::factory()->create([
            'lat' => 50.8500,
            'lng' => 4.7000,
            'location_confirmed_at' => null,
        ]);

        // PATCH with only zoom does NOT confirm
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/complexes/{$geocoded->id}", ['zoom' => 19])
            ->assertOk()
            ->assertJsonPath('data.location_confirmed_at', null);

        // PATCH with same lat/lng DOES confirm
        $patchConfirmed = $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/complexes/{$geocoded->id}", [
                'lat' => 50.8500,
                'lng' => 4.7000,
            ])
            ->assertOk();
        $this->assertNotNull($patchConfirmed->json('data.location_confirmed_at'));

        // Validation 422 on out-of-range coordinates
        $this->asUser($this->admin)
            ->patchJson("/api/v1/fieldops/complexes/{$geocoded->id}", [
                'lat' => 95,
                'lng' => 200,
                'zoom' => 30,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lat', 'lng', 'zoom']);
    }

    public function test_paginated_list_endpoints_include_meta_without_breaking_data(): void
    {
        $this->seedComplexTopology('Meta');

        $endpoints = [
            '/api/v1/fieldops/clients',
            '/api/v1/fieldops/complexes',
            '/api/v1/fieldops/terrains',
            '/api/v1/fieldops/structures',
            '/api/v1/fieldops/luminaire-frames',
            '/api/v1/fieldops/electrical-boards',
            '/api/v1/fieldops/maintenance-requests',
        ];

        foreach ($endpoints as $endpoint) {
            $this->asUser($this->admin)
                ->getJson($endpoint)
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonStructure([
                    'success',
                    'data',
                    'meta' => ['current_page', 'last_page', 'per_page', 'total'],
                ])
                ->assertJsonPath('meta.current_page', 1)
                ->assertJsonPath('meta.per_page', 50);
        }
    }

    public function test_b6_role_permissions_and_client_isolation(): void
    {
        $a = $this->seedComplexTopology('ClientA');
        $b = $this->seedComplexTopology('ClientB');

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
        $clientUser->fieldOpsClients()->attach($a['client']->id, [
            'is_active' => true,
            'can_view' => true,
            'can_report' => true,
        ]);

        // Unauthenticated -> 401
        $this->asGuest()->getJson('/api/v1/fieldops/complexes/map')->assertUnauthorized();
        $this->asGuest()->getJson("/api/v1/fieldops/complexes/{$a['complex']->id}/map")->assertUnauthorized();
        $this->asGuest()->patchJson("/api/v1/fieldops/complexes/{$a['complex']->id}", ['lat' => 50.9, 'lng' => 5.3])->assertUnauthorized();

        // Viewer -> 200 on map reads, 403 on PATCH
        $this->asUser($viewer)->getJson('/api/v1/fieldops/complexes/map')->assertOk()->assertJsonCount(2, 'data');
        $this->asUser($viewer)->getJson("/api/v1/fieldops/complexes/{$a['complex']->id}/map")->assertOk();
        $this->asUser($viewer)->patchJson("/api/v1/fieldops/complexes/{$a['complex']->id}", ['lat' => 50.9, 'lng' => 5.3])->assertForbidden();

        // Client -> only own client on map, 403 on other client and PATCH
        $clientMap = $this->asUser($clientUser)->getJson('/api/v1/fieldops/complexes/map')->assertOk();
        $this->assertSame([$a['complex']->id], collect($clientMap->json('data'))->pluck('id')->all());
        $this->asUser($clientUser)->getJson("/api/v1/fieldops/complexes/{$a['complex']->id}/map")->assertOk();
        $this->asUser($clientUser)->getJson("/api/v1/fieldops/complexes/{$b['complex']->id}/map")->assertForbidden();
        $this->asUser($clientUser)->patchJson("/api/v1/fieldops/complexes/{$a['complex']->id}", ['lat' => 50.9, 'lng' => 5.3])->assertForbidden();

        // Assigned technician -> only Client A on map, 200 on A, 403 on B
        $techMap = $this->asUser($assignedTech)->getJson('/api/v1/fieldops/complexes/map')->assertOk();
        $this->assertSame([$a['complex']->id], collect($techMap->json('data'))->pluck('id')->all());
        $this->asUser($assignedTech)->getJson("/api/v1/fieldops/complexes/{$a['complex']->id}/map")->assertOk();
        $this->asUser($assignedTech)->patchJson("/api/v1/fieldops/complexes/{$a['complex']->id}", ['lat' => 50.95, 'lng' => 5.35])->assertOk();
        $this->asUser($assignedTech)->getJson("/api/v1/fieldops/complexes/{$b['complex']->id}/map")->assertForbidden();
        $this->asUser($assignedTech)->patchJson("/api/v1/fieldops/complexes/{$b['complex']->id}", ['lat' => 50.95, 'lng' => 5.35])->assertForbidden();

        // Unassigned technician -> empty map list, 403 on detail map
        $this->asUser($unassignedTech)->getJson('/api/v1/fieldops/complexes/map')->assertOk()->assertJsonPath('data', []);
        $this->asUser($unassignedTech)->getJson("/api/v1/fieldops/complexes/{$a['complex']->id}/map")->assertForbidden();

        // CLA-500: unassigned technician with an open work order on Client A can view its map
        // but must NOT see unrelated maintenance requests of that unassigned client (fail-closed).
        $woTech = User::factory()->create(['employee_id' => 'EMP-B6-WO']);
        $woTech->assignRole('technician');
        $maintenanceType = FoMaintenanceType::query()->firstOrCreate(
            ['code' => 'corrective'],
            ['name' => ['en' => 'Corrective', 'nl' => 'Correctief', 'fr' => 'Correctif', 'de' => 'Korrektiv']]
        );
        FoMaintenanceWorkOrder::factory()->create([
            'fo_maintenance_type_id' => $maintenanceType->id,
            'maintainable_type' => Luminaire::class,
            'maintainable_id' => $a['luminaire']->id,
            'client_id' => $a['client']->id,
            'assigned_employee_id' => 'EMP-B6-WO',
            'status' => 'planned',
        ]);

        $this->asUser($woTech)
            ->getJson("/api/v1/fieldops/complexes/{$a['complex']->id}/map")
            ->assertOk()
            ->assertJsonPath('data.complex.open_requests', 0)
            ->assertJsonPath('data.open_requests', []);
    }
}

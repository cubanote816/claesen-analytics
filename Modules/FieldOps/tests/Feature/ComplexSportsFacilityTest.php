<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Cafca\Models\Employee;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceRequestStatus;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainType;
use Modules\FieldOps\Services\ComplexRelationDeliverySyncService;
use Modules\FieldOps\Services\ComplexSportsFacilityService;
use Modules\Intelligence\Services\GeminiService;
use Modules\Performance\Models\Mirror\MirrorRelationDelivery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-906 (019 phase 1) — `fo_complexes.is_sports_facility`: a plain column that only the map list
 * and the detail map filter on (`GET /complexes` is NOT filtered: owner decision, S14.1/S15). Tenant scope, writes, idempotent retries and the
 * client portal never look at it.
 */
class ComplexSportsFacilityTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/fieldops';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));

        foreach (['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        Role::findOrCreate('super_admin', 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update']);
        Role::findOrCreate('admin', 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update']);
        Role::findOrCreate('project_manager', 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update']);
        Role::findOrCreate('viewer', 'web')->syncPermissions(['fieldops.view-all-clients']);
        Role::findOrCreate('technician', 'web')->syncPermissions(['fieldops.create', 'fieldops.update']);
        Role::findOrCreate('client', 'web')->syncPermissions([]);

        $this->admin = $this->userWithRole('admin');
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    private function asUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('cla-906')->plainTextToken);
    }

    private function service(): ComplexSportsFacilityService
    {
        return app(ComplexSportsFacilityService::class);
    }

    private function hide(Complex ...$complexes): void
    {
        $this->service()->setForComplexes(array_map(fn (Complex $c): int => $c->id, $complexes), false, $this->admin);
    }

    /** @return array{complex: Complex, terrain: Terrain, structure: Structure, luminaire: Luminaire, board: ElectricalBoard} */
    private function equipment(Complex $complex): array
    {
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $structure = Structure::factory()->create(['complex_id' => $complex->id]);
        $structure->terrains()->attach($terrain);
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structure);
        $luminaire = Luminaire::factory()->create(['luminaire_frame_id' => $frame->id]);
        $board = ElectricalBoard::factory()->create();
        $complex->electricalBoards()->attach($board);

        return compact('complex', 'terrain', 'structure', 'luminaire', 'board');
    }

    private function workOrder(Luminaire|ElectricalBoard $equipment, MaintenanceWorkOrderStatus $status, ?string $employeeId = null): FoMaintenanceWorkOrder
    {
        $type = FoMaintenanceType::query()->where('code', 'preventive')->first()
            ?? FoMaintenanceType::factory()->preventive()->create();

        return FoMaintenanceWorkOrder::factory()->create([
            'fo_maintenance_type_id' => $type->id,
            'maintainable_id' => $equipment->id,
            'maintainable_type' => $equipment::class,
            'status' => $status,
            'assigned_employee_id' => $employeeId,
        ]);
    }

    private function request(Luminaire|ElectricalBoard $equipment, MaintenanceRequestStatus $status, ?int $clientId = null): FoMaintenanceRequest
    {
        return FoMaintenanceRequest::query()->create([
            'client_id' => $clientId ?? FoClient::factory()->create()->id,
            'reported_by_user_id' => $this->admin->id,
            'maintainable_type' => $equipment::class,
            'maintainable_id' => $equipment->id,
            'status' => $status,
            'category' => 'lamp_out',
            'impact' => 'partial',
            'description' => 'CLA-906',
        ]);
    }

    // ---------------------------------------------------------------- schema / model

    public function test_migration_adds_the_columns_with_a_visible_default_and_is_reversible(): void
    {
        $columns = ['is_sports_facility', 'sports_facility_decided_by_user_id', 'sports_facility_decided_at'];
        $this->assertTrue(Schema::hasColumns('fo_complexes', $columns));

        $complex = Complex::factory()->create();
        $row = DB::table('fo_complexes')->where('id', $complex->id)->first();
        $this->assertSame(1, (int) $row->is_sports_facility);
        $this->assertNull($row->sports_facility_decided_by_user_id);
        $this->assertNull($row->sports_facility_decided_at);
        $this->assertTrue($complex->fresh()->is_sports_facility);

        $migration = require base_path('Modules/FieldOps/database/migrations/2026_12_30_044_add_is_sports_facility_to_fo_complexes.php');
        $migration->down();
        foreach ($columns as $column) {
            $this->assertFalse(Schema::hasColumn('fo_complexes', $column), "{$column} must be dropped");
        }

        $migration->up();
        $this->assertTrue(Schema::hasColumns('fo_complexes', $columns));
    }

    public function test_deleting_the_deciding_user_keeps_the_complex_and_clears_the_reference(): void
    {
        $complex = Complex::factory()->create();
        $decider = $this->userWithRole('admin');
        $this->service()->setForComplexes([$complex->id], false, $decider);

        $this->assertSame($decider->id, $complex->fresh()->sports_facility_decided_by_user_id);

        $decider->delete();

        $fresh = $complex->fresh();
        $this->assertNotNull($fresh);
        $this->assertNull($fresh->sports_facility_decided_by_user_id);
        $this->assertFalse($fresh->is_sports_facility);
    }

    // ---------------------------------------------------------------- service

    public function test_set_for_complexes_records_who_and_when_and_touches_only_the_given_ids(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();
        $untouched = Complex::factory()->create();
        $versionBefore = (int) $a->fresh()->version;

        $this->travelTo(now()->startOfSecond());
        $updated = $this->service()->setForComplexes([$a->id, $b->id], false, $this->admin);

        $this->assertSame(2, $updated);
        foreach ([$a, $b] as $complex) {
            $fresh = $complex->fresh();
            $this->assertFalse($fresh->is_sports_facility);
            $this->assertSame($this->admin->id, $fresh->sports_facility_decided_by_user_id);
            $this->assertEquals(now(), $fresh->sports_facility_decided_at);
        }
        $this->assertTrue($untouched->fresh()->is_sports_facility);
        $this->assertNull($untouched->fresh()->sports_facility_decided_by_user_id);
        // Hiding must not invalidate the offline changes a technician has pending (expected_version).
        $this->assertSame($versionBefore, (int) $a->fresh()->version);

        $other = $this->userWithRole('super_admin');
        $this->service()->setForComplexes([$a->id], true, $other);
        $this->assertTrue($a->fresh()->is_sports_facility);
        $this->assertSame($other->id, $a->fresh()->sports_facility_decided_by_user_id);
        $this->assertFalse($b->fresh()->is_sports_facility);
    }

    public function test_set_for_complexes_is_all_or_nothing_and_accepts_an_empty_list(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();

        $this->assertSame(0, $this->service()->setForComplexes([], false, $this->admin));

        // The decider is written to a FK column: an unsaved user makes the statement fail.
        $ghost = new User;
        $ghost->id = 999999;
        try {
            $this->service()->setForComplexes([$a->id, $b->id], false, $ghost);
            $this->fail('A write that violates the FK must not be swallowed.');
        } catch (\Illuminate\Database\QueryException) {
            // expected
        }

        $this->assertTrue($a->fresh()->is_sports_facility);
        $this->assertTrue($b->fresh()->is_sports_facility);
        $this->assertNull($a->fresh()->sports_facility_decided_at);
    }

    public function test_impact_for_counts_equipment_open_requests_and_open_work_orders_per_complex(): void
    {
        $busy = Complex::factory()->create();
        $empty = Complex::factory()->create();
        $e = $this->equipment($busy);
        $secondTerrain = Terrain::factory()->create(['complex_id' => $busy->id]);
        Terrain::factory()->create(['complex_id' => $busy->id, 'archived_at' => now()]); // archived: not counted
        $secondStructure = Structure::factory()->create(['complex_id' => $busy->id]);
        $secondStructure->terrains()->attach($secondTerrain);
        $e['terrain']->electricalBoards()->attach($e['board']); // same board through a second path: counts once

        $this->request($e['luminaire'], MaintenanceRequestStatus::RECEIVED);
        $this->request($e['board'], MaintenanceRequestStatus::RECEIVED);
        $this->request($e['board'], MaintenanceRequestStatus::CLOSED);

        $this->workOrder($e['luminaire'], MaintenanceWorkOrderStatus::PLANNED);
        $this->workOrder($e['board'], MaintenanceWorkOrderStatus::IN_PROGRESS, 'SOMEONE-ELSE'); // assigned to anybody: counts
        $this->workOrder($e['luminaire'], MaintenanceWorkOrderStatus::COMPLETED);
        $this->workOrder($e['board'], MaintenanceWorkOrderStatus::CANCELLED);

        $impact = $this->service()->impactFor([$busy->id, $empty->id]);

        $this->assertSame([
            'terrains' => 2,
            'structures' => 2,
            'electrical_boards' => 1,
            'open_requests' => 2,
            'open_work_orders' => 2,
        ], $impact[$busy->id]);
        $this->assertSame([
            'terrains' => 0,
            'structures' => 0,
            'electrical_boards' => 0,
            'open_requests' => 0,
            'open_work_orders' => 0,
        ], $impact[$empty->id]);
        $this->assertSame([], $this->service()->impactFor([]));
    }

    // ---------------------------------------------------------------- map list

    public function test_every_complex_is_visible_by_default_in_map_list_complex_list_and_detail(): void
    {
        $complexes = Complex::factory()->count(3)->create();

        $map = $this->asUser($this->admin)->getJson(self::BASE.'/complexes/map')->assertOk();
        $this->assertEqualsCanonicalizing($complexes->pluck('id')->all(), collect($map->json('data'))->pluck('id')->all());

        $list = $this->asUser($this->admin)->getJson(self::BASE.'/complexes')->assertOk();
        $this->assertEqualsCanonicalizing($complexes->pluck('id')->all(), collect($list->json('data'))->pluck('id')->all());

        $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$complexes[0]->id}/map")->assertOk();
        $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$complexes[0]->id}")
            ->assertOk()
            ->assertJsonPath('data.is_sports_facility', true);
    }

    public function test_hidden_complex_leaves_the_map_but_stays_in_the_complex_list_with_its_flag_and_the_map_gets_it_back_when_unhidden(): void
    {
        $client = FoClient::factory()->create();
        $visible = Complex::factory()->create(['name' => 'Sporthal Visible']);
        $hidden = Complex::factory()->create(['name' => 'Sporthal Hidden', 'client_id' => $client->id]);

        $this->hide($hidden);

        $map = $this->asUser($this->admin)->getJson(self::BASE.'/complexes/map')->assertOk();
        $this->assertSame([$visible->id], collect($map->json('data'))->pluck('id')->all());

        // GET /complexes is NOT filtered (owner, S14.1/S15): hidden complexes stay, with the flag exposed.
        $list = $this->asUser($this->admin)->getJson(self::BASE.'/complexes')->assertOk();
        $this->assertEqualsCanonicalizing([$visible->id, $hidden->id], collect($list->json('data'))->pluck('id')->all());
        $this->assertSame(2, $list->json('meta.total'));
        $rows = collect($list->json('data'))->keyBy('id');
        $this->assertTrue($rows[$visible->id]['is_sports_facility']);
        $this->assertFalse($rows[$hidden->id]['is_sports_facility']);

        $search = $this->asUser($this->admin)->getJson(self::BASE.'/complexes?search=Sporthal')->assertOk();
        $this->assertEqualsCanonicalizing([$visible->id, $hidden->id], collect($search->json('data'))->pluck('id')->all());
        $byClient = $this->asUser($this->admin)->getJson(self::BASE.'/complexes?client_id='.$client->id)->assertOk();
        $this->assertSame([$hidden->id], collect($byClient->json('data'))->pluck('id')->all());

        $this->service()->setForComplexes([$hidden->id], true, $this->admin);

        $map = $this->asUser($this->admin)->getJson(self::BASE.'/complexes/map')->assertOk();
        $this->assertEqualsCanonicalizing([$visible->id, $hidden->id], collect($map->json('data'))->pluck('id')->all());
        $list = $this->asUser($this->admin)->getJson(self::BASE.'/complexes')->assertOk();
        $this->assertEqualsCanonicalizing([$visible->id, $hidden->id], collect($list->json('data'))->pluck('id')->all());
        $this->assertTrue(collect($list->json('data'))->keyBy('id')[$hidden->id]['is_sports_facility']);
    }

    public function test_hidden_complex_is_left_out_of_a_scoped_technicians_map_but_not_of_the_list(): void
    {
        $client = FoClient::factory()->create();
        $visible = Complex::factory()->create(['client_id' => $client->id]);
        $hidden = Complex::factory()->create(['client_id' => $client->id]);
        $tech = $this->userWithRole('technician');
        $tech->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => false, 'can_manage_contacts' => false]);

        $this->hide($hidden);

        $map = $this->asUser($tech)->getJson(self::BASE.'/complexes/map')->assertOk();
        $this->assertSame([$visible->id], collect($map->json('data'))->pluck('id')->all());
        $list = $this->asUser($tech)->getJson(self::BASE.'/complexes')->assertOk();
        $this->assertEqualsCanonicalizing([$visible->id, $hidden->id], collect($list->json('data'))->pluck('id')->all());
    }

    // ---------------------------------------------------------------- detail map / show

    public function test_detail_map_answers_404_for_a_hidden_complex_for_every_role_and_200_once_unhidden(): void
    {
        $client = FoClient::factory()->create();
        $complex = Complex::factory()->create(['client_id' => $client->id]);
        $missing = $this->asUser($this->admin)->getJson(self::BASE.'/complexes/999999/map')->assertNotFound();
        // Debug traces differ between requests; the message (minus the id) is what the caller sees.
        $sameAsMissing = fn ($response): bool => preg_replace('/\d+/', '#', (string) $response->json('message'))
            === preg_replace('/\d+/', '#', (string) $missing->json('message'));

        $tech = $this->userWithRole('technician');
        $tech->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => false, 'can_manage_contacts' => false]);
        $users = [
            'super_admin' => $this->userWithRole('super_admin'),
            'admin' => $this->admin,
            'project_manager' => $this->userWithRole('project_manager'),
            'viewer' => $this->userWithRole('viewer'),
            'technician' => $tech,
        ];

        $this->hide($complex);

        foreach ($users as $role => $user) {
            $response = $this->asUser($user)->getJson(self::BASE."/complexes/{$complex->id}/map");
            $this->assertSame(404, $response->getStatusCode(), "{$role} must get 404 for a hidden complex");
            $this->assertTrue($sameAsMissing($response), "{$role}: same answer as a complex that does not exist");
        }

        $this->service()->setForComplexes([$complex->id], true, $this->admin);

        foreach ($users as $role => $user) {
            $this->assertSame(200, $this->asUser($user)->getJson(self::BASE."/complexes/{$complex->id}/map")->getStatusCode(), $role);
        }
    }

    public function test_technician_with_an_open_work_order_on_a_hidden_complex_gets_404_on_the_map_but_keeps_the_work_order(): void
    {
        $employee = Employee::create(['id' => 'FIELD-906', 'name' => 'Tech 906', 'fl_active' => true]);
        $tech = $this->userWithRole('technician', ['employee_id' => $employee->id]);
        $complex = Complex::factory()->create(['client_id' => FoClient::factory()->create()->id]);
        $e = $this->equipment($complex);
        $order = $this->workOrder($e['luminaire'], MaintenanceWorkOrderStatus::ASSIGNED, $employee->id);

        // Before hiding, the order opens the map of a complex the technician has no client for.
        $this->asUser($tech)->getJson(self::BASE."/complexes/{$complex->id}/map")->assertOk();

        $this->hide($complex);

        $this->asUser($tech)->getJson(self::BASE."/complexes/{$complex->id}/map")->assertNotFound();
        $assigned = $this->asUser($tech)->getJson(self::BASE.'/maintenance-work-orders/assigned')->assertOk();
        $this->assertContains($order->id, collect($assigned->json('data'))->pluck('id')->all());
        $this->asUser($tech)->getJson(self::BASE."/maintenance-work-orders/{$order->id}")->assertOk();
    }

    public function test_get_complex_detail_stays_200_for_a_hidden_complex_and_exposes_the_flag(): void
    {
        $complex = Complex::factory()->create();
        $this->hide($complex);

        $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$complex->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $complex->id)
            ->assertJsonPath('data.is_sports_facility', false);
    }

    // ---------------------------------------------------------------- not writable through the API

    public function test_patch_and_put_with_the_flag_are_ignored(): void
    {
        $complex = Complex::factory()->create(['lat' => 50.9, 'lng' => 5.3]);

        $this->asUser($this->admin)->patchJson(self::BASE."/complexes/{$complex->id}", ['is_sports_facility' => false, 'zoom' => 15])
            ->assertOk()
            ->assertJsonPath('data.is_sports_facility', true)
            ->assertJsonPath('data.zoom', 15);
        $this->asUser($this->admin)->putJson(self::BASE."/complexes/{$complex->id}", [
            'is_sports_facility' => false,
            'sports_facility_decided_by_user_id' => $this->admin->id,
            'sports_facility_decided_at' => now()->toIso8601String(),
        ])->assertOk()->assertJsonPath('data.is_sports_facility', true);

        $fresh = $complex->fresh();
        $this->assertTrue($fresh->is_sports_facility);
        $this->assertNull($fresh->sports_facility_decided_by_user_id);
        $this->assertNull($fresh->sports_facility_decided_at);

        // …and it cannot be used to bring a hidden complex back either.
        $this->hide($complex);
        $this->asUser($this->admin)->patchJson(self::BASE."/complexes/{$complex->id}", ['is_sports_facility' => true])->assertOk();
        $this->assertFalse($complex->fresh()->is_sports_facility);
    }

    // ---------------------------------------------------------------- nightly sync

    public function test_nightly_sync_keeps_a_manual_decision_and_new_complexes_default_to_visible(): void
    {
        config(['services.google_geocoding.key' => 'test-geocoding-key']);
        Http::fake(['maps.googleapis.com/*' => Http::response([
            'status' => 'OK',
            'results' => [['geometry' => ['location' => ['lat' => 50.9, 'lng' => 5.5]]]],
        ])]);

        $client = FoClient::factory()->create(['relation_id' => 906]);
        $hidden = Complex::factory()->create(['client_id' => $client->id, 'relation_id' => 906, 'delivery_seq_nr' => 1, 'name' => 'Old name']);
        $this->hide($hidden);
        $decidedAt = $hidden->fresh()->sports_facility_decided_at;

        foreach ([1 => 'Renamed by CAFCA', 2 => 'Brand new'] as $seq => $name) {
            MirrorRelationDelivery::create([
                'relation_id' => 906, 'seq_nr' => $seq, 'name' => $name,
                'street' => 'Straat 1', 'city' => 'Alken', 'zipcode' => 'BE3570', 'fl_active' => true,
            ]);
        }

        $this->assertSame(2, app(ComplexRelationDeliverySyncService::class)->sync());

        $kept = $hidden->fresh();
        $this->assertSame('Renamed by CAFCA', $kept->name);
        $this->assertFalse($kept->is_sports_facility);
        $this->assertSame($this->admin->id, $kept->sports_facility_decided_by_user_id);
        $this->assertEquals($decidedAt, $kept->sports_facility_decided_at);

        $new = Complex::query()->where('relation_id', 906)->where('delivery_seq_nr', 2)->firstOrFail();
        $this->assertTrue($new->is_sports_facility);
        $this->assertNull($new->sports_facility_decided_by_user_id);

        // A soft-deleted, hidden complex that the sync restores stays hidden as well.
        $hidden->delete();
        app(ComplexRelationDeliverySyncService::class)->sync();
        $this->assertFalse($hidden->fresh()->is_sports_facility);
    }

    // ---------------------------------------------------------------- offline writes / portal

    public function test_offline_writes_on_a_hidden_complex_are_saved_not_rejected(): void
    {
        $complex = Complex::factory()->create(['client_id' => FoClient::factory()->create()->id]);
        $terrainType = TerrainType::factory()->create();
        $structure = Structure::factory()->create(['complex_id' => $complex->id, 'height_cm' => 1200]);
        $versionBeforeHiding = (int) $structure->fresh()->version;
        $complexVersion = (int) $complex->fresh()->version;

        $this->hide($complex);

        $payload = [
            'complex_id' => $complex->id,
            'terrain_type_id' => $terrainType->id,
            'name' => ['nl' => 'Offline veld'],
            'client_uuid' => (string) Str::uuid(),
        ];
        $created = $this->asUser($this->admin)->postJson(self::BASE.'/terrains', $payload)->assertCreated();
        $retry = $this->asUser($this->admin)->postJson(self::BASE.'/terrains', $payload)->assertOk();
        $this->assertSame($created->json('data.id'), $retry->json('data.id'));
        $this->assertSame(1, Terrain::query()->where('client_uuid', $payload['client_uuid'])->count());

        $this->asUser($this->admin)
            ->patchJson(self::BASE."/structures/{$structure->id}", ['height_cm' => 1500, 'expected_version' => $versionBeforeHiding])
            ->assertOk()
            ->assertJsonPath('data.height_cm', 1500);

        // The complex's own version is untouched by hiding, so a pending PATCH with expected_version still applies.
        $this->asUser($this->admin)
            ->patchJson(self::BASE."/complexes/{$complex->id}", ['lat' => 50.93, 'lng' => 5.33, 'expected_version' => $complexVersion])
            ->assertOk();
        $this->assertFalse($complex->fresh()->is_sports_facility);
    }

    public function test_client_portal_still_lists_a_hidden_complex(): void
    {
        $client = FoClient::factory()->create();
        $complex = Complex::factory()->create(['client_id' => $client->id]);
        $portalUser = $this->userWithRole('client');
        $portalUser->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        $this->hide($complex);

        $this->asUser($portalUser)->getJson(self::BASE.'/client-portal/infrastructure')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $complex->id);
    }

    // ---------------------------------------------------------------- query budget

    public function test_map_query_count_does_not_change_with_hidden_complexes_or_more_rows(): void
    {
        // Sanctum updates last_used_at only when the clock crosses a second
        // between the two measured requests: freeze it (same fix as CLA-897).
        $this->freezeTime();
        Complex::factory()->count(2)->create();
        $this->hide(Complex::factory()->create());
        $this->admin->getAllPermissions();
        $token = $this->admin->createToken('cla-906-budget')->plainTextToken;

        $few = $this->countMapQueries($token, 2);

        Complex::factory()->count(30)->create();
        $this->hide(...Complex::factory()->count(10)->create()->all());
        $many = $this->countMapQueries($token, 32);

        $this->assertSame($few, $many);
    }

    private function countMapQueries(string $token, int $expectedRows): int
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(self::BASE.'/complexes/map')->assertOk(); // warm-up

        $this->app['auth']->forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($token)->getJson(self::BASE.'/complexes/map')->assertOk()->assertJsonCount($expectedRows, 'data');
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    // ---------------------------------------------------------------- previous behaviour for visible complexes

    public function test_visible_complex_keeps_its_previous_behaviour_on_every_touched_endpoint(): void
    {
        $client = FoClient::factory()->create(['name' => 'Previous Client']);
        $complex = Complex::factory()->create(['client_id' => $client->id, 'name' => 'Previous Complex', 'city' => 'Hasselt']);
        $this->equipment($complex);

        // GET /complexes/map: same keys as before, no flag in the pin payload.
        $item = collect($this->asUser($this->admin)->getJson(self::BASE.'/complexes/map')->assertOk()->json('data'))->firstWhere('id', $complex->id);
        $this->assertSame(
            ['id', 'version', 'name', 'city', 'country_code', 'lat', 'lng', 'location_confirmed_at', 'counts', 'open_requests', 'client'],
            array_keys($item),
        );
        $this->assertSame(1, $item['counts']['terrains']);

        // GET /complexes/{id}/map: same sections, 200.
        $detail = $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$complex->id}/map")->assertOk();
        $this->assertSame(['complex', 'terrains', 'structures', 'electrical_boards', 'open_requests'], array_keys($detail->json('data')));
        $this->assertSame('Previous Client', $detail->json('data.complex.client.name'));

        // GET /complexes: search, client filter, counts and pagination meta.
        $list = $this->asUser($this->admin)->getJson(self::BASE.'/complexes?search=Previous&client_id='.$client->id)->assertOk();
        $this->assertSame([$complex->id], collect($list->json('data'))->pluck('id')->all());
        $this->assertSame(1, $list->json('data.0.counts.terrains'));
        $this->assertSame(1, $list->json('meta.total'));

        // GET /complexes/{id}: still the same resource (plus the additive flag).
        $show = $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$complex->id}")->assertOk();
        $this->assertSame('Previous Complex', $show->json('data.name'));
        $this->assertSame('Previous Client', $show->json('data.client.name'));

        // PATCH /complexes/{id}: still stores lat/lng/zoom and bumps the version.
        $this->asUser($this->admin)->patchJson(self::BASE."/complexes/{$complex->id}", ['zoom' => 18, 'expected_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.zoom', 18)
            ->assertJsonPath('data.version', 2);
    }
}

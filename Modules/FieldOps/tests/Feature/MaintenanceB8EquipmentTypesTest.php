<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Cafca\Models\Employee;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Filament\Resources\MaintenanceWorkOrders\Pages\ViewMaintenanceWorkOrder;
use Modules\FieldOps\Filament\Resources\StructureResource;
use Modules\FieldOps\Filament\Resources\TerrainResource;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenancePlan;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\MaintenanceWorkOrderService;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\TextGeneration\TextGenerationResult;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-866 (B8a) — maintenance requests and work orders accept Structure and Terrain
 * as equipment, with aliases, while the stored/returned type stays the full class name.
 */
class MaintenanceB8EquipmentTypesTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.disks.local.root' => sys_get_temp_dir().'/cla866-media-'.Str::uuid()]);
        Notification::fake();
        foreach (['client', 'admin', 'super_admin', 'project_manager', 'technician', 'viewer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->mock(GeminiService::class, function ($mock): void {
            $mock->shouldReceive('translateAndDetect')->byDefault()->andReturn([
                'translations' => [],
                'detected_locale' => 'nl',
            ]);
        });
        $this->mock(TextGenerationManager::class, function ($mock): void {
            $mock->shouldReceive('generate')->byDefault()->andReturn(new TextGenerationResult(
                text: '{}',
                json: null,
                provider: 'gemini',
                model: 'gemini-2.5-flash',
                inputTokens: null,
                outputTokens: null,
                durationMs: 0,
            ));
        });
    }

    // ── requests: structure and terrain ──────────────────────────────────────

    public function test_client_reports_a_structure_by_alias_and_by_class_name(): void
    {
        $a = $this->topology('Client A');
        [, $token] = $this->clientUser($a['client']);

        foreach (['structure', Structure::class] as $type) {
            $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload($type, $a['structure']->id))
                ->assertCreated()
                ->assertJsonPath('data.maintainable_type', Structure::class)
                ->assertJsonPath('data.maintainable_id', $a['structure']->id)
                ->assertJsonPath('data.installation_snapshot.kind', 'structure')
                ->assertJsonPath('data.installation_snapshot.code', $a['structure']->code)
                ->assertJsonPath('data.installation_snapshot.complex_id', $a['complex']->id)
                ->assertJsonPath('data.installation_snapshot.terrain_ids', [$a['terrain']->id])
                ->assertJsonPath('data.installation_snapshot.height_cm', 1200)
                ->assertJsonPath('data.installation_snapshot.lat', 51.1)
                ->assertJsonPath('data.installation_snapshot.lng', 4.2);
        }

        $this->assertDatabaseCount('fo_maintenance_requests', 2);
        self::assertSame(
            [Structure::class],
            FoMaintenanceRequest::query()->pluck('maintainable_type')->unique()->values()->all(),
        );
        self::assertSame(
            [$a['client']->id],
            FoMaintenanceRequest::query()->pluck('client_id')->unique()->values()->all(),
        );
    }

    public function test_client_reports_a_terrain_by_alias_and_by_class_name(): void
    {
        $a = $this->topology('Client A');
        [, $token] = $this->clientUser($a['client']);

        foreach (['terrain', Terrain::class] as $type) {
            $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload($type, $a['terrain']->id))
                ->assertCreated()
                ->assertJsonPath('data.maintainable_type', Terrain::class)
                ->assertJsonPath('data.maintainable_id', $a['terrain']->id)
                ->assertJsonPath('data.installation_snapshot.kind', 'terrain')
                ->assertJsonPath('data.installation_snapshot.terrain_type_id', $a['terrain']->terrain_type_id)
                ->assertJsonPath('data.installation_snapshot.complex_id', $a['complex']->id)
                ->assertJsonPath('data.installation_snapshot.lat', 51.3)
                ->assertJsonPath('data.installation_snapshot.lng', 4.4)
                ->assertJsonPath('data.installation_snapshot.name', $a['terrain']->getTranslation('name', app()->getLocale(), false));
        }

        self::assertSame(
            [Terrain::class],
            FoMaintenanceRequest::query()->pluck('maintainable_type')->unique()->values()->all(),
        );
    }

    public function test_a_structure_without_complex_is_owned_through_its_terrains(): void
    {
        $a = $this->topology('Client A');
        [, $token] = $this->clientUser($a['client']);
        $legacy = Structure::factory()->create(['complex_id' => null]);
        $legacy->terrains()->attach($a['terrain']);

        $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload('structure', $legacy->id))
            ->assertCreated()
            ->assertJsonPath('data.installation_snapshot.kind', 'structure')
            ->assertJsonPath('data.installation_snapshot.complex_id', null)
            ->assertJsonPath('data.installation_snapshot.terrain_ids', [$a['terrain']->id]);

        $this->assertDatabaseHas('fo_maintenance_requests', [
            'maintainable_type' => Structure::class,
            'maintainable_id' => $legacy->id,
            'client_id' => $a['client']->id,
        ]);
    }

    public function test_unknown_maintainable_type_is_rejected_with_422_on_the_type(): void
    {
        $a = $this->topology('Client A');
        [, $token] = $this->clientUser($a['client']);

        foreach (['pole', 'Structure', 'complex', Complex::class, 'Modules\\FieldOps\\Models\\Unknown'] as $type) {
            $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload($type, $a['structure']->id))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('maintainable_type');
        }

        $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests/intake/suggest', [
            'maintainable_type' => 'pole',
            'maintainable_id' => $a['structure']->id,
            'description' => 'The pole is leaning.',
        ])->assertUnprocessable()->assertJsonValidationErrors('maintainable_type');

        $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests', [
            'maintainable_id' => $a['structure']->id,
            'description' => 'No type given.',
        ])->assertUnprocessable()->assertJsonValidationErrors('maintainable_type');

        $this->assertDatabaseCount('fo_maintenance_requests', 0);
    }

    public function test_intake_suggestion_accepts_structure_and_terrain_aliases(): void
    {
        $a = $this->topology('Client A');
        [, $token] = $this->clientUser($a['client']);

        $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests/intake/suggest', [
            'maintainable_type' => 'structure',
            'maintainable_id' => $a['structure']->id,
            'description' => 'The pole is leaning.',
        ])->assertOk();

        $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests/intake/suggest', [
            'maintainable_type' => Terrain::class,
            'maintainable_id' => $a['terrain']->id,
            'description' => 'The pitch is flooded.',
        ])->assertOk();
    }

    public function test_request_creation_requires_authentication(): void
    {
        $a = $this->topology('Client A');

        $this->guest()->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload('structure', $a['structure']->id))
            ->assertUnauthorized();
        $this->guest()->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload('terrain', $a['terrain']->id))
            ->assertUnauthorized();
    }

    public function test_client_cannot_report_a_foreign_structure_or_terrain(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');
        [$user, $token] = $this->clientUser($a['client']);

        $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload('structure', $b['structure']->id))
            ->assertForbidden();
        $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload(Terrain::class, $b['terrain']->id))
            ->assertForbidden();
        $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests/intake/suggest', [
            'maintainable_type' => 'terrain',
            'maintainable_id' => $b['terrain']->id,
            'description' => 'The pitch is flooded.',
        ])->assertForbidden();

        // Own equipment still needs can_report.
        $user->fieldOpsClients()->updateExistingPivot($a['client']->id, ['can_report' => false]);
        $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload('terrain', $a['terrain']->id))
            ->assertForbidden();

        $this->assertDatabaseCount('fo_maintenance_requests', 0);
    }

    public function test_request_on_an_archived_terrain_is_rejected_with_422(): void
    {
        $a = $this->topology('Client A');
        [, $token] = $this->clientUser($a['client']);
        $this->archive($a['terrain']);

        $response = $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload('terrain', $a['terrain']->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('maintainable_id');

        $this->assertArchivedMessage($response->json('errors.maintainable_id.0'));
        $this->assertDatabaseCount('fo_maintenance_requests', 0);
    }

    public function test_foreign_client_gets_403_before_the_archived_check_on_an_archived_terrain(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');
        [, $token] = $this->clientUser($a['client']);
        $this->archive($b['terrain']);

        $this->api($token)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload('terrain', $b['terrain']->id))
            ->assertForbidden();
    }

    // ── work orders: structure and terrain ───────────────────────────────────

    public function test_admin_and_project_manager_create_work_orders_on_a_structure(): void
    {
        $a = $this->topology('Client A');

        foreach (['admin', 'project_manager'] as $role) {
            $token = $this->token($this->backoffice($role));

            $response = $this->api($token)
                ->postJson("/api/v1/fieldops/structures/{$a['structure']->id}/maintenance-work-orders", $this->orderPayload())
                ->assertCreated()
                ->assertJsonPath('data.maintainable_type', Structure::class)
                ->assertJsonPath('data.maintainable_id', $a['structure']->id)
                ->assertJsonPath('data.equipment.kind', 'structure')
                ->assertJsonPath('data.equipment.id', (string) $a['structure']->id)
                ->assertJsonPath('data.equipment.label', $a['structure']->code)
                ->assertJsonPath('data.equipment.site_label', $a['complex']->name)
                ->assertJsonPath('data.equipment.structure_id', $a['structure']->id)
                ->assertJsonPath('data.equipment.terrain_id', $a['terrain']->id)
                ->assertJsonPath('data.equipment.complex_id', $a['complex']->id)
                ->assertJsonPath('data.equipment.lat', 51.1)
                ->assertJsonPath('data.equipment.lng', 4.2)
                ->assertJsonPath('data.client.id', $a['client']->id);

            $this->assertDatabaseHas('fo_maintenance_work_orders', [
                'id' => $response->json('data.id'),
                'maintainable_type' => Structure::class,
                'maintainable_id' => $a['structure']->id,
                'client_id' => $a['client']->id,
                'luminaire_position_id' => null,
            ]);
        }
    }

    public function test_admin_and_project_manager_create_work_orders_on_a_terrain(): void
    {
        $a = $this->topology('Client A');

        foreach (['admin', 'project_manager'] as $role) {
            $token = $this->token($this->backoffice($role));

            $response = $this->api($token)
                ->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/maintenance-work-orders", $this->orderPayload())
                ->assertCreated()
                ->assertJsonPath('data.maintainable_type', Terrain::class)
                ->assertJsonPath('data.maintainable_id', $a['terrain']->id)
                ->assertJsonPath('data.equipment.kind', 'terrain')
                ->assertJsonPath('data.equipment.id', (string) $a['terrain']->id)
                ->assertJsonPath('data.equipment.label', $a['terrain']->getTranslation('name', app()->getLocale(), false))
                ->assertJsonPath('data.equipment.site_label', $a['complex']->name)
                ->assertJsonPath('data.equipment.structure_id', null)
                ->assertJsonPath('data.equipment.terrain_id', $a['terrain']->id)
                ->assertJsonPath('data.equipment.complex_id', $a['complex']->id)
                ->assertJsonPath('data.equipment.lat', 51.3)
                ->assertJsonPath('data.equipment.lng', 4.4)
                ->assertJsonPath('data.client.id', $a['client']->id);

            $this->assertDatabaseHas('fo_maintenance_work_orders', [
                'id' => $response->json('data.id'),
                'maintainable_type' => Terrain::class,
                'maintainable_id' => $a['terrain']->id,
                'client_id' => $a['client']->id,
            ]);
        }
    }

    public function test_work_order_creation_on_structure_and_terrain_enforces_roles_and_authentication(): void
    {
        $a = $this->topology('Client A');
        $urls = [
            "/api/v1/fieldops/structures/{$a['structure']->id}/maintenance-work-orders",
            "/api/v1/fieldops/terrains/{$a['terrain']->id}/maintenance-work-orders",
        ];

        $employee = Employee::create(['id' => 'B8-TECH-'.++$this->seq, 'name' => 'Technician', 'fl_active' => true]);
        $technician = UserFactory::new()->create(['employee_id' => $employee->id]);
        $technician->assignRole('technician');
        $viewer = $this->backoffice('viewer');
        [, $clientToken] = $this->clientUser($a['client']);

        foreach ($urls as $url) {
            $this->guest()->postJson($url, $this->orderPayload())->assertUnauthorized();
            $this->api($this->token($technician))->postJson($url, $this->orderPayload())->assertForbidden();
            $this->api($this->token($viewer))->postJson($url, $this->orderPayload())->assertForbidden();
            $this->api($clientToken)->postJson($url, $this->orderPayload())->assertForbidden();
        }

        self::assertSame(0, FoMaintenanceWorkOrder::count());
    }

    public function test_work_order_creation_on_structure_and_terrain_validates_the_payload(): void
    {
        $a = $this->topology('Client A');
        $token = $this->token($this->backoffice('admin'));

        foreach (['structures/'.$a['structure']->id, 'terrains/'.$a['terrain']->id] as $path) {
            $this->api($token)->postJson("/api/v1/fieldops/{$path}/maintenance-work-orders", [])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['fo_maintenance_type_id', 'scheduled_for', 'priority']);
        }

        self::assertSame(0, FoMaintenanceWorkOrder::count());
    }

    public function test_work_order_on_an_archived_terrain_is_rejected_but_existing_orders_stay_readable(): void
    {
        $a = $this->topology('Client A');
        $token = $this->token($this->backoffice('admin'));

        $existingId = $this->api($token)
            ->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/maintenance-work-orders", $this->orderPayload())
            ->assertCreated()->json('data.id');

        $this->archive($a['terrain']);

        $response = $this->api($token)
            ->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/maintenance-work-orders", $this->orderPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('maintainable_id');

        $this->assertArchivedMessage($response->json('errors.maintainable_id.0'));
        self::assertSame(1, FoMaintenanceWorkOrder::count());

        $this->api($token)->getJson("/api/v1/fieldops/maintenance-work-orders/{$existingId}")
            ->assertOk()
            ->assertJsonPath('data.equipment.kind', 'terrain')
            ->assertJsonPath('data.equipment.terrain_id', $a['terrain']->id);
    }

    public function test_show_and_list_expose_kind_and_location_ids_for_structure_and_terrain(): void
    {
        $a = $this->topology('Client A');
        $token = $this->token($this->backoffice('admin'));

        $structureOrder = $this->api($token)
            ->postJson("/api/v1/fieldops/structures/{$a['structure']->id}/maintenance-work-orders", $this->orderPayload())
            ->assertCreated()->json('data.id');
        $terrainOrder = $this->api($token)
            ->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/maintenance-work-orders", $this->orderPayload())
            ->assertCreated()->json('data.id');

        $this->api($token)->getJson("/api/v1/fieldops/maintenance-work-orders/{$structureOrder}")
            ->assertOk()
            ->assertJsonPath('data.maintainable_type', Structure::class)
            ->assertJsonPath('data.equipment.kind', 'structure')
            ->assertJsonPath('data.equipment.structure_id', $a['structure']->id)
            ->assertJsonPath('data.equipment.terrain_id', $a['terrain']->id)
            ->assertJsonPath('data.equipment.complex_id', $a['complex']->id);

        $this->api($token)->getJson("/api/v1/fieldops/maintenance-work-orders/{$terrainOrder}")
            ->assertOk()
            ->assertJsonPath('data.maintainable_type', Terrain::class)
            ->assertJsonPath('data.equipment.kind', 'terrain')
            ->assertJsonPath('data.equipment.structure_id', null)
            ->assertJsonPath('data.equipment.terrain_id', $a['terrain']->id);

        $list = $this->api($token)->getJson('/api/v1/fieldops/maintenance-work-orders/history')->assertOk();
        $assigned = $this->api($token)->getJson('/api/v1/fieldops/maintenance-work-orders/assigned')->assertOk();
        $rows = collect($assigned->json('data'))->keyBy('id');
        self::assertSame('structure', $rows[$structureOrder]['equipment']['kind']);
        self::assertSame('terrain', $rows[$terrainOrder]['equipment']['kind']);
        self::assertSame($a['complex']->id, $rows[$terrainOrder]['equipment']['complex_id']);
        self::assertIsArray($list->json('data'));
    }

    public function test_complex_filter_and_export_cover_structure_and_terrain_orders(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');
        $token = $this->token($this->backoffice('admin'));

        $ids = [
            'a_structure' => $this->api($token)->postJson("/api/v1/fieldops/structures/{$a['structure']->id}/maintenance-work-orders", $this->orderPayload(now()->subDay()->toDateTimeString()))->json('data.id'),
            'a_terrain' => $this->api($token)->postJson("/api/v1/fieldops/terrains/{$a['terrain']->id}/maintenance-work-orders", $this->orderPayload(now()->subDay()->toDateTimeString()))->json('data.id'),
            'b_structure' => $this->api($token)->postJson("/api/v1/fieldops/structures/{$b['structure']->id}/maintenance-work-orders", $this->orderPayload(now()->subDay()->toDateTimeString()))->json('data.id'),
            'b_terrain' => $this->api($token)->postJson("/api/v1/fieldops/terrains/{$b['terrain']->id}/maintenance-work-orders", $this->orderPayload(now()->subDay()->toDateTimeString()))->json('data.id'),
        ];

        $found = collect($this->api($token)
            ->getJson("/api/v1/fieldops/maintenance-work-orders/assigned?complex_id={$a['complex']->id}")
            ->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        self::assertSame(collect([$ids['a_structure'], $ids['a_terrain']])->sort()->values()->all(), $found);

        // History, stats and export share the closed bucket: close the orders and re-check.
        FoMaintenanceWorkOrder::query()->update([
            'status' => MaintenanceWorkOrderStatus::COMPLETED->value,
            'completed_at' => now()->subHours(2),
        ]);

        $closed = collect($this->api($token)
            ->getJson("/api/v1/fieldops/maintenance-work-orders/history?complex_id={$a['complex']->id}")
            ->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        self::assertSame(collect([$ids['a_structure'], $ids['a_terrain']])->sort()->values()->all(), $closed);

        $csv = $this->api($token)
            ->get("/api/v1/fieldops/maintenance-work-orders/export?complex_id={$a['complex']->id}")
            ->assertOk()
            ->streamedContent();
        self::assertStringContainsString(",structure,{$a['structure']->id},", $csv);
        self::assertStringContainsString(",terrain,{$a['terrain']->id},", $csv);
        self::assertStringNotContainsString(",structure,{$b['structure']->id},", $csv);
        self::assertStringNotContainsString(",terrain,{$b['terrain']->id},", $csv);
    }

    // ── existing equipment keeps working ─────────────────────────────────────

    public function test_luminaire_behaviour_is_unchanged(): void
    {
        $a = $this->topology('Client A');
        [, $clientToken] = $this->clientUser($a['client']);
        $token = $this->token($this->backoffice('admin'));

        $this->api($clientToken)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload(Luminaire::class, $a['luminaire']->id))
            ->assertCreated()
            ->assertJsonPath('data.maintainable_type', Luminaire::class)
            ->assertJsonPath('data.installation_snapshot.kind', 'luminaire')
            ->assertJsonPath('data.installation_snapshot.luminaire_position_id', $a['luminaire']->luminaire_position_id);
        $this->api($clientToken)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload('luminaire', $a['luminaire']->id))
            ->assertCreated()
            ->assertJsonPath('data.maintainable_type', Luminaire::class);

        $this->api($token)->postJson("/api/v1/fieldops/luminaires/{$a['luminaire']->id}/maintenance-work-orders", $this->orderPayload())
            ->assertCreated()
            ->assertJsonPath('data.maintainable_type', Luminaire::class)
            ->assertJsonPath('data.equipment.kind', 'luminaire')
            ->assertJsonPath('data.equipment.structure_id', $a['structure']->id)
            ->assertJsonPath('data.equipment.terrain_id', $a['terrain']->id)
            ->assertJsonPath('data.equipment.complex_id', $a['complex']->id)
            ->assertJsonPath('data.luminaire_position_id', $a['luminaire']->luminaire_position_id);
    }

    public function test_electrical_board_behaviour_is_unchanged(): void
    {
        $a = $this->topology('Client A');
        [, $clientToken] = $this->clientUser($a['client']);
        $token = $this->token($this->backoffice('admin'));

        $this->api($clientToken)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload(ElectricalBoard::class, $a['board']->id))
            ->assertCreated()
            ->assertJsonPath('data.maintainable_type', ElectricalBoard::class)
            ->assertJsonPath('data.installation_snapshot.kind', 'electrical_board');
        $this->api($clientToken)->postJson('/api/v1/fieldops/maintenance-requests', $this->requestPayload('electrical_board', $a['board']->id))
            ->assertCreated()
            ->assertJsonPath('data.maintainable_type', ElectricalBoard::class);

        $this->api($token)->postJson("/api/v1/fieldops/electrical-boards/{$a['board']->id}/maintenance-work-orders", $this->orderPayload())
            ->assertCreated()
            ->assertJsonPath('data.maintainable_type', ElectricalBoard::class)
            ->assertJsonPath('data.equipment.kind', 'electrical_board')
            ->assertJsonPath('data.equipment.structure_id', null)
            ->assertJsonPath('data.equipment.terrain_id', null);
    }

    // ── Filament display and plan generation ─────────────────────────────────

    public function test_work_order_view_page_links_back_to_structure_and_terrain_resources(): void
    {
        $a = $this->topology('Client A');
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $typeId = $this->orderPayload()['fo_maintenance_type_id'];
        $structureOrder = FoMaintenanceWorkOrder::factory()->forMaintainable($a['structure'])
            ->create(['client_id' => $a['client']->id, 'fo_maintenance_type_id' => $typeId]);
        $terrainOrder = FoMaintenanceWorkOrder::factory()->forMaintainable($a['terrain'])
            ->create(['client_id' => $a['client']->id, 'fo_maintenance_type_id' => $typeId]);
        $this->actingAs($user);

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $structureOrder->getKey()])
            ->assertActionHasUrl('openEquipment', StructureResource::getUrl('view', ['record' => $a['structure']->id]));

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $terrainOrder->getKey()])
            ->assertActionHasUrl('openEquipment', TerrainResource::getUrl('view', ['record' => $a['terrain']->id]));
    }

    public function test_due_plan_generation_skips_archived_terrains_without_breaking_other_plans(): void
    {
        $a = $this->topology('Client A');
        $archived = Terrain::factory()->create(['complex_id' => $a['complex']->id]);
        $due = now()->subDay();
        $archivedPlan = $this->plan($archived, $due);
        $terrainPlan = $this->plan($a['terrain'], $due);
        $luminairePlan = $this->plan($a['luminaire'], $due);
        $this->archive($archived);

        self::assertSame(2, app(MaintenanceWorkOrderService::class)->generateDueOrders(true));
        self::assertSame(2, app(MaintenanceWorkOrderService::class)->generateDueOrders());

        self::assertSame(0, $archivedPlan->workOrders()->count());
        self::assertTrue($archivedPlan->fresh()->is_active);
        self::assertEquals($due->toDateTimeString(), $archivedPlan->fresh()->next_due_at->toDateTimeString());
        self::assertSame(1, $terrainPlan->workOrders()->count());
        self::assertSame(1, $luminairePlan->workOrders()->count());
        self::assertTrue($terrainPlan->fresh()->next_due_at->isFuture());
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function plan(Model $equipment, \DateTimeInterface $dueAt): FoMaintenancePlan
    {
        return FoMaintenancePlan::factory()->create([
            'maintainable_type' => $equipment::class,
            'maintainable_id' => $equipment->getKey(),
            'next_due_at' => $dueAt,
            'fo_maintenance_type_id' => $this->orderPayload()['fo_maintenance_type_id'],
        ]);
    }

    private function requestPayload(string $type, int $id): array
    {
        return [
            'maintainable_type' => $type,
            'maintainable_id' => $id,
            'category' => 'physical_damage',
            'impact' => 'medium',
            'description' => 'The installation is not operating correctly.',
        ];
    }

    private function orderPayload(string $scheduledFor = '2026-07-24 08:00:00'): array
    {
        $type = FoMaintenanceType::query()->where('code', 'corrective')->first()
            ?? FoMaintenanceType::factory()->corrective()->create();

        return [
            'fo_maintenance_type_id' => $type->id,
            'scheduled_for' => $scheduledFor,
            'priority' => 'high',
            'problem_description' => 'Inspection needed',
        ];
    }

    private function assertArchivedMessage(?string $message): void
    {
        self::assertNotEmpty($message);
        self::assertStringNotContainsString('fieldops::', (string) $message);
        self::assertStringNotContainsString('terrain_archived', (string) $message);
    }

    private function archive(Terrain $terrain): void
    {
        $terrain->forceFill(['archived_at' => now()])->save();
    }

    /** Authenticates as the token's user; forgets cached guards so users can be switched within one test. */
    private function api(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function guest(): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this;
    }

    private function token(User $user): string
    {
        return $user->createToken('b8')->plainTextToken;
    }

    private function clientUser(FoClient $client): array
    {
        $user = UserFactory::new()->create();
        $user->assignRole('client');
        $user->fieldOpsClients()->attach($client->id, [
            'is_active' => true,
            'can_view' => true,
            'can_report' => true,
            'can_manage_contacts' => false,
        ]);

        return [$user, $this->token($user)];
    }

    private function backoffice(string $role): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole($role);
        $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));

        return $user;
    }

    private function topology(string $name): array
    {
        $client = FoClient::factory()->create(['name' => $name]);
        $complex = Complex::factory()->create(['client_id' => $client->id, 'name' => "{$name} site"]);
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id, 'lat' => 51.3, 'lng' => 4.4]);
        $structure = Structure::factory()->create([
            'complex_id' => $complex->id,
            'height_cm' => 1200,
            'lat' => 51.1,
            'lng' => 4.2,
        ]);
        $structure->terrains()->attach($terrain);
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structure);
        $luminaire = Luminaire::factory()->create(['luminaire_frame_id' => $frame->id]);
        $board = ElectricalBoard::factory()->create();
        $board->complexes()->attach($complex);

        return compact('client', 'complex', 'terrain', 'structure', 'frame', 'luminaire', 'board');
    }
}

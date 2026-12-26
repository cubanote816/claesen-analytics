<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Cafca\Models\Employee;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\ClaudeVisionService;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\OpenAiImageGenerationService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FieldOpsAiAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    private int $employeeSeq = 0;

    private ?FoMaintenanceType $maintenanceType = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        $this->mock(ClaudeVisionService::class, function ($mock): void {
            $mock->shouldReceive('identifyLuminaires')->andReturn(['status' => 'unknown', 'candidates' => []]);
            $mock->shouldReceive('detectLuminairesInFrame')->andReturn(['status' => 'unknown', 'detections' => []]);
            $mock->shouldReceive('identifyFrameType')->andReturn(['status' => 'unknown', 'candidates' => []]);
        });
        $this->mock(OpenAiImageGenerationService::class, function ($mock): void {
            $mock->shouldReceive('generateFrameTypeImage')->andReturn([
                'status' => 'generated',
                'image_base64' => self::VALID_PNG_BASE64,
                'mime_type' => 'image/png',
                'suggested_name' => 'Cross-arm 4',
            ]);
        });

        Storage::fake('public');

        $permissions = [
            'fieldops.view-all-clients',
            'fieldops.create',
            'fieldops.update',
            'fieldops.ai',
        ];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        Role::findOrCreate('technician', 'web')->syncPermissions(['fieldops.create', 'fieldops.update', 'fieldops.ai']);
        Role::findOrCreate('project_manager', 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update', 'fieldops.ai']);
        Role::findOrCreate('admin', 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update', 'fieldops.ai']);
        Role::findOrCreate('viewer', 'web')->syncPermissions(['fieldops.view-all-clients']);
        Role::findOrCreate('client', 'web')->syncPermissions([]);
    }

    /**
     * @return array{client: FoClient, complex: Complex, terrain: Terrain, structure: Structure, frame: LuminaireFrame, luminaire: Luminaire}
     */
    private function topology(string $label): array
    {
        $client = FoClient::factory()->create(['name' => $label]);
        $complex = Complex::factory()->create(['client_id' => $client->id, 'name' => "{$label} Complex"]);
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $structure = Structure::factory()->create(['complex_id' => $complex->id]);
        $structure->terrains()->attach($terrain->id);
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structure->id);
        $luminaire = Luminaire::factory()->create(['luminaire_frame_id' => $frame->id]);

        return compact('client', 'complex', 'terrain', 'structure', 'frame', 'luminaire');
    }

    private function technician(?FoClient $assignedClient = null, ?Employee $employee = null): User
    {
        $user = User::factory()->create([
            'employee_id' => $employee?->id,
        ]);
        $user->assignRole('technician');

        if ($assignedClient) {
            $user->fieldOpsClients()->attach($assignedClient->id, [
                'is_active' => true,
                'can_view' => true,
                'can_report' => false,
                'can_manage_contacts' => false,
            ]);
        }

        return $user;
    }

    private function createEmployee(): Employee
    {
        $seq = ++$this->employeeSeq;

        return Employee::create([
            'id' => 'CLA847-EMP-'.$seq,
            'name' => 'Employee '.$seq,
            'fl_active' => true,
        ]);
    }

    private function createWorkOrder(array $topology, Employee $employee, MaintenanceWorkOrderStatus $status): FoMaintenanceWorkOrder
    {
        $this->maintenanceType ??= FoMaintenanceType::query()->firstOrCreate(
            ['code' => FoMaintenanceType::CODE_PREVENTIVE],
            ['name' => ['nl' => 'Preventief', 'en' => 'Preventive']]
        );

        return FoMaintenanceWorkOrder::factory()->forMaintainable($topology['luminaire'])->create([
            'client_id' => $topology['client']->id,
            'fo_maintenance_type_id' => $this->maintenanceType->id,
            'assigned_employee_id' => $employee->id,
            'status' => $status,
        ]);
    }

    private function asUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('cla847-test')->plainTextToken);
    }

    private function asGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => '']);
    }

    // ------------------------------------------------------------------
    // Frame-bound vision routes (2)
    // ------------------------------------------------------------------

    public function test_frame_vision_routes_scope_technician_to_assigned_clients_and_open_work_orders(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');
        $employee = $this->createEmployee();

        $assignedTech = $this->technician($a['client']);
        $unassignedTech = $this->technician();
        $woTech = $this->technician(null, $employee);
        $this->createWorkOrder($a, $employee, MaintenanceWorkOrderStatus::ASSIGNED);

        $viewer = User::factory()->create();
        $viewer->assignRole('viewer');
        $clientUser = User::factory()->create();
        $clientUser->assignRole('client');
        $clientUser->fieldOpsClients()->attach($a['client']->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        foreach (['vision-suggestions', 'vision-luminaire-detections'] as $segment) {
            $urlA = "/api/v1/fieldops/luminaire-frames/{$a['frame']->id}/{$segment}";
            $urlB = "/api/v1/fieldops/luminaire-frames/{$b['frame']->id}/{$segment}";

            $this->asGuest()->postJson($urlA)->assertUnauthorized();

            $this->asUser($assignedTech)
                ->postJson($urlA, ['photo' => UploadedFile::fake()->image('frame.jpg')])
                ->assertOk();

            $this->asUser($assignedTech)
                ->postJson($urlB, ['photo' => UploadedFile::fake()->image('frame.jpg')])
                ->assertForbidden();

            $this->asUser($woTech)
                ->postJson($urlA, ['photo' => UploadedFile::fake()->image('frame.jpg')])
                ->assertOk();

            $this->asUser($woTech)
                ->postJson($urlB, ['photo' => UploadedFile::fake()->image('frame.jpg')])
                ->assertForbidden();

            $this->asUser($unassignedTech)
                ->postJson($urlA, ['photo' => UploadedFile::fake()->image('frame.jpg')])
                ->assertForbidden();

            $this->asUser($viewer)
                ->postJson($urlA, ['photo' => UploadedFile::fake()->image('frame.jpg')])
                ->assertForbidden();

            $this->asUser($clientUser)
                ->postJson($urlA, ['photo' => UploadedFile::fake()->image('frame.jpg')])
                ->assertForbidden();
        }
    }

    // ------------------------------------------------------------------
    // Global catalog write AI routes (2)
    // ------------------------------------------------------------------

    public function test_catalog_write_ai_routes_require_fieldops_create_and_active_scope(): void
    {
        $a = $this->topology('Catalog Write A');
        $openEmployee = $this->createEmployee();
        $closedEmployee = $this->createEmployee();

        $aiOnlyBroadUser = User::factory()->create();
        $aiOnlyBroadUser->givePermissionTo(['fieldops.view-all-clients', 'fieldops.ai']);

        $unassignedTech = $this->technician();
        $closedWoTech = $this->technician(null, $closedEmployee);
        $this->createWorkOrder($a, $closedEmployee, MaintenanceWorkOrderStatus::COMPLETED);

        $assignedTech = $this->technician($a['client']);
        $openWoTech = $this->technician(null, $openEmployee);
        $this->createWorkOrder($a, $openEmployee, MaintenanceWorkOrderStatus::IN_PROGRESS);

        $pm = User::factory()->create();
        $pm->assignRole('project_manager');

        $viewer = User::factory()->create();
        $viewer->assignRole('viewer');

        $clientUser = User::factory()->create();
        $clientUser->assignRole('client');
        $clientUser->fieldOpsClients()->attach($a['client']->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        $cases = [
            [
                'url' => '/api/v1/fieldops/luminaire-types/from-suggestion',
                'payload' => ['brand' => 'Signify', 'model_name' => 'OptiVision LED Gen3'],
            ],
            [
                'url' => '/api/v1/fieldops/luminaire-frame-types/from-generated',
                'payload' => ['name' => 'Cross-arm 6', 'image_base64' => self::VALID_PNG_BASE64],
            ],
        ];

        foreach ($cases as $case) {
            $this->asGuest()->postJson($case['url'], $case['payload'])->assertUnauthorized();
            $this->asUser($aiOnlyBroadUser)->postJson($case['url'], $case['payload'])->assertForbidden();
            $this->asUser($unassignedTech)->postJson($case['url'], $case['payload'])->assertForbidden();
            $this->asUser($closedWoTech)->postJson($case['url'], $case['payload'])->assertForbidden();
            $this->asUser($viewer)->postJson($case['url'], $case['payload'])->assertForbidden();
            $this->asUser($clientUser)->postJson($case['url'], $case['payload'])->assertForbidden();

            $this->asUser($assignedTech)->postJson($case['url'], $case['payload'])->assertCreated();
            $this->asUser($openWoTech)->postJson($case['url'], $case['payload'])->assertCreated();
            $this->asUser($pm)->postJson($case['url'], $case['payload'])->assertCreated();
        }
    }

    // ------------------------------------------------------------------
    // Global catalog read-only vision routes (2)
    // ------------------------------------------------------------------

    public function test_catalog_vision_routes_require_active_scope_for_non_broad_users(): void
    {
        $a = $this->topology('Catalog Vision A');
        $openEmployee = $this->createEmployee();
        $cancelledEmployee = $this->createEmployee();

        $unassignedTech = $this->technician();
        $cancelledWoTech = $this->technician(null, $cancelledEmployee);
        $this->createWorkOrder($a, $cancelledEmployee, MaintenanceWorkOrderStatus::CANCELLED);

        $assignedTech = $this->technician($a['client']);
        $openWoTech = $this->technician(null, $openEmployee);
        $this->createWorkOrder($a, $openEmployee, MaintenanceWorkOrderStatus::ASSIGNED);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $viewer = User::factory()->create();
        $viewer->assignRole('viewer');

        $clientUser = User::factory()->create();
        $clientUser->assignRole('client');
        $clientUser->fieldOpsClients()->attach($a['client']->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        foreach (['/api/v1/fieldops/luminaire-frame-types/vision-suggestions', '/api/v1/fieldops/luminaire-frame-types/vision-generate'] as $url) {
            $this->asGuest()->postJson($url)->assertUnauthorized();
            $this->asUser($unassignedTech)->postJson($url, ['photo' => UploadedFile::fake()->image('frame.jpg')])->assertForbidden();
            $this->asUser($cancelledWoTech)->postJson($url, ['photo' => UploadedFile::fake()->image('frame.jpg')])->assertForbidden();
            $this->asUser($viewer)->postJson($url, ['photo' => UploadedFile::fake()->image('frame.jpg')])->assertForbidden();
            $this->asUser($clientUser)->postJson($url, ['photo' => UploadedFile::fake()->image('frame.jpg')])->assertForbidden();

            $this->asUser($assignedTech)->postJson($url, ['photo' => UploadedFile::fake()->image('frame.jpg')])->assertOk();
            $this->asUser($openWoTech)->postJson($url, ['photo' => UploadedFile::fake()->image('frame.jpg')])->assertOk();
            $this->asUser($admin)->postJson($url, ['photo' => UploadedFile::fake()->image('frame.jpg')])->assertOk();
        }
    }
}

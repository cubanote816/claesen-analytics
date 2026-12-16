<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Cafca\Models\Employee;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceRecord;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\StructureType;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainType;
use Modules\FieldOps\Services\FieldOpsClientAssignmentService;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-814 (LightAtlas B2): clients assigned to technicians through fo_client_user,
 * written only by FieldOpsClientAssignmentService.
 */
class TechnicianClientAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.disks.local.root' => sys_get_temp_dir().'/cla814-media-'.Str::uuid()]);
        Notification::fake();
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        foreach (['client', 'technician', 'project_manager', 'admin', 'super_admin', 'viewer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    // ── S18 / S20: the only writer ───────────────────────────────────────────

    public function test_technician_assignment_always_stores_the_fixed_capabilities_whatever_the_toggles(): void
    {
        $client = FoClient::factory()->create();
        $user = $this->userWithRole('technician');

        $this->service()->sync($user, [$client->id], [
            'is_active' => false,
            'can_view' => false,
            'can_report' => true,
            'can_manage_contacts' => true,
        ]);

        $this->assertDatabaseHas('fo_client_user', [
            'user_id' => $user->id,
            'fo_client_id' => $client->id,
            'is_active' => true,
            'can_view' => true,
            'can_report' => false,
            'can_manage_contacts' => false,
        ]);
    }

    public function test_client_assignment_keeps_using_the_given_toggles(): void
    {
        $client = FoClient::factory()->create();
        $user = $this->userWithRole('client');

        $this->service()->sync($user, [$client->id], [
            'is_active' => true,
            'can_view' => true,
            'can_report' => false,
            'can_manage_contacts' => true,
        ]);

        $this->assertDatabaseHas('fo_client_user', [
            'user_id' => $user->id,
            'fo_client_id' => $client->id,
            'is_active' => true,
            'can_view' => true,
            'can_report' => false,
            'can_manage_contacts' => true,
        ]);

        $default = $this->userWithRole('client');
        $this->service()->sync($default, [$client->id]);
        $this->assertDatabaseHas('fo_client_user', [
            'user_id' => $default->id,
            'can_report' => true,
            'can_manage_contacts' => false,
        ]);
    }

    public function test_sync_replaces_the_previous_assignments_of_a_technician(): void
    {
        $a = FoClient::factory()->create();
        $b = FoClient::factory()->create();
        $user = $this->userWithRole('technician');

        $this->service()->sync($user, [$a->id]);
        $this->service()->sync($user, [$b->id]);

        $this->assertSame([$b->id], $user->fieldOpsClients()->pluck('fo_clients.id')->all());
    }

    #[DataProvider('unsupportedRoles')]
    public function test_other_roles_cannot_receive_client_assignments(?string $role): void
    {
        $client = FoClient::factory()->create();
        $user = $role ? $this->userWithRole($role) : UserFactory::new()->create();

        try {
            $this->service()->sync($user, [$client->id]);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.client_ids', $e->errors());
        }

        $this->assertDatabaseCount('fo_client_user', 0);
    }

    public static function unsupportedRoles(): array
    {
        return [
            'project manager' => ['project_manager'],
            'admin' => ['admin'],
            'super admin' => ['super_admin'],
            'viewer' => ['viewer'],
            'no role' => [null],
        ];
    }

    #[DataProvider('broadRoles')]
    public function test_a_technician_who_is_also_broad_access_or_client_is_rejected(string $other): void
    {
        $client = FoClient::factory()->create();
        $user = $this->userWithRole('technician');
        $user->assignRole($other);

        $this->expectException(ValidationException::class);

        try {
            $this->service()->sync($user, [$client->id]);
        } finally {
            $this->assertDatabaseCount('fo_client_user', 0);
        }
    }

    public static function broadRoles(): array
    {
        return [['project_manager'], ['admin'], ['super_admin'], ['client']];
    }

    public function test_unknown_client_ids_are_rejected_and_nothing_is_written(): void
    {
        $client = FoClient::factory()->create();
        $user = $this->userWithRole('technician');

        try {
            $this->service()->sync($user, [$client->id, 999999]);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.client_ids', $e->errors());
        }

        $this->assertDatabaseCount('fo_client_user', 0);
    }

    public function test_an_empty_list_for_a_role_that_cannot_be_assigned_writes_nothing(): void
    {
        $user = $this->userWithRole('project_manager');

        $this->service()->sync($user, []);

        $this->assertDatabaseCount('fo_client_user', 0);
    }

    // ── S19: contact privacy ─────────────────────────────────────────────────

    public function test_contact_list_hides_technicians_and_update_on_a_technician_is_404(): void
    {
        $client = FoClient::factory()->create();
        $contact = $this->userWithRole('client');
        $this->service()->sync($contact, [$client->id]);
        $tech = $this->userWithRole('technician');
        $this->service()->sync($tech, [$client->id]);
        $admin = $this->userWithRole('admin');
        $admin->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        $token = $admin->createToken('backoffice')->plainTextToken;

        $response = $this->withToken($token)->getJson("/api/v1/fieldops/clients/{$client->id}/contacts")
            ->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame([$contact->id], collect($response->json('data'))->pluck('id')->all());
        $response->assertJsonMissing(['email' => $tech->email]);

        $this->withToken($token)
            ->patchJson("/api/v1/fieldops/clients/{$client->id}/contacts/{$tech->id}", ['can_report' => true])
            ->assertNotFound();
    }

    // ── access of an assigned technician (S17 / S23) ─────────────────────────

    public function test_assigned_technician_sees_and_creates_equipment_of_the_assigned_client_only(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');
        $tech = $this->technician([$a['client']], permissions: ['fieldops.create', 'fieldops.update']);
        $token = $this->token($tech);

        $this->withToken($token)->getJson('/api/v1/fieldops/complexes')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a['complex']->id);
        $this->withToken($token)->getJson("/api/v1/fieldops/luminaires/{$a['luminaire']->id}")->assertOk();
        $this->withToken($token)->getJson("/api/v1/fieldops/luminaires/{$b['luminaire']->id}")->assertForbidden();

        $this->withToken($token)->postJson('/api/v1/fieldops/terrains', $this->terrainPayload($a['complex']->id))->assertCreated();
        $this->withToken($token)->postJson('/api/v1/fieldops/terrains', $this->terrainPayload($b['complex']->id))->assertUnprocessable();

        $this->withToken($token)->postJson('/api/v1/fieldops/structures', [
            'structure_type_id' => StructureType::factory()->create()->id,
            'terrain_ids' => [$a['terrain']->id],
        ])->assertCreated();

        $type = LuminaireType::factory()->create();
        $this->withToken($token)->postJson('/api/v1/fieldops/luminaires', [
            'luminaire_frame_id' => $a['frame']->id,
            'luminaire_type_id' => $type->id,
            'luminaire_subgroup_id' => $type->luminaire_subgroup_id,
        ])->assertCreated();
    }

    public function test_unassigned_technician_is_forbidden_and_unauthenticated_is_401_and_invalid_is_422(): void
    {
        $a = $this->topology('Client A');
        $tech = $this->technician([], permissions: ['fieldops.create']);
        $token = $this->token($tech);

        $this->withToken($token)->getJson("/api/v1/fieldops/luminaires/{$a['luminaire']->id}")->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/fieldops/terrains', $this->terrainPayload($a['complex']->id))->assertUnprocessable();

        Auth::forgetGuards();
        $this->flushHeaders();
        $this->getJson("/api/v1/fieldops/luminaires/{$a['luminaire']->id}")->assertUnauthorized();

        $assigned = $this->technician([$a['client']], permissions: ['fieldops.create']);
        $this->withToken($this->token($assigned))->postJson('/api/v1/fieldops/terrains', [])->assertUnprocessable();
    }

    public function test_deactivated_or_removed_assignment_loses_access(): void
    {
        $a = $this->topology('Client A');
        $tech = $this->technician([$a['client']]);
        $token = $this->token($tech);
        $url = "/api/v1/fieldops/luminaires/{$a['luminaire']->id}";

        $this->withToken($token)->getJson($url)->assertOk();

        $tech->fieldOpsClients()->updateExistingPivot($a['client']->id, ['is_active' => false]);
        Auth::forgetGuards();
        $this->withToken($token)->getJson($url)->assertForbidden();

        $tech->fieldOpsClients()->updateExistingPivot($a['client']->id, ['is_active' => true]);
        Auth::forgetGuards();
        $this->withToken($token)->getJson($url)->assertOk();

        $this->service()->sync($tech, []);
        Auth::forgetGuards();
        $this->withToken($token)->getJson($url)->assertForbidden();
    }

    public function test_equipment_of_an_open_assigned_order_is_kept_without_assignment_and_lost_when_closed(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');
        $employee = $this->employee();
        $tech = $this->technician([$a['client']], $employee);
        $token = $this->token($tech);

        $order = FoMaintenanceWorkOrder::factory()->forMaintainable($b['luminaire'])->create([
            'client_id' => $b['client']->id,
            'assigned_employee_id' => $employee->id,
            'status' => MaintenanceWorkOrderStatus::ASSIGNED,
        ]);

        $this->withToken($token)->getJson("/api/v1/fieldops/luminaires/{$b['luminaire']->id}")->assertOk();
        $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-work-orders/{$order->id}")->assertOk();

        $order->update(['status' => MaintenanceWorkOrderStatus::COMPLETED]);
        Auth::forgetGuards();
        $this->withToken($token)->getJson("/api/v1/fieldops/luminaires/{$b['luminaire']->id}")->assertForbidden();
    }

    public function test_client_users_created_through_the_service_keep_their_portal_behaviour(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');
        $client = $this->userWithRole('client');
        $this->service()->sync($client, [$a['client']->id]);
        $token = $this->token($client);

        $this->withToken($token)->getJson('/api/v1/fieldops/complexes')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a['complex']->id);
        $this->withToken($token)->postJson('/api/v1/fieldops/maintenance-requests', [
            'maintainable_type' => Luminaire::class,
            'maintainable_id' => $a['luminaire']->id,
            'category' => 'light_out',
            'impact' => 'high',
            'description' => 'The luminaire above court one is completely dark.',
        ])->assertCreated();
        $this->withToken($token)->getJson("/api/v1/fieldops/luminaires/{$b['luminaire']->id}")->assertForbidden();
    }

    // ── S22: work orders limited to the technician's own ────────────────────

    public function test_technician_sees_only_their_own_work_orders_even_for_an_assigned_client(): void
    {
        $a = $this->topology('Client A');
        $mine = $this->employee();
        $colleague = $this->employee();
        $tech = $this->technician([$a['client']], $mine);
        $token = $this->token($tech);
        $type = FoMaintenanceType::factory()->preventive()->create();

        $make = fn (Employee $e, MaintenanceWorkOrderStatus $s) => FoMaintenanceWorkOrder::factory()
            ->forMaintainable($a['luminaire'])->create([
                'client_id' => $a['client']->id,
                'assigned_employee_id' => $e->id,
                'status' => $s,
                'completed_at' => $s === MaintenanceWorkOrderStatus::COMPLETED ? now() : null,
                'fo_maintenance_type_id' => $type->id,
            ]);

        $ownOpen = $make($mine, MaintenanceWorkOrderStatus::ASSIGNED);
        $ownDone = $make($mine, MaintenanceWorkOrderStatus::COMPLETED);
        $otherOpen = $make($colleague, MaintenanceWorkOrderStatus::ASSIGNED);
        $otherDone = $make($colleague, MaintenanceWorkOrderStatus::COMPLETED);

        $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-work-orders/{$ownOpen->id}")->assertOk();
        $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-work-orders/{$otherOpen->id}")->assertForbidden();
        $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-work-orders/{$otherDone->id}")->assertForbidden();
        $this->withToken($token)->postJson("/api/v1/fieldops/maintenance-work-orders/{$otherOpen->id}/start")->assertForbidden();

        $assigned = $this->withToken($token)->getJson('/api/v1/fieldops/maintenance-work-orders/assigned')->assertOk();
        $this->assertSame([$ownOpen->id], collect($assigned->json('data'))->pluck('id')->all());

        $history = $this->withToken($token)->getJson('/api/v1/fieldops/maintenance-work-orders/history')->assertOk();
        $this->assertSame([$ownDone->id], collect($history->json('data'))->pluck('id')->all());

        $stats = $this->withToken($token)->getJson('/api/v1/fieldops/maintenance-work-orders/stats')->assertOk();
        $this->assertSame(1, $stats->json('data.totals.open'));
        $this->assertSame(1, $stats->json('data.totals.completed'));

        $csv = $this->withToken($token)->get('/api/v1/fieldops/maintenance-work-orders/export')->assertOk()->streamedContent();
        $this->assertCount(2, array_filter(preg_split('/\R/', trim($csv))), 'header + own closed order only');
    }

    // ── S24: maintenance requests of assigned clients are read-only ─────────

    public function test_technician_reads_requests_of_assigned_clients_incl_internal_notes_but_cannot_write(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');
        $tech = $this->technician([$a['client']]);
        $token = $this->token($tech);
        $admin = $this->userWithRole('admin');
        $admin->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        $adminToken = $this->token($admin);
        $clientUser = $this->userWithRole('client');
        $this->service()->sync($clientUser, [$a['client']->id]);
        $clientToken = $this->token($clientUser);

        $requestId = $this->createRequest($clientToken, $a['luminaire']);
        Auth::forgetGuards();
        $this->withToken($adminToken)->patchJson("/api/v1/fieldops/maintenance-requests/{$requestId}/respond", [
            'internal_notes' => 'Internal note for CLA-814.',
        ])->assertOk();
        $otherRequest = $this->makeRequestFor($b['client'], $b['luminaire'], $clientUser);

        Auth::forgetGuards();
        $list = $this->withToken($token)->getJson('/api/v1/fieldops/maintenance-requests')->assertOk();
        $this->assertSame([$requestId], collect($list->json('data'))->pluck('id')->all());

        $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-requests/{$requestId}")
            ->assertOk()->assertJsonFragment(['body' => 'Internal note for CLA-814.']);
        $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-requests/{$otherRequest->id}")->assertForbidden();

        $base = "/api/v1/fieldops/maintenance-requests/{$requestId}";
        $this->withToken($token)->postJson("{$base}/messages", ['body' => 'Hello', 'visibility' => 'internal'])->assertForbidden();
        $this->withToken($token)->postJson("{$base}/attachments", ['file' => UploadedFile::fake()->image('a.png')])->assertForbidden();
        $this->withToken($token)->postJson("{$base}/confirm")->assertForbidden();
        $this->withToken($token)->postJson("{$base}/reopen", ['reason' => 'No'])->assertForbidden();
        $this->withToken($token)->postJson("{$base}/cancel", ['reason' => 'No'])->assertForbidden();
        $this->withToken($token)->postJson("{$base}/convert")->assertForbidden();
        $this->withToken($token)->patchJson("{$base}/respond", ['status' => 'in_review'])->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/fieldops/maintenance-requests', [
            'maintainable_type' => Luminaire::class,
            'maintainable_id' => $a['luminaire']->id,
            'category' => 'light_out',
            'impact' => 'high',
            'description' => 'A technician must not report as a client.',
        ])->assertForbidden();

        $this->assertDatabaseHas('fo_maintenance_requests', ['id' => $requestId, 'status' => 'received']);
    }

    public function test_technician_reads_internal_attachments_and_messages_of_assigned_clients_but_every_write_is_403(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');
        $tech = $this->technician([$a['client']]);
        $token = $this->token($tech);
        $admin = $this->userWithRole('admin');
        $admin->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        $adminToken = $this->token($admin);
        $clientUser = $this->userWithRole('client');
        $this->service()->sync($clientUser, [$a['client']->id]);
        $clientToken = $this->token($clientUser);

        $requestId = $this->createRequest($clientToken, $a['luminaire']);
        $base = "/api/v1/fieldops/maintenance-requests/{$requestId}";
        Auth::forgetGuards();
        $this->withToken($adminToken)->postJson("{$base}/messages", ['body' => 'Internal message CLA-814.', 'visibility' => 'internal'])->assertCreated();
        Auth::forgetGuards();
        $internalId = $this->withToken($adminToken)->postJson("{$base}/attachments", [
            'file' => UploadedFile::fake()->createWithContent('warranty.pdf', "%PDF-1.4\n%%EOF"),
            'visibility' => 'internal',
        ])->assertCreated()->json('data.id');
        $otherRequest = $this->makeRequestFor($b['client'], $b['luminaire'], $clientUser);

        Auth::forgetGuards();
        $this->withToken($token)->get("/api/v1/fieldops/maintenance-request-attachments/{$internalId}")->assertOk();
        $this->withToken($token)->getJson($base)->assertOk()->assertJsonFragment(['body' => 'Internal message CLA-814.']);
        $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-requests/{$otherRequest->id}")->assertForbidden();

        $this->withToken($token)->postJson("{$base}/messages", ['body' => 'Hi', 'visibility' => 'internal'])->assertForbidden();
        $this->withToken($token)->postJson("{$base}/messages", ['body' => 'Hi', 'visibility' => 'public'])->assertForbidden();
        $this->withToken($token)->postJson("{$base}/attachments", ['file' => UploadedFile::fake()->image('a.png'), 'visibility' => 'internal'])->assertForbidden();
        $this->withToken($token)->patchJson("{$base}/respond", ['internal_notes' => 'x'])->assertForbidden();
        $this->withToken($token)->postJson("{$base}/convert")->assertForbidden();
        $this->withToken($token)->postJson("{$base}/confirm")->assertForbidden();
        $this->withToken($token)->postJson("{$base}/reopen", ['reason' => 'No'])->assertForbidden();
        $this->withToken($token)->postJson("{$base}/cancel", ['reason' => 'No'])->assertForbidden();
    }

    public function test_technician_without_an_employee_sees_no_work_order_even_of_an_assigned_client(): void
    {
        $a = $this->topology('Client A');
        $tech = UserFactory::new()->create(['employee_id' => null]);
        $tech->assignRole('technician');
        $this->service()->sync($tech, [$a['client']->id]);
        $token = $this->token($tech);
        $type = FoMaintenanceType::factory()->preventive()->create();
        $order = FoMaintenanceWorkOrder::factory()->forMaintainable($a['luminaire'])->create([
            'client_id' => $a['client']->id,
            'assigned_employee_id' => $this->employee()->id,
            'status' => MaintenanceWorkOrderStatus::ASSIGNED,
            'fo_maintenance_type_id' => $type->id,
        ]);

        $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-work-orders/{$order->id}")->assertForbidden();
        $assigned = $this->withToken($token)->getJson('/api/v1/fieldops/maintenance-work-orders/assigned')->assertOk();
        $this->assertSame([], $assigned->json('data'));
        $history = $this->withToken($token)->getJson('/api/v1/fieldops/maintenance-work-orders/history')->assertOk();
        $this->assertSame([], $history->json('data'));
    }

    // ── S25: maintenance history of assigned clients is readable ────────────

    public function test_technician_reads_history_of_assigned_clients_only(): void
    {
        $a = $this->topology('Client A');
        $b = $this->topology('Client B');
        $tech = $this->technician([$a['client']]);
        $token = $this->token($tech);

        $recordA = FoMaintenanceRecord::factory()->forMaintainable($a['luminaire'])->create(['client_id' => $a['client']->id]);
        $recordB = FoMaintenanceRecord::factory()->forMaintainable($b['luminaire'])->create(['client_id' => $b['client']->id]);

        $list = $this->withToken($token)->getJson("/api/v1/fieldops/luminaires/{$a['luminaire']->id}/maintenance-records")->assertOk();
        $this->assertSame([$recordA->id], collect($list->json('data'))->pluck('id')->all());
        $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-records/{$recordA->id}")->assertOk();
        $this->withToken($token)->getJson("/api/v1/fieldops/maintenance-records/{$recordB->id}")->assertForbidden();
        $this->withToken($token)->getJson("/api/v1/fieldops/luminaires/{$b['luminaire']->id}/maintenance-records")->assertForbidden();
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function service(): FieldOpsClientAssignmentService
    {
        return app(FieldOpsClientAssignmentService::class);
    }

    private function employee(): Employee
    {
        return Employee::create(['id' => 'B2-EMP-'.++$this->seq, 'name' => 'Employee '.$this->seq, 'fl_active' => true]);
    }

    private function userWithRole(string $role): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole($role);

        return $user;
    }

    /** @param array<int, FoClient> $clients */
    private function technician(array $clients, ?Employee $employee = null, array $permissions = []): User
    {
        $user = UserFactory::new()->create(['employee_id' => ($employee ?? $this->employee())->id]);
        $user->assignRole('technician');
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->service()->sync($user, array_map(fn (FoClient $c): int => $c->id, $clients));

        return $user;
    }

    private function token(User $user): string
    {
        return $user->createToken('b2')->plainTextToken;
    }

    private function createRequest(string $token, Luminaire|ElectricalBoard $equipment): int
    {
        return (int) $this->withToken($token)->postJson('/api/v1/fieldops/maintenance-requests', [
            'maintainable_type' => $equipment::class,
            'maintainable_id' => $equipment->id,
            'category' => 'light_out',
            'impact' => 'high',
            'description' => 'The installation is not operating correctly.',
        ])->assertCreated()->json('data.id');
    }

    private function makeRequestFor(FoClient $client, Luminaire $luminaire, User $reporter): FoMaintenanceRequest
    {
        return FoMaintenanceRequest::query()->create([
            'client_id' => $client->id,
            'reported_by_user_id' => $reporter->id,
            'source' => 'client_portal',
            'status' => 'received',
            'description' => 'Other client request.',
            'maintainable_type' => Luminaire::class,
            'maintainable_id' => $luminaire->id,
        ]);
    }

    private function terrainPayload(int $complexId): array
    {
        return ['complex_id' => $complexId, 'terrain_type_id' => TerrainType::factory()->create()->id];
    }

    private function topology(string $name): array
    {
        $client = FoClient::factory()->create(['name' => $name]);
        $complex = Complex::factory()->create(['client_id' => $client->id, 'name' => "{$name} site"]);
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $structure = Structure::factory()->create();
        $structure->terrains()->attach($terrain);
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structure);
        $luminaire = Luminaire::factory()->create(['luminaire_frame_id' => $frame->id]);
        $board = ElectricalBoard::factory()->create();
        $board->complexes()->attach($complex);

        return compact('client', 'complex', 'terrain', 'structure', 'frame', 'luminaire', 'board');
    }
}

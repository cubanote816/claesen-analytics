<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Cafca\Models\Employee;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceWorkOrderEventType;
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
use Modules\FieldOps\Services\MaintenanceWorkOrderService;
use Modules\FieldOps\Services\WorkOrderReportingService;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-866 (B8b) — project manager scope for work orders (list, show, assigned, history,
 * stats, export), convert/respond/return, `PATCH …/planning`, `GET /maintenance-work-orders`
 * and `GET /assignable-employees`.
 *
 * One rule for every work-order read: admins and broad-access users see everything, a
 * technician only his own assignment, any other internal user the orders of the clients he
 * may see plus his own assignments (fail closed). Clients never see work orders.
 */
class MaintenanceB8ProjectManagerTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/fieldops';

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        foreach (['client', 'admin', 'super_admin', 'project_manager', 'technician', 'viewer', 'financial_manager', 'hr_manager'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    // ── list: GET /maintenance-work-orders ───────────────────────────────────

    public function test_list_requires_authentication(): void
    {
        $this->getJson(self::BASE.'/maintenance-work-orders')->assertUnauthorized();
    }

    public function test_admin_and_broad_project_manager_list_every_client(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $orderA = $this->order($a);
        $orderB = $this->order($b, MaintenanceWorkOrderStatus::COMPLETED, extra: ['completed_at' => now()->subDay()]);

        foreach ([$this->admin(), $this->projectManager(broad: true)] as $user) {
            $response = $this->api($user)->getJson(self::BASE.'/maintenance-work-orders')->assertOk();

            self::assertTrue($response->json('success'));
            self::assertEqualsCanonicalizing([$orderA->id, $orderB->id], $this->ids($response->json('data')));
        }
    }

    public function test_scoped_project_manager_lists_his_clients_and_his_own_assignments_only(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $employee = $this->employee(withUser: false);
        $pm = $this->projectManager($a['client'], employee: $employee);

        $mineByClient = $this->order($a);
        $mineByAssignment = $this->order($b, employeeId: $employee->id);
        $this->order($b);
        $this->order($b, MaintenanceWorkOrderStatus::COMPLETED, extra: ['completed_at' => now()->subDay()]);

        $response = $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders')->assertOk();

        self::assertEqualsCanonicalizing([$mineByClient->id, $mineByAssignment->id], $this->ids($response->json('data')));
    }

    public function test_project_manager_without_clients_falls_back_to_his_own_assignments(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee(withUser: false);
        $pm = $this->projectManager(employee: $employee);
        $own = $this->order($a, employeeId: $employee->id);
        $this->order($a);

        $response = $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders')->assertOk();

        self::assertSame([$own->id], $this->ids($response->json('data')));
    }

    public function test_project_manager_without_clients_and_without_employee_sees_nothing(): void
    {
        $this->order($this->topology('A'));

        $this->api($this->projectManager())
            ->getJson(self::BASE.'/maintenance-work-orders')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_an_inactive_client_assignment_does_not_open_the_orders(): void
    {
        $a = $this->topology('A');
        $pm = $this->projectManager();
        $pm->fieldOpsClients()->attach($a['client']->id, ['is_active' => false, 'can_view' => true]);
        $this->order($a);

        $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_technician_still_lists_only_his_own_orders(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee(withUser: false);
        $technician = $this->technician($a['client'], $employee);
        $own = $this->order($a, employeeId: $employee->id);
        $this->order($a, employeeId: $this->employee()->id);
        $this->order($a);

        $response = $this->api($technician)->getJson(self::BASE.'/maintenance-work-orders')->assertOk();

        self::assertSame([$own->id], $this->ids($response->json('data')));
    }

    public function test_technician_with_broad_access_still_lists_only_his_own_orders(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee(withUser: false);
        $technician = $this->technician($a['client'], $employee);
        $technician->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        $own = $this->order($a, employeeId: $employee->id);
        $this->order($a);

        $response = $this->api($technician)->getJson(self::BASE.'/maintenance-work-orders')->assertOk();

        self::assertSame([$own->id], $this->ids($response->json('data')));
    }

    public function test_client_user_cannot_list_work_orders(): void
    {
        $a = $this->topology('A');
        $this->order($a);

        $this->api($this->clientUser($a['client']))->getJson(self::BASE.'/maintenance-work-orders')->assertForbidden();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function otherInternalRoles(): array
    {
        return ['viewer' => ['viewer'], 'financial manager' => ['financial_manager'], 'hr manager' => ['hr_manager']];
    }

    #[DataProvider('otherInternalRoles')]
    public function test_other_roles_with_broad_access_see_only_their_own_assignments(string $role): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $employee = $this->employee(withUser: false);
        $user = $this->internalUser($role, broad: true, employee: $employee);
        $own = $this->order($a, employeeId: $employee->id);
        $ownClosed = $this->order($b, MaintenanceWorkOrderStatus::COMPLETED, $employee->id, ['completed_at' => now()->subDay(), 'scheduled_for' => now()->subDay()]);
        $other = $this->order($a, employeeId: $this->employee()->id);
        $this->order($b);
        $this->order($b, MaintenanceWorkOrderStatus::COMPLETED, extra: ['completed_at' => now()->subDay(), 'scheduled_for' => now()->subDay()]);

        $list = $this->api($user)->getJson(self::BASE.'/maintenance-work-orders')->assertOk();
        self::assertEqualsCanonicalizing([$own->id, $ownClosed->id], $this->ids($list->json('data')), $role);
        self::assertSame([$own->id], $this->ids($this->api($user)->getJson(self::BASE.'/maintenance-work-orders/assigned')->assertOk()->json('data')), $role);
        self::assertSame([$ownClosed->id], $this->ids($this->api($user)->getJson(self::BASE.'/maintenance-work-orders/history')->assertOk()->json('data')), $role);

        $this->api($user)->getJson(self::BASE.'/maintenance-work-orders/'.$own->id)->assertOk();
        $this->api($user)->getJson(self::BASE.'/maintenance-work-orders/'.$other->id)->assertForbidden();

        $stats = $this->api($user)->getJson(self::BASE.'/maintenance-work-orders/stats')->assertOk();
        self::assertSame(1, $stats->json('data.totals.completed'), $role);
        self::assertSame(1, $stats->json('data.totals.open'), $role);
        self::assertSame([$ownClosed->id], $this->exportedIds($this->api($user)->get(self::BASE.'/maintenance-work-orders/export')->assertOk()->streamedContent()), $role);
    }

    public function test_only_the_project_manager_role_widens_the_scope_by_client(): void
    {
        $a = $this->topology('A');
        $this->order($a);

        foreach (['viewer', 'financial_manager', 'hr_manager'] as $role) {
            $user = $this->internalUser($role, broad: false);
            $user->fieldOpsClients()->attach($a['client']->id, ['is_active' => true, 'can_view' => true]);

            $this->api($user)->getJson(self::BASE.'/maintenance-work-orders')->assertOk()->assertJsonCount(0, 'data');
        }
    }

    public function test_list_is_paginated_with_the_shared_meta(): void
    {
        $a = $this->topology('A');
        foreach (range(1, 3) as $_) {
            $this->order($a);
        }

        $response = $this->api($this->admin())
            ->getJson(self::BASE.'/maintenance-work-orders?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta', ['current_page' => 2, 'last_page' => 2, 'per_page' => 2, 'total' => 3]);

        self::assertCount(1, $response->json('data'));
    }

    public function test_list_exposes_the_work_order_resource_shape(): void
    {
        $a = $this->topology('A');
        $order = $this->order($a);

        $this->api($this->admin())
            ->getJson(self::BASE.'/maintenance-work-orders')
            ->assertOk()
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.status', 'planned')
            ->assertJsonPath('data.0.maintainable_type', Luminaire::class)
            ->assertJsonPath('data.0.equipment.kind', 'luminaire')
            ->assertJsonPath('data.0.client.id', $a['client']->id);
    }

    public function test_list_filters_by_status_client_complex_employee_type_and_range(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $employee = $this->employee();
        $planned = $this->order($a, MaintenanceWorkOrderStatus::PLANNED, extra: ['scheduled_for' => now()->addDays(2)]);
        $assigned = $this->order($a, MaintenanceWorkOrderStatus::ASSIGNED, $employee->id, ['scheduled_for' => now()->addDays(10)]);
        $otherClient = $this->order($b, MaintenanceWorkOrderStatus::PLANNED, extra: ['scheduled_for' => now()->addDays(2)]);
        $preventive = $this->order($a, MaintenanceWorkOrderStatus::PLANNED, extra: [
            'fo_maintenance_type_id' => $this->typeId('preventive'),
            'scheduled_for' => now()->addDays(2),
        ]);
        $admin = $this->admin();
        $list = fn (string $query): array => $this->ids($this->api($admin)
            ->getJson(self::BASE.'/maintenance-work-orders?'.$query)->assertOk()->json('data'));

        self::assertEqualsCanonicalizing([$assigned->id], $list('status[]=assigned'));
        self::assertEqualsCanonicalizing([$planned->id, $assigned->id, $preventive->id], $list('client_id='.$a['client']->id));
        self::assertEqualsCanonicalizing([$otherClient->id], $list('complex_id='.$b['complex']->id));
        self::assertSame([$assigned->id], $list('employee_id='.$employee->id));
        self::assertSame([$preventive->id], $list('maintenance_type_id='.$this->typeId('preventive')));
        self::assertEqualsCanonicalizing(
            [$planned->id, $otherClient->id, $preventive->id],
            $list('from='.now()->addDay()->toDateString().'&to='.now()->addDays(3)->toDateString()),
        );
        self::assertEqualsCanonicalizing([$planned->id, $assigned->id], $list('status[]=planned&status[]=assigned&client_id='.$a['client']->id.'&maintenance_type_id='.$this->typeId('corrective')));
    }

    public function test_list_filters_by_maintainable_type_alias_or_class_name(): void
    {
        $a = $this->topology('A');
        $luminaireOrder = $this->order($a);
        $structureOrder = $this->order($a, maintainable: $a['structure']);
        $terrainOrder = $this->order($a, maintainable: $a['terrain']);
        $boardOrder = $this->order($a, maintainable: $a['board']);
        $admin = $this->admin();
        $list = fn (string $type): array => $this->ids($this->api($admin)
            ->getJson(self::BASE.'/maintenance-work-orders?maintainable_type='.urlencode($type))->assertOk()->json('data'));

        self::assertSame([$luminaireOrder->id], $list('luminaire'));
        self::assertSame([$luminaireOrder->id], $list(Luminaire::class));
        self::assertSame([$structureOrder->id], $list('structure'));
        self::assertSame([$terrainOrder->id], $list('terrain'));
        self::assertSame([$boardOrder->id], $list('electrical_board'));
        self::assertSame([$boardOrder->id], $list(ElectricalBoard::class));
    }

    public function test_list_filters_never_widen_the_scope(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $this->order($b);
        $pm = $this->projectManager($a['client']);

        $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders?client_id='.$b['client']->id)
            ->assertOk()->assertJsonCount(0, 'data');
        $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders?complex_id='.$b['complex']->id)
            ->assertOk()->assertJsonCount(0, 'data');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidListFilters(): array
    {
        return [
            'unknown status' => ['status[]=nonsense'],
            'unknown maintainable type' => ['maintainable_type=Modules%5CFieldOps%5CModels%5CFoClient'],
            'unknown alias' => ['maintainable_type=pole'],
            'inverted range' => ['from=2026-09-10&to=2026-09-01'],
            'unknown client' => ['client_id=999999'],
            'unknown complex' => ['complex_id=999999'],
            'unknown employee' => ['employee_id=NOPE-404'],
            'unknown maintenance type' => ['maintenance_type_id=999999'],
            'per page too large' => ['per_page=101'],
            'per page zero' => ['per_page=0'],
        ];
    }

    #[DataProvider('invalidListFilters')]
    public function test_list_rejects_invalid_filters(string $query): void
    {
        $this->api($this->admin())->getJson(self::BASE.'/maintenance-work-orders?'.$query)->assertUnprocessable();
    }

    public function test_employee_filter_accepts_string_employee_ids(): void
    {
        $a = $this->topology('A');
        $employee = Employee::create(['id' => 'EMP-STR-7', 'name' => 'String id', 'fl_active' => true]);
        $order = $this->order($a, MaintenanceWorkOrderStatus::ASSIGNED, $employee->id);
        $this->order($a);

        $response = $this->api($this->admin())
            ->getJson(self::BASE.'/maintenance-work-orders?employee_id=EMP-STR-7')
            ->assertOk();

        self::assertSame([$order->id], $this->ids($response->json('data')));
    }

    public function test_access_scope_query_count_does_not_grow_with_the_number_of_orders(): void
    {
        $a = $this->topology('A');
        $pm = $this->projectManager($a['client']);
        $count = function () use ($pm): int {
            Auth::forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(WorkOrderReportingService::class)->query($pm)->get();

            return count(DB::getQueryLog());
        };

        foreach (range(1, 2) as $_) {
            $this->order($a);
        }
        $count(); // warm-up: loads the user's roles/permissions once
        $few = $count();
        foreach (range(1, 6) as $_) {
            $this->order($a);
        }

        self::assertSame($few, $count());
    }

    // ── show ─────────────────────────────────────────────────────────────────

    public function test_show_requires_authentication(): void
    {
        $order = $this->order($this->topology('A'));

        $this->getJson(self::BASE.'/maintenance-work-orders/'.$order->id)->assertUnauthorized();
    }

    public function test_project_manager_shows_orders_of_his_clients_and_never_a_foreign_one(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $orderA = $this->order($a);
        $orderB = $this->order($b);
        $employee = $this->employee(withUser: false);
        $ownForeign = $this->order($b, employeeId: $employee->id);
        $pm = $this->projectManager($a['client'], employee: $employee);

        $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders/'.$orderA->id)
            ->assertOk()->assertJsonPath('data.id', $orderA->id);
        $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders/'.$orderB->id)->assertForbidden();
        $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders/'.$ownForeign->id)
            ->assertOk()->assertJsonPath('data.id', $ownForeign->id);
    }

    public function test_broad_project_manager_and_admin_show_any_order(): void
    {
        $b = $this->topology('B');
        $order = $this->order($b);

        foreach ([$this->projectManager(broad: true), $this->admin()] as $user) {
            $this->api($user)->getJson(self::BASE.'/maintenance-work-orders/'.$order->id)
                ->assertOk()->assertJsonPath('data.id', $order->id);
        }
    }

    public function test_technician_shows_only_his_own_order_client_shows_none(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee(withUser: false);
        $technician = $this->technician($a['client'], $employee);
        $own = $this->order($a, employeeId: $employee->id);
        $colleague = $this->order($a, employeeId: $this->employee()->id);

        $this->api($technician)->getJson(self::BASE.'/maintenance-work-orders/'.$own->id)->assertOk();
        $this->api($technician)->getJson(self::BASE.'/maintenance-work-orders/'.$colleague->id)->assertForbidden();
        $this->api($this->clientUser($a['client']))->getJson(self::BASE.'/maintenance-work-orders/'.$own->id)->assertForbidden();
    }

    // ── assigned / history / stats / export share the rule ───────────────────

    public function test_scoped_project_manager_gets_his_scope_in_assigned_history_stats_and_export(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $pm = $this->projectManager($a['client']);
        $openA = $this->order($a);
        $closedA = $this->order($a, MaintenanceWorkOrderStatus::COMPLETED, extra: ['completed_at' => now()->subDay(), 'scheduled_for' => now()->subDay()]);
        $this->order($b);
        $this->order($b, MaintenanceWorkOrderStatus::COMPLETED, extra: ['completed_at' => now()->subDay(), 'scheduled_for' => now()->subDay()]);

        $assigned = $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders/assigned')->assertOk();
        self::assertSame([$openA->id], $this->ids($assigned->json('data')));

        $history = $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders/history')->assertOk();
        self::assertSame([$closedA->id], $this->ids($history->json('data')));
        self::assertSame(1, $history->json('meta.total'));

        $stats = $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders/stats')->assertOk();
        self::assertSame(1, $stats->json('data.totals.completed'));
        self::assertSame(1, $stats->json('data.totals.open'));

        $export = $this->api($pm)->get(self::BASE.'/maintenance-work-orders/export')->assertOk();
        self::assertSame([$closedA->id], $this->exportedIds($export->streamedContent()));
    }

    public function test_broad_project_manager_gets_every_client_in_assigned_history_stats_and_export(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $pm = $this->projectManager(broad: true);
        $openA = $this->order($a);
        $openB = $this->order($b);
        $closedA = $this->order($a, MaintenanceWorkOrderStatus::COMPLETED, extra: ['completed_at' => now()->subDay(), 'scheduled_for' => now()->subDay()]);
        $closedB = $this->order($b, MaintenanceWorkOrderStatus::COMPLETED, extra: ['completed_at' => now()->subDay(), 'scheduled_for' => now()->subDay()]);

        self::assertEqualsCanonicalizing(
            [$openA->id, $openB->id],
            $this->ids($this->api($pm)->getJson(self::BASE.'/maintenance-work-orders/assigned')->assertOk()->json('data')),
        );
        self::assertEqualsCanonicalizing(
            [$closedA->id, $closedB->id],
            $this->ids($this->api($pm)->getJson(self::BASE.'/maintenance-work-orders/history')->assertOk()->json('data')),
        );
        $stats = $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders/stats')->assertOk();
        self::assertSame(2, $stats->json('data.totals.completed'));
        self::assertSame(2, $stats->json('data.totals.open'));
        self::assertEqualsCanonicalizing(
            [$closedA->id, $closedB->id],
            $this->exportedIds($this->api($pm)->get(self::BASE.'/maintenance-work-orders/export')->assertOk()->streamedContent()),
        );
    }

    public function test_technician_keeps_only_his_own_orders_in_assigned_history_stats_and_export(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee(withUser: false);
        $technician = $this->technician($a['client'], $employee);
        $own = $this->order($a, employeeId: $employee->id);
        $ownClosed = $this->order($a, MaintenanceWorkOrderStatus::COMPLETED, $employee->id, ['completed_at' => now()->subDay(), 'scheduled_for' => now()->subDay()]);
        $this->order($a);
        $this->order($a, MaintenanceWorkOrderStatus::COMPLETED, $this->employee()->id, ['completed_at' => now()->subDay(), 'scheduled_for' => now()->subDay()]);

        self::assertSame([$own->id], $this->ids($this->api($technician)->getJson(self::BASE.'/maintenance-work-orders/assigned')->assertOk()->json('data')));
        self::assertSame([$ownClosed->id], $this->ids($this->api($technician)->getJson(self::BASE.'/maintenance-work-orders/history')->assertOk()->json('data')));
        $stats = $this->api($technician)->getJson(self::BASE.'/maintenance-work-orders/stats')->assertOk();
        self::assertSame(1, $stats->json('data.totals.completed'));
        self::assertSame(1, $stats->json('data.totals.open'));
        self::assertSame([$ownClosed->id], $this->exportedIds($this->api($technician)->get(self::BASE.'/maintenance-work-orders/export')->assertOk()->streamedContent()));
    }

    public function test_client_user_cannot_use_the_reporting_endpoints(): void
    {
        $a = $this->topology('A');
        $client = $this->clientUser($a['client']);

        foreach (['assigned', 'history', 'stats', 'export'] as $endpoint) {
            $this->api($client)->getJson(self::BASE.'/maintenance-work-orders/'.$endpoint)->assertForbidden();
        }
    }

    // ── convert / respond (maintenance requests) ─────────────────────────────

    public function test_convert_and_respond_require_authentication(): void
    {
        $request = $this->maintenanceRequest($this->topology('A'));

        $this->postJson(self::BASE."/maintenance-requests/{$request->id}/convert")->assertUnauthorized();
        $this->patchJson(self::BASE."/maintenance-requests/{$request->id}/respond", ['status' => 'in_review'])->assertUnauthorized();
    }

    public function test_broad_and_scoped_project_managers_and_admin_convert_requests_in_scope(): void
    {
        $a = $this->topology('A');
        $users = [
            'broad pm' => $this->projectManager(broad: true),
            'scoped pm' => $this->projectManager($a['client']),
            'admin' => $this->admin(),
        ];

        foreach ($users as $label => $user) {
            $request = $this->maintenanceRequest($a);

            $response = $this->api($user)->postJson(self::BASE."/maintenance-requests/{$request->id}/convert")->assertOk();

            self::assertTrue($response->json('success'), $label);
            $order = FoMaintenanceWorkOrder::query()->findOrFail($response->json('work_order_id'));
            self::assertSame($a['client']->id, $order->client_id, $label);
            self::assertSame($order->id, $request->fresh()->work_order_id, $label);
        }
    }

    public function test_scoped_project_manager_cannot_convert_or_respond_on_a_foreign_client_request(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $pm = $this->projectManager($a['client']);
        $request = $this->maintenanceRequest($b);

        $this->api($pm)->postJson(self::BASE."/maintenance-requests/{$request->id}/convert")->assertForbidden();
        $this->api($pm)->patchJson(self::BASE."/maintenance-requests/{$request->id}/respond", ['status' => 'in_review'])->assertForbidden();

        $request->refresh();
        self::assertNull($request->work_order_id);
        self::assertSame('received', $request->status->value);
        self::assertSame(0, FoMaintenanceWorkOrder::count());
    }

    public function test_technician_viewer_and_client_cannot_convert_or_respond(): void
    {
        $a = $this->topology('A');
        $request = $this->maintenanceRequest($a);
        $users = [
            'technician' => $this->technician($a['client'], $this->employee(withUser: false)),
            'viewer' => $this->viewer(),
            'client' => $this->clientUser($a['client']),
        ];

        foreach ($users as $label => $user) {
            $this->api($user)->postJson(self::BASE."/maintenance-requests/{$request->id}/convert")->assertForbidden($label);
            $this->api($user)->patchJson(self::BASE."/maintenance-requests/{$request->id}/respond", ['status' => 'in_review'])->assertForbidden($label);
        }

        $request->refresh();
        self::assertNull($request->work_order_id);
        self::assertSame('received', $request->status->value);
        self::assertSame(0, FoMaintenanceWorkOrder::count());
    }

    public function test_project_manager_convert_rejects_an_employee_without_an_active_user(): void
    {
        $a = $this->topology('A');
        $request = $this->maintenanceRequest($a);
        $employee = $this->employee(withUser: false);

        $this->api($this->projectManager(broad: true))
            ->postJson(self::BASE."/maintenance-requests/{$request->id}/convert", ['assigned_employee_id' => $employee->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assigned_employee_id');

        self::assertNull($request->fresh()->work_order_id);
        self::assertSame(0, FoMaintenanceWorkOrder::count());
    }

    public function test_project_manager_responds_to_a_request_in_scope(): void
    {
        $a = $this->topology('A');
        $request = $this->maintenanceRequest($a);

        $this->api($this->projectManager($a['client']))
            ->patchJson(self::BASE."/maintenance-requests/{$request->id}/respond", [
                'status' => 'in_review',
                'public_response' => 'We are looking into it.',
                'internal_notes' => 'Check the warranty first.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_review');

        $request->refresh();
        self::assertSame('in_review', $request->status->value);
        self::assertSame('We are looking into it.', $request->public_response);
        self::assertEquals(
            ['internal' => 'Check the warranty first.', 'public' => 'We are looking into it.'],
            $request->messages()->where('type', 'message')->pluck('body', 'visibility')->all(),
        );
    }

    public function test_respond_rejects_invalid_input_and_transitions(): void
    {
        $a = $this->topology('A');
        $request = $this->maintenanceRequest($a);
        $pm = $this->projectManager(broad: true);

        $this->api($pm)->patchJson(self::BASE."/maintenance-requests/{$request->id}/respond", ['status' => 'nonsense'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->api($pm)->patchJson(self::BASE."/maintenance-requests/{$request->id}/respond", [])
            ->assertUnprocessable();
        $this->api($pm)->patchJson(self::BASE."/maintenance-requests/{$request->id}/respond", ['status' => 'closed'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        self::assertSame('received', $request->fresh()->status->value);
    }

    public function test_project_manager_still_cannot_message_or_cancel_a_request(): void
    {
        $a = $this->topology('A');
        $request = $this->maintenanceRequest($a);
        $pm = $this->projectManager(broad: true);

        $this->api($pm)->postJson(self::BASE."/maintenance-requests/{$request->id}/messages", ['body' => 'Hello'])->assertForbidden();
        $this->api($pm)->postJson(self::BASE."/maintenance-requests/{$request->id}/cancel", ['reason' => 'No longer needed'])->assertForbidden();

        self::assertSame(0, $request->messages()->count());
        self::assertSame('received', $request->fresh()->status->value);
    }

    public function test_user_with_project_manager_and_technician_roles_cannot_convert_or_respond(): void
    {
        $a = $this->topology('A');
        $user = $this->projectManager($a['client']);
        $user->assignRole('technician');
        $request = $this->maintenanceRequest($a);

        $this->api($user)->postJson(self::BASE."/maintenance-requests/{$request->id}/convert")->assertForbidden();
        $this->api($user)->patchJson(self::BASE."/maintenance-requests/{$request->id}/respond", [
            'status' => 'in_review',
            'public_response' => 'Looking into it.',
        ])->assertForbidden();

        $request->refresh();
        self::assertNull($request->work_order_id);
        self::assertSame('received', $request->status->value);
        self::assertSame(0, $request->messages()->count());
        self::assertSame(0, FoMaintenanceWorkOrder::count());
    }

    // ── return ───────────────────────────────────────────────────────────────

    public function test_return_requires_authentication(): void
    {
        $order = $this->order($this->topology('A'), MaintenanceWorkOrderStatus::AWAITING_VALIDATION);

        $this->postJson(self::BASE."/maintenance-work-orders/{$order->id}/return", ['return_reason' => 'Redo'])->assertUnauthorized();
    }

    public function test_broad_and_scoped_project_managers_and_admin_return_orders_in_scope(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee();
        $users = [
            'broad pm' => $this->projectManager(broad: true),
            'scoped pm' => $this->projectManager($a['client']),
            'admin' => $this->admin(),
        ];

        foreach ($users as $label => $user) {
            $order = $this->order($a, MaintenanceWorkOrderStatus::AWAITING_VALIDATION, $employee->id);

            $this->api($user)
                ->postJson(self::BASE."/maintenance-work-orders/{$order->id}/return", ['return_reason' => 'Photos missing'])
                ->assertOk()
                ->assertJsonPath('data.status', 'in_progress')
                ->assertJsonPath('data.return_reason', 'Photos missing');

            self::assertSame($user->id, $order->fresh()->returned_by_user_id, $label);
        }
    }

    public function test_scoped_project_manager_cannot_return_a_foreign_client_order(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $order = $this->order($b, MaintenanceWorkOrderStatus::AWAITING_VALIDATION, $this->employee()->id);

        $this->api($this->projectManager($a['client']))
            ->postJson(self::BASE."/maintenance-work-orders/{$order->id}/return", ['return_reason' => 'Redo'])
            ->assertForbidden();

        $order->refresh();
        self::assertSame(MaintenanceWorkOrderStatus::AWAITING_VALIDATION, $order->status);
        self::assertNull($order->returned_at);
    }

    public function test_technician_viewer_and_client_cannot_return_an_order(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee(withUser: false);
        $order = $this->order($a, MaintenanceWorkOrderStatus::AWAITING_VALIDATION, $employee->id);
        $users = [
            'technician (assignee)' => $this->technician($a['client'], $employee),
            'viewer' => $this->viewer(),
            'client' => $this->clientUser($a['client']),
        ];

        foreach ($users as $label => $user) {
            $this->api($user)
                ->postJson(self::BASE."/maintenance-work-orders/{$order->id}/return", ['return_reason' => 'Redo'])
                ->assertForbidden($label);
        }

        self::assertSame(MaintenanceWorkOrderStatus::AWAITING_VALIDATION, $order->fresh()->status);
    }

    public function test_return_validates_reason_and_status(): void
    {
        $a = $this->topology('A');
        $pm = $this->projectManager(broad: true);
        $awaiting = $this->order($a, MaintenanceWorkOrderStatus::AWAITING_VALIDATION, $this->employee()->id);
        $assigned = $this->order($a, MaintenanceWorkOrderStatus::ASSIGNED, $this->employee()->id);

        $this->api($pm)->postJson(self::BASE."/maintenance-work-orders/{$awaiting->id}/return", [])
            ->assertUnprocessable()->assertJsonValidationErrors('return_reason');
        $this->api($pm)->postJson(self::BASE."/maintenance-work-orders/{$assigned->id}/return", ['return_reason' => 'Redo'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_start_and_submit_remain_the_assignees_actions(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee(withUser: false);
        $order = $this->order($a, MaintenanceWorkOrderStatus::ASSIGNED, $employee->id);
        $pm = $this->projectManager(broad: true);

        $this->api($pm)->postJson(self::BASE."/maintenance-work-orders/{$order->id}/start")->assertForbidden();

        $assignee = $this->projectManager($a['client'], employee: $employee);
        $this->api($assignee)->postJson(self::BASE."/maintenance-work-orders/{$order->id}/start")->assertOk();
        $this->api($pm)->postJson(self::BASE."/maintenance-work-orders/{$order->id}/submit", ['solution_applied' => 'Done'])->assertForbidden();
    }

    // ── planning: PATCH /maintenance-work-orders/{id}/planning ───────────────

    public function test_planning_requires_authentication(): void
    {
        $order = $this->order($this->topology('A'));

        $this->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", ['priority' => 'high'])->assertUnauthorized();
    }

    public function test_project_managers_and_admin_update_the_planning_of_an_order_in_scope(): void
    {
        $a = $this->topology('A');
        $users = [
            'broad pm' => $this->projectManager(broad: true),
            'scoped pm' => $this->projectManager($a['client']),
            'admin' => $this->admin(),
        ];
        $type = $this->typeId('preventive');

        foreach ($users as $label => $user) {
            $order = $this->order($a);
            $scheduledFor = now()->addDays(5)->startOfHour();

            $this->api($user)
                ->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", [
                    'scheduled_for' => $scheduledFor->toIso8601String(),
                    'due_at' => $scheduledFor->copy()->addDay()->toIso8601String(),
                    'priority' => 'urgent',
                    'fo_maintenance_type_id' => $type,
                    'problem_description' => 'Planned by '.$label,
                    'instructions' => 'Bring the lift',
                ])
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.id', $order->id)
                ->assertJsonPath('data.priority', 'urgent')
                ->assertJsonPath('data.maintenance_type.id', $type)
                ->assertJsonPath('data.problem_description', 'Planned by '.$label)
                ->assertJsonPath('data.instructions', 'Bring the lift');

            $order->refresh();
            self::assertSame('urgent', $order->priority, $label);
            self::assertTrue($scheduledFor->equalTo($order->scheduled_for), $label);
        }
    }

    public function test_planning_assigns_reassigns_and_unassigns_with_events(): void
    {
        $a = $this->topology('A');
        $first = $this->employee();
        $second = $this->employee();
        $order = $this->order($a);
        $pm = $this->projectManager(broad: true);
        $url = self::BASE."/maintenance-work-orders/{$order->id}/planning";

        $this->api($pm)->patchJson($url, ['assigned_employee_id' => $first->id])
            ->assertOk()->assertJsonPath('data.status', 'assigned')->assertJsonPath('data.assigned_employee.id', $first->id);
        $this->api($pm)->patchJson($url, ['assigned_employee_id' => $second->id])
            ->assertOk()->assertJsonPath('data.assigned_employee.id', $second->id);
        $this->api($pm)->patchJson($url, ['assigned_employee_id' => null])
            ->assertOk()->assertJsonPath('data.status', 'planned')->assertJsonPath('data.assigned_employee', null);

        self::assertSame(
            [MaintenanceWorkOrderEventType::ASSIGNED, MaintenanceWorkOrderEventType::REASSIGNED, MaintenanceWorkOrderEventType::UNASSIGNED],
            $order->events()->pluck('event_type')->all(),
        );
    }

    public function test_planning_without_the_assignee_key_keeps_the_current_assignee(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee();
        $order = $this->order($a, MaintenanceWorkOrderStatus::ASSIGNED, $employee->id, ['assigned_at' => now()->subHour()]);
        $before = $order->events()->count();

        $this->api($this->projectManager(broad: true))
            ->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", ['priority' => 'high', 'instructions' => 'Changed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.assigned_employee.id', $employee->id)
            ->assertJsonPath('data.priority', 'high');

        $order->refresh();
        self::assertSame($employee->id, $order->assigned_employee_id);
        self::assertSame(MaintenanceWorkOrderStatus::ASSIGNED, $order->status);
        self::assertSame($before, $order->events()->count());
        Notification::assertNothingSent();
    }

    public function test_planning_keeps_fields_that_are_not_sent(): void
    {
        $a = $this->topology('A');
        $order = $this->order($a, extra: ['priority' => 'low', 'problem_description' => 'Keep me', 'instructions' => 'Keep me too']);
        $scheduledFor = $order->scheduled_for;

        $this->api($this->projectManager(broad: true))
            ->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", ['priority' => 'high'])
            ->assertOk();

        $order->refresh();
        self::assertSame('high', $order->priority);
        self::assertSame('Keep me', $order->problem_description);
        self::assertSame('Keep me too', $order->instructions);
        self::assertTrue($scheduledFor->equalTo($order->scheduled_for));
        self::assertSame($a['client']->id, $order->client_id);
    }

    public function test_service_keeps_filament_semantics_an_explicit_null_unassigns(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee();
        $order = $this->order($a, MaintenanceWorkOrderStatus::ASSIGNED, $employee->id);
        $service = app(MaintenanceWorkOrderService::class);

        $kept = $service->updatePlanning($order, ['priority' => 'high'], $this->admin()->id);
        self::assertSame($employee->id, $kept->assigned_employee_id);

        $cleared = $service->updatePlanning($order->fresh(), ['assigned_employee_id' => null, 'priority' => 'high'], $this->admin()->id);
        self::assertNull($cleared->assigned_employee_id);
        self::assertSame(MaintenanceWorkOrderStatus::PLANNED, $cleared->status);
    }

    public function test_planning_rejects_other_statuses(): void
    {
        $a = $this->topology('A');
        $pm = $this->projectManager(broad: true);

        foreach ([
            MaintenanceWorkOrderStatus::IN_PROGRESS,
            MaintenanceWorkOrderStatus::AWAITING_VALIDATION,
            MaintenanceWorkOrderStatus::COMPLETED,
            MaintenanceWorkOrderStatus::CANCELLED,
        ] as $status) {
            $order = $this->order($a, $status, $this->employee()->id, ['priority' => 'low']);

            $this->api($pm)->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", ['priority' => 'high'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('status')
                ->assertJsonPath('errors.status.0', 'Only planned or assigned work orders can be edited.');

            self::assertSame('low', $order->fresh()->priority, $status->value);
        }
    }

    public function test_planning_rejects_invalid_input_without_changing_the_order(): void
    {
        $a = $this->topology('A');
        $pm = $this->projectManager(broad: true);
        $noUser = $this->employee(withUser: false);
        $order = $this->order($a, extra: ['priority' => 'low']);
        $url = self::BASE."/maintenance-work-orders/{$order->id}/planning";

        $this->api($pm)->patchJson($url, ['assigned_employee_id' => $noUser->id])
            ->assertUnprocessable()->assertJsonValidationErrors('assigned_employee_id')
            ->assertJsonPath('errors.assigned_employee_id.0', 'The selected employee needs an active application user before work can be assigned.');
        $this->api($pm)->patchJson($url, ['assigned_employee_id' => 'UNKNOWN-EMPLOYEE'])
            ->assertUnprocessable()->assertJsonValidationErrors('assigned_employee_id');
        $this->api($pm)->patchJson($url, ['priority' => 'critical'])
            ->assertUnprocessable()->assertJsonValidationErrors('priority');
        $this->api($pm)->patchJson($url, ['fo_maintenance_type_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors('fo_maintenance_type_id');
        $this->api($pm)->patchJson($url, ['scheduled_for' => 'not a date'])
            ->assertUnprocessable()->assertJsonValidationErrors('scheduled_for');
        $this->api($pm)->patchJson($url, ['scheduled_for' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('scheduled_for');
        $this->api($pm)->patchJson($url, ['scheduled_for' => '2030-01-10 08:00:00', 'due_at' => '2030-01-09 08:00:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('due_at');
        $this->api($pm)->patchJson($url, ['instructions' => str_repeat('x', 4001)])
            ->assertUnprocessable()->assertJsonValidationErrors('instructions');

        $order->refresh();
        self::assertSame('low', $order->priority);
        self::assertNull($order->assigned_employee_id);
        self::assertSame(MaintenanceWorkOrderStatus::PLANNED, $order->status);
    }

    public function test_planning_checks_due_date_against_the_stored_schedule_when_it_is_not_sent(): void
    {
        $a = $this->topology('A');
        $order = $this->order($a, extra: ['scheduled_for' => now()->addDays(10)]);

        $this->api($this->projectManager(broad: true))
            ->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", ['due_at' => now()->addDays(2)->toIso8601String()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('due_at');
    }

    public function test_scoped_project_manager_cannot_plan_a_foreign_client_order(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $order = $this->order($b, extra: ['priority' => 'low']);

        $this->api($this->projectManager($a['client']))
            ->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", ['priority' => 'high'])
            ->assertForbidden();

        self::assertSame('low', $order->fresh()->priority);
    }

    public function test_technician_viewer_and_client_cannot_plan_an_order(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee(withUser: false);
        $order = $this->order($a, MaintenanceWorkOrderStatus::ASSIGNED, $employee->id, ['priority' => 'low']);
        $users = [
            'technician (assignee)' => $this->technician($a['client'], $employee),
            'viewer' => $this->viewer(),
            'client' => $this->clientUser($a['client']),
        ];

        foreach ($users as $label => $user) {
            $this->api($user)
                ->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", ['priority' => 'high'])
                ->assertForbidden($label);
        }

        self::assertSame('low', $order->fresh()->priority);
    }

    // ── own assignment alone never plans ─────────────────────────────────────

    public function test_project_manager_assigned_to_a_foreign_client_order_can_see_and_execute_it_but_not_plan_or_return_it(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $employee = $this->employee(withUser: false);
        $pm = $this->projectManager($a['client'], employee: $employee);
        $assigned = $this->order($b, MaintenanceWorkOrderStatus::ASSIGNED, $employee->id, ['priority' => 'low']);
        $awaiting = $this->order($b, MaintenanceWorkOrderStatus::AWAITING_VALIDATION, $employee->id);

        $this->api($pm)->getJson(self::BASE.'/maintenance-work-orders/'.$assigned->id)->assertOk();
        self::assertContains($assigned->id, $this->ids($this->api($pm)->getJson(self::BASE.'/maintenance-work-orders')->assertOk()->json('data')));

        $this->api($pm)->patchJson(self::BASE."/maintenance-work-orders/{$assigned->id}/planning", ['priority' => 'high'])->assertForbidden();
        $this->api($pm)->postJson(self::BASE."/maintenance-work-orders/{$awaiting->id}/return", ['return_reason' => 'Redo'])->assertForbidden();

        self::assertSame('low', $assigned->fresh()->priority);
        self::assertSame(MaintenanceWorkOrderStatus::AWAITING_VALIDATION, $awaiting->fresh()->status);

        $this->api($pm)->postJson(self::BASE."/maintenance-work-orders/{$assigned->id}/start")->assertOk();
    }

    public function test_project_manager_without_clients_cannot_plan_or_return_even_his_own_assignment(): void
    {
        $a = $this->topology('A');
        $employee = $this->employee(withUser: false);
        $pm = $this->projectManager(employee: $employee);
        $assigned = $this->order($a, MaintenanceWorkOrderStatus::ASSIGNED, $employee->id, ['priority' => 'low']);
        $awaiting = $this->order($a, MaintenanceWorkOrderStatus::AWAITING_VALIDATION, $employee->id);

        $this->api($pm)->patchJson(self::BASE."/maintenance-work-orders/{$assigned->id}/planning", ['priority' => 'high'])->assertForbidden();
        $this->api($pm)->postJson(self::BASE."/maintenance-work-orders/{$awaiting->id}/return", ['return_reason' => 'Redo'])->assertForbidden();
    }

    public function test_convert_and_respond_ignore_assignment_and_need_the_client_scope(): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $employee = $this->employee(withUser: false);
        $pm = $this->projectManager($a['client'], employee: $employee);
        $request = $this->maintenanceRequest($b);
        $order = $this->order($b, MaintenanceWorkOrderStatus::ASSIGNED, $employee->id);
        $request->update(['work_order_id' => $order->id]);

        $this->api($pm)->postJson(self::BASE."/maintenance-requests/{$request->id}/convert")->assertForbidden();
        $this->api($pm)->patchJson(self::BASE."/maintenance-requests/{$request->id}/respond", ['status' => 'in_review'])->assertForbidden();

        self::assertSame('received', $request->fresh()->status->value);
    }

    // ── assignable employees ─────────────────────────────────────────────────

    public function test_assignable_employees_require_authentication(): void
    {
        $this->getJson(self::BASE.'/assignable-employees')->assertUnauthorized();
    }

    public function test_admin_and_project_managers_list_the_employees_with_an_active_user(): void
    {
        $withUser = $this->employee();
        $inactiveUser = $this->employee(withUser: false);
        UserFactory::new()->create(['employee_id' => $inactiveUser->id, 'is_active' => false]);
        $noUser = $this->employee(withUser: false);

        foreach ([$this->admin(), $this->projectManager(broad: true), $this->projectManager($this->topology('A')['client'])] as $user) {
            $response = $this->api($user)->getJson(self::BASE.'/assignable-employees')->assertOk();
            $ids = collect($response->json('data'))->pluck('id');

            self::assertTrue($response->json('success'));
            self::assertContains($withUser->id, $ids->all());
            self::assertNotContains($inactiveUser->id, $ids->all());
            self::assertNotContains($noUser->id, $ids->all());
        }
    }

    public function test_assignable_employee_payload_has_the_id_and_name(): void
    {
        $employee = Employee::create(['id' => 'ASSIGN-1', 'name' => 'Ann Assignable', 'fl_active' => true]);
        UserFactory::new()->create(['employee_id' => $employee->id]);

        $this->api($this->projectManager(broad: true))
            ->getJson(self::BASE.'/assignable-employees')
            ->assertOk()
            ->assertExactJson(['success' => true, 'data' => [['id' => 'ASSIGN-1', 'name' => 'Ann Assignable']]]);
    }

    public function test_inactive_employees_are_not_listed_but_can_still_be_assigned_by_id(): void
    {
        $a = $this->topology('A');
        $inactive = $this->employee();
        $inactive->update(['fl_active' => false]);
        $active = $this->employee();
        $pm = $this->projectManager(broad: true);

        $ids = collect($this->api($pm)->getJson(self::BASE.'/assignable-employees')->assertOk()->json('data'))->pluck('id')->all();

        self::assertContains($active->id, $ids);
        self::assertNotContains($inactive->id, $ids);

        // assertAssignableEmployee() is unchanged: assigning by id only needs an active user.
        $order = $this->order($a);
        $this->api($pm)->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", ['assigned_employee_id' => $inactive->id])->assertOk();
    }

    public function test_every_listed_employee_is_accepted_by_the_assignment_rule_and_nobody_else(): void
    {
        $a = $this->topology('A');
        $listed = [$this->employee(), $this->employee()];
        $rejected = $this->employee(withUser: false);
        $pm = $this->projectManager(broad: true);

        $ids = collect($this->api($pm)->getJson(self::BASE.'/assignable-employees')->assertOk()->json('data'))->pluck('id');
        self::assertEqualsCanonicalizing(collect($listed)->pluck('id')->all(), $ids->all());

        foreach ($ids as $id) {
            $order = $this->order($a);
            $this->api($pm)->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", ['assigned_employee_id' => $id])->assertOk();
        }
        $order = $this->order($a);
        $this->api($pm)->patchJson(self::BASE."/maintenance-work-orders/{$order->id}/planning", ['assigned_employee_id' => $rejected->id])
            ->assertUnprocessable();
    }

    public function test_assignable_employees_use_a_fixed_number_of_queries(): void
    {
        $pm = $this->projectManager(broad: true);
        foreach (range(1, 2) as $_) {
            $this->employee();
        }
        $count = function () use ($pm): int {
            $this->api($pm);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::BASE.'/assignable-employees')->assertOk();

            return count(DB::getQueryLog());
        };
        $few = $count();
        foreach (range(1, 6) as $_) {
            $this->employee();
        }

        self::assertSame($few, $count());
    }

    public function test_technician_viewer_and_client_cannot_list_assignable_employees(): void
    {
        $a = $this->topology('A');
        $users = [
            'technician' => $this->technician($a['client'], $this->employee(withUser: false)),
            'viewer' => $this->viewer(),
            'client' => $this->clientUser($a['client']),
        ];

        foreach ($users as $label => $user) {
            $this->api($user)->getJson(self::BASE.'/assignable-employees')->assertForbidden($label);
        }
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /** Authenticates the next request as $user (drops any guard cached from a previous request). */
    private function api(User $user): static
    {
        Auth::forgetGuards();

        return $this->withToken($user->createToken('b8-pm')->plainTextToken);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<int>
     */
    private function ids(array $rows): array
    {
        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    /**
     * @return list<int>
     */
    private function exportedIds(string $csv): array
    {
        $rows = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        array_shift($rows);

        return array_map(static fn (array $row): int => (int) $row[0], $rows);
    }

    private function admin(): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole('admin');
        $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));

        return $user;
    }

    /** A user with an internal role other than admin/project manager/technician. */
    private function internalUser(string $role, bool $broad = false, ?Employee $employee = null): User
    {
        $user = UserFactory::new()->create(['employee_id' => $employee?->id]);
        $user->assignRole($role);
        if ($broad) {
            $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        }

        return $user;
    }

    private function viewer(): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole('viewer');
        $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));

        return $user;
    }

    /** A project manager: broad access, or scoped to $client through fo_client_user. */
    private function projectManager(?FoClient $client = null, bool $broad = false, ?Employee $employee = null): User
    {
        $user = UserFactory::new()->create(['employee_id' => $employee?->id]);
        $user->assignRole('project_manager');
        if ($broad) {
            $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        }
        if ($client) {
            $user->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true]);
        }

        return $user;
    }

    private function technician(FoClient $client, Employee $employee): User
    {
        $user = UserFactory::new()->create(['employee_id' => $employee->id]);
        $user->assignRole('technician');
        $user->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true]);

        return $user;
    }

    private function clientUser(FoClient $client): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole('client');
        $user->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        return $user;
    }

    /** An employee, by default with an active application user (assignable). */
    private function employee(bool $withUser = true): Employee
    {
        $employee = Employee::create(['id' => 'B8PM-'.++$this->seq, 'name' => 'Employee '.$this->seq, 'fl_active' => true]);
        if ($withUser) {
            UserFactory::new()->create(['employee_id' => $employee->id]);
        }

        return $employee;
    }

    private function typeId(string $code): int
    {
        $existing = FoMaintenanceType::query()->where('code', $code)->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }

        $factory = FoMaintenanceType::factory();

        return (int) ($code === 'corrective' ? $factory->corrective() : $factory->preventive())->create()->id;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function order(
        array $topology,
        MaintenanceWorkOrderStatus $status = MaintenanceWorkOrderStatus::PLANNED,
        ?string $employeeId = null,
        array $extra = [],
        ?Model $maintainable = null,
    ): FoMaintenanceWorkOrder {
        return FoMaintenanceWorkOrder::factory()->forMaintainable($maintainable ?? $topology['luminaire'])->create(array_merge([
            'fo_maintenance_type_id' => $this->typeId('corrective'),
            'client_id' => $topology['client']->id,
            'assigned_employee_id' => $employeeId,
            'status' => $status,
            'scheduled_for' => now()->addDay(),
        ], $extra));
    }

    private function maintenanceRequest(array $topology): FoMaintenanceRequest
    {
        $this->typeId('corrective');

        return FoMaintenanceRequest::query()->create([
            'client_id' => $topology['client']->id,
            'reported_by_user_id' => $this->clientUser($topology['client'])->id,
            'source' => 'client_portal',
            'status' => 'received',
            'description' => 'The installation is not operating correctly.',
            'maintainable_type' => Luminaire::class,
            'maintainable_id' => $topology['luminaire']->id,
        ]);
    }

    /**
     * @return array{client: FoClient, complex: Complex, terrain: Terrain, structure: Structure, frame: LuminaireFrame, luminaire: Luminaire, board: ElectricalBoard}
     */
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

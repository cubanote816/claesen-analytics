<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Closure;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Modules\Cafca\Models\Employee;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Filament\Resources\MaintenanceWorkOrders\Pages\ViewMaintenanceWorkOrder;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenancePlan;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\FoMaintenanceWorkOrderEvent;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Notifications\WorkOrderVisitScheduledNotification;
use Modules\FieldOps\Services\MaintenanceEquipmentContextService;
use Modules\FieldOps\Services\MaintenanceWorkOrderService;
use Modules\FieldOps\Services\WorkOrderNotificationService;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-866 (B8c, S55, owner decision L61) — the system never tells the client about a visit
 * by itself. An admin or a project manager sends the notice by hand
 * (`POST /maintenance-work-orders/{id}/notify-client`, Filament «Avisar al cliente»), with an
 * optional own message. Contacts = users of the client through `fo_client_user` (active pivot,
 * `can_view`), active, role `client`; technicians assigned to the client in B2 share that
 * table and never receive the notice. The notice never carries the technician or any
 * internal text (client privacy). A date that is now or past is no visit to announce (L57).
 */
class MaintenanceB8ClientVisitNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/fieldops';

    /** Naive Europe/Brussels wall-clock times, the way the app stores and receives dates. */
    private const OLD_DATE = '2027-01-15 10:00:00';

    /** The pinned "now" of every test: dates before it are past, dates after it are upcoming. */
    private const NOW = '2027-01-01 08:00:00';

    private const BRAND = ' — Claesen Outdoor Lighting Platform';

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(self::NOW));
        Notification::fake();
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        foreach (['client', 'admin', 'super_admin', 'project_manager', 'technician', 'viewer', 'financial_manager', 'hr_manager'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    // ── no automatic notice (L61) ────────────────────────────────────────────

    /** @return array<string, array{string}> */
    public static function creators(): array
    {
        return ['admin' => ['admin'], 'project manager' => ['project_manager']];
    }

    #[DataProvider('creators')]
    public function test_creating_an_order_with_a_future_date_through_the_api_sends_nothing(string $role): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client']);
        $actor = $role === 'admin' ? $this->admin() : $this->projectManager();

        $this->api($actor)->postJson(self::BASE."/luminaires/{$a['luminaire']->id}/maintenance-work-orders", array_merge($this->payload(), ['priority' => 'high']))
            ->assertCreated();
        $this->api($actor)->postJson(self::BASE."/terrains/{$a['terrain']->id}/maintenance-work-orders", $this->payload())->assertCreated();
        $this->api($actor)->postJson(self::BASE."/luminaires/{$a['luminaire']->id}/maintenance-work-orders", array_merge($this->payload(), [
            'recurrence_unit' => 'months',
            'recurrence_interval' => 6,
        ]))->assertCreated();

        self::assertSame(1, FoMaintenancePlan::query()->count());
        $this->assertNothingAnnounced();
    }

    public function test_converting_a_request_sends_nothing_with_or_without_a_date(): void
    {
        $a = $this->topology('A');
        $reporter = $this->clientUser($a['client']);
        $this->contacts($a['client']);
        $this->typeId('corrective');
        $admin = $this->admin();

        foreach (['2027-03-10 09:00:00', null] as $date) {
            $request = FoMaintenanceRequest::query()->create([
                'client_id' => $a['client']->id,
                'reported_by_user_id' => $reporter->id,
                'source' => 'client_portal',
                'status' => 'received',
                'description' => 'The installation is not operating correctly.',
                'maintainable_type' => Luminaire::class,
                'maintainable_id' => $a['luminaire']->id,
            ]);

            $this->api($admin)
                ->postJson(self::BASE."/maintenance-requests/{$request->id}/convert", $date ? ['scheduled_for' => $date] : [])
                ->assertOk();
        }

        $this->assertNothingAnnounced();
    }

    public function test_the_due_order_generator_sends_nothing_and_a_dry_run_notifies_nobody(): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client']);
        $plan = FoMaintenancePlan::factory()->create([
            'maintainable_type' => Luminaire::class,
            'maintainable_id' => $a['luminaire']->id,
            'client_id' => $a['client']->id,
            'fo_maintenance_type_id' => $this->typeId('preventive'),
            'next_due_at' => now()->subDay(),
        ]);

        self::assertSame(1, app(MaintenanceWorkOrderService::class)->generateDueOrders(true));
        self::assertSame(1, app(MaintenanceWorkOrderService::class)->generateDueOrders());

        self::assertSame(1, $plan->workOrders()->count());
        $this->assertNothingAnnounced();
    }

    public function test_executing_an_order_on_the_spot_sends_nothing(): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client']);
        $employee = Employee::create(['id' => 'B8C-SELF', 'name' => 'Self Executor', 'fl_active' => true]);

        $this->api($this->projectManager(employee: $employee))->postJson(self::BASE."/luminaires/{$a['luminaire']->id}/maintenance-work-orders/execute", [
            'fo_maintenance_type_id' => $this->typeId('corrective'),
            'priority' => 'high',
            'solution_applied' => 'Reseated connector and tested output',
        ])->assertCreated()->assertJsonPath('data.status', 'completed');

        $this->assertNothingAnnounced();
    }

    public function test_changing_the_planning_sends_nothing_whatever_changes(): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client']);
        $order = $this->order($a, ['scheduled_for' => Carbon::parse(self::OLD_DATE)]);
        $url = self::BASE."/maintenance-work-orders/{$order->id}/planning";
        $admin = $this->admin();

        $this->api($admin)->patchJson($url, ['scheduled_for' => '2027-07-20 14:00:00'])->assertOk();
        $this->api($admin)->patchJson($url, ['scheduled_for' => '2026-12-31 10:00:00'])->assertOk();
        $this->api($admin)->patchJson($url, ['scheduled_for' => '2027-08-03 09:00:00', 'priority' => 'urgent', 'instructions' => 'Bring the lift'])->assertOk();
        $this->api($this->projectManager($a['client']))->patchJson($url, ['scheduled_for' => '2027-09-01 09:00:00'])->assertOk();

        // The service the way Filament calls it (every planning field, the date as a Carbon).
        $service = app(MaintenanceWorkOrderService::class);
        $service->updatePlanning($order->fresh(), [
            'fo_maintenance_type_id' => $order->fo_maintenance_type_id,
            'assigned_employee_id' => null,
            'scheduled_for' => Carbon::parse('2027-10-02 09:30:00'),
            'due_at' => null,
            'priority' => 'low',
            'problem_description' => 'Edited',
            'instructions' => 'Edited',
        ], $admin->id);

        self::assertTrue(Carbon::parse('2027-10-02 09:30:00')->equalTo($order->fresh()->scheduled_for));
        $this->assertNothingAnnounced();
    }

    // ── POST /maintenance-work-orders/{id}/notify-client: access ─────────────

    public function test_the_notice_requires_authentication(): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client']);
        $order = $this->order($a);

        $this->postJson(self::BASE."/maintenance-work-orders/{$order->id}/notify-client")->assertUnauthorized();

        $this->assertNothingAnnounced();
    }

    /** @return array<string, array{string}> */
    public static function senders(): array
    {
        return [
            'admin' => ['admin'],
            'super admin' => ['super_admin'],
            'project manager with every client' => ['pm_broad'],
            'project manager of the client' => ['pm_scoped'],
        ];
    }

    #[DataProvider('senders')]
    public function test_admins_and_project_managers_in_scope_notify_exactly_the_client_contacts(string $kind): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $contacts = $this->contacts($a['client']);
        $excluded = $this->excludedUsers($a, $b);
        $order = $this->order($a, ['scheduled_for' => Carbon::parse('2027-07-20 14:00:00')]);
        $sender = match ($kind) {
            'admin' => $this->admin(),
            'super_admin' => $this->userWithRole('super_admin', broad: true),
            'pm_broad' => $this->projectManager(),
            'pm_scoped' => $this->projectManager($a['client'], broad: false),
        };

        $this->notify($sender, $order)
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'data' => [
                    'sent_at' => Carbon::parse(self::NOW)->toIso8601String(),
                    'scheduled_for' => $order->fresh()->scheduled_for->toIso8601String(),
                    'recipients_count' => count($contacts),
                ],
            ]);

        foreach ($contacts as $contact) {
            Notification::assertSentToTimes($contact, WorkOrderVisitScheduledNotification::class, 1);
            $data = $this->captured($contact)['notification']->toDatabase($contact);
            self::assertSame('planned', $data['viewData']['event']);
            self::assertSame($order->id, $data['viewData']['work_order_id']);
        }
        foreach ($excluded as $label => $user) {
            Notification::assertNotSentTo($user, WorkOrderVisitScheduledNotification::class, $label);
        }
        Notification::assertSentTimes(WorkOrderVisitScheduledNotification::class, count($contacts));
    }

    /** @return array<string, array{string}> */
    public static function forbiddenRoles(): array
    {
        return [
            'technician assigned to the order' => ['technician'],
            'viewer' => ['viewer'],
            'financial manager' => ['financial_manager'],
            'hr manager' => ['hr_manager'],
            'client contact' => ['client'],
            'project manager of another client' => ['pm_foreign'],
            'project manager assigned to an order of a client he has not' => ['pm_assigned_foreign'],
        ];
    }

    #[DataProvider('forbiddenRoles')]
    public function test_everyone_else_gets_403_and_nothing_is_sent_or_recorded(string $kind): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $this->contacts($a['client']);
        $employee = Employee::create(['id' => 'B8C-ASSIGNED', 'name' => 'Assigned', 'fl_active' => true]);
        $order = $this->order($a, ['assigned_employee_id' => $employee->id, 'status' => MaintenanceWorkOrderStatus::ASSIGNED]);
        $user = match ($kind) {
            'technician' => $this->technician($a['client'], $employee),
            'client' => $this->clientUser($a['client']),
            'pm_foreign' => $this->projectManager($b['client']),
            'pm_assigned_foreign' => $this->projectManager($b['client'], employee: $employee),
            default => $this->userWithRole($kind, broad: true),
        };

        $this->notify($user, $order)->assertForbidden();

        $this->assertNothingAnnounced();
        self::assertSame(MaintenanceWorkOrderStatus::ASSIGNED, $order->fresh()->status);
    }

    /** @return array<string, array{string}> */
    public static function actorsTheServiceRefuses(): array
    {
        return [
            'technician' => ['technician'],
            'viewer' => ['viewer'],
            'project manager of another client' => ['pm_foreign'],
        ];
    }

    #[DataProvider('actorsTheServiceRefuses')]
    public function test_the_service_itself_refuses_an_actor_who_may_not_plan_the_order(string $kind): void
    {
        $a = $this->topology('A');
        $b = $this->topology('B');
        $this->contacts($a['client']);
        $employee = Employee::create(['id' => 'B8C-SVC', 'name' => 'Svc', 'fl_active' => true]);
        $order = $this->order($a, ['assigned_employee_id' => $employee->id, 'status' => MaintenanceWorkOrderStatus::ASSIGNED]);
        $actor = match ($kind) {
            'technician' => $this->technician($a['client'], $employee),
            'viewer' => $this->userWithRole('viewer', broad: true),
            'pm_foreign' => $this->projectManager($b['client']),
        };

        try {
            app(MaintenanceWorkOrderService::class)->notifyClient($order, $actor, 'Hello');
            self::fail('The service accepted an actor who may not plan the order.');
        } catch (AuthorizationException) {
            // expected: refused before any validation side effect, send or event
        }

        $this->assertNothingAnnounced();
    }

    public function test_the_service_refuses_before_validating_the_order(): void
    {
        $a = $this->topology('A');
        $order = $this->order($a, ['status' => MaintenanceWorkOrderStatus::COMPLETED]);

        $this->expectException(AuthorizationException::class);

        app(MaintenanceWorkOrderService::class)->notifyClient($order, $this->userWithRole('viewer', broad: true));
    }

    public function test_the_service_accepts_an_admin_called_directly(): void
    {
        $a = $this->topology('A');
        $contacts = $this->contacts($a['client'], 2);
        $order = $this->order($a);
        $admin = $this->admin();

        $notice = app(MaintenanceWorkOrderService::class)->notifyClient($order, $admin, 'Direct');

        self::assertSame(2, $notice['recipients_count']);
        Notification::assertSentToTimes($contacts[0], WorkOrderVisitScheduledNotification::class, 1);
        self::assertSame($admin->id, $this->noticeEvents($order)->sole()->actor_user_id);
    }

    // ── 422: nothing to announce ─────────────────────────────────────────────

    /** @return array<string, array{MaintenanceWorkOrderStatus}> */
    public static function announceableStatuses(): array
    {
        return [
            'planned' => [MaintenanceWorkOrderStatus::PLANNED],
            'assigned' => [MaintenanceWorkOrderStatus::ASSIGNED],
            'in progress' => [MaintenanceWorkOrderStatus::IN_PROGRESS],
        ];
    }

    #[DataProvider('announceableStatuses')]
    public function test_planned_assigned_and_in_progress_orders_can_be_announced(MaintenanceWorkOrderStatus $status): void
    {
        $a = $this->topology('A');
        [$contact] = $this->contacts($a['client'], 1);
        $order = $this->order($a, ['status' => $status]);

        $this->notify($this->admin(), $order)->assertOk()->assertJsonPath('data.recipients_count', 1);

        Notification::assertSentToTimes($contact, WorkOrderVisitScheduledNotification::class, 1);
    }

    /** @return array<string, array{MaintenanceWorkOrderStatus}> */
    public static function closedStatuses(): array
    {
        return [
            'awaiting validation' => [MaintenanceWorkOrderStatus::AWAITING_VALIDATION],
            'completed' => [MaintenanceWorkOrderStatus::COMPLETED],
            'cancelled' => [MaintenanceWorkOrderStatus::CANCELLED],
        ];
    }

    #[DataProvider('closedStatuses')]
    public function test_an_order_that_is_not_open_for_a_visit_cannot_be_announced(MaintenanceWorkOrderStatus $status): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client']);
        $order = $this->order($a, ['status' => $status]);

        $this->notify($this->admin(), $order)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['status']])
            ->assertJsonPath('errors.status.0', 'Only planned, assigned or in-progress work orders can be announced to the client.');

        $this->assertNothingAnnounced();
    }

    /** @return array<string, array{string, string}> */
    public static function datesThatAreNotUpcoming(): array
    {
        return [
            'in the past' => ['2026-12-31 10:00:00', 'The scheduled date has already passed, so there is no visit to announce.'],
            'now' => [self::NOW, 'The scheduled date has already passed, so there is no visit to announce.'],
        ];
    }

    #[DataProvider('datesThatAreNotUpcoming')]
    public function test_an_order_whose_date_is_now_or_past_cannot_be_announced(string $scheduledFor, string $message): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client']);
        $order = $this->order($a, ['scheduled_for' => Carbon::parse($scheduledFor)]);

        $this->notify($this->admin(), $order)
            ->assertUnprocessable()
            ->assertJsonPath('errors.scheduled_for.0', $message);

        $this->assertNothingAnnounced();
    }

    public function test_a_client_without_active_contacts_cannot_be_announced_to(): void
    {
        $a = $this->topology('A');
        $this->technician($a['client'], Employee::create(['id' => 'B8C-NOCONTACT', 'name' => 'T', 'fl_active' => true]));
        $this->clientUser($a['client'], pivot: ['is_active' => false]);
        $this->clientUser($this->topology('B')['client']);
        $order = $this->order($a);

        $this->notify($this->admin(), $order)
            ->assertUnprocessable()
            ->assertJsonPath('errors.client.0', 'This client has no active contacts to notify.');

        $this->assertNothingAnnounced();
    }

    public function test_the_validation_messages_follow_the_request_language(): void
    {
        $a = $this->topology('A');
        $closed = $this->order($a, ['status' => MaintenanceWorkOrderStatus::COMPLETED]);
        $past = $this->order($a, ['scheduled_for' => Carbon::parse('2026-12-31 10:00:00')]);
        $open = $this->order($a);
        $admin = $this->admin();

        foreach (['nl', 'fr', 'de'] as $locale) {
            foreach ([[$closed, 'status', 'notice_status'], [$past, 'scheduled_for', 'notice_date_past'], [$open, 'client', 'notice_no_contacts']] as [$order, $field, $key]) {
                $message = trans("fieldops::resource.work_orders.validation.{$key}", [], $locale);
                self::assertNotSame("fieldops::resource.work_orders.validation.{$key}", $message);

                $this->notify($admin, $order, headers: ['Accept-Language' => $locale])
                    ->assertUnprocessable()
                    ->assertJsonPath("errors.{$field}.0", $message);
            }
        }
        $this->assertNothingAnnounced();
    }

    /** @return array<string, array{mixed}> */
    public static function invalidMessages(): array
    {
        return [
            'longer than 1000 characters' => [str_repeat('a', 1001)],
            'not a string' => [['nested' => 'value']],
        ];
    }

    #[DataProvider('invalidMessages')]
    public function test_an_invalid_message_is_rejected_and_nothing_is_sent(mixed $message): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client']);
        $order = $this->order($a);

        $this->notify($this->admin(), $order, ['message' => $message])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message']);

        $this->assertNothingAnnounced();
    }

    public function test_a_message_of_exactly_1000_characters_is_accepted(): void
    {
        $a = $this->topology('A');
        [$contact] = $this->contacts($a['client'], 1);
        $order = $this->order($a);

        $this->notify($this->admin(), $order, ['message' => str_repeat('é', 1000)])->assertOk();

        self::assertSame(str_repeat('é', 1000), $this->captured($contact)['notification']->toDatabase($contact)['viewData']['message']);
    }

    // ── planned / rescheduled / reminder ─────────────────────────────────────

    public function test_the_first_notice_is_planned_and_a_new_date_is_rescheduled_with_the_old_and_new_date(): void
    {
        $a = $this->topology('A');
        [$contact] = $this->contacts($a['client'], 1);
        $order = $this->order($a, ['scheduled_for' => Carbon::parse(self::OLD_DATE)]);
        $admin = $this->admin();

        $this->notify($admin, $order)->assertOk();
        $first = $this->captured($contact)['notification']->toDatabase($contact);
        self::assertSame('planned', $first['viewData']['event']);
        self::assertNull($first['viewData']['previous_scheduled_for']);

        $order->update(['scheduled_for' => Carbon::parse('2027-07-20 14:00:00')]);
        $this->notify($admin, $order)->assertOk();

        Notification::assertSentToTimes($contact, WorkOrderVisitScheduledNotification::class, 2);
        $second = $this->captured($contact)['notification']->toDatabase($contact);
        self::assertSame('rescheduled', $second['viewData']['event']);
        self::assertSame(Carbon::parse(self::OLD_DATE)->toIso8601String(), $second['viewData']['previous_scheduled_for']);
        $text = $this->mailText($this->renderedMail($contact));
        self::assertStringContainsString('20/07/2027 14:00', $text, 'new date, Brussels summer time');
        self::assertStringContainsString('15/01/2027 10:00', $text, 'old date, Brussels winter time');
    }

    public function test_sending_again_for_the_same_date_is_a_planned_reminder(): void
    {
        $a = $this->topology('A');
        [$contact] = $this->contacts($a['client'], 1);
        $order = $this->order($a, ['scheduled_for' => Carbon::parse(self::OLD_DATE)]);
        $admin = $this->admin();

        $this->notify($admin, $order)->assertOk();
        $this->notify($admin, $order)->assertOk();

        Notification::assertSentToTimes($contact, WorkOrderVisitScheduledNotification::class, 2);
        foreach (Notification::sentNotifications()[User::class][(string) $contact->id][WorkOrderVisitScheduledNotification::class] as $sent) {
            self::assertSame('planned', $sent['notification']->toDatabase($contact)['viewData']['event']);
        }
        self::assertSame(2, $this->noticeEvents($order)->count());
    }

    public function test_the_comparison_uses_the_latest_notice_not_the_first(): void
    {
        $a = $this->topology('A');
        [$contact] = $this->contacts($a['client'], 1);
        $order = $this->order($a, ['scheduled_for' => Carbon::parse(self::OLD_DATE)]);
        $admin = $this->admin();

        $this->notify($admin, $order)->assertOk();
        $order->update(['scheduled_for' => Carbon::parse('2027-07-20 14:00:00')]);
        $this->notify($admin, $order)->assertOk();
        $this->notify($admin, $order)->assertOk();

        $events = array_map(
            fn (array $sent): string => $sent['notification']->toDatabase($contact)['viewData']['event'],
            Notification::sentNotifications()[User::class][(string) $contact->id][WorkOrderVisitScheduledNotification::class],
        );
        self::assertSame(['planned', 'rescheduled', 'planned'], $events);
    }

    public function test_a_previous_date_in_another_zone_is_shown_in_brussels_time(): void
    {
        $a = $this->topology('A');
        $order = $this->order($a, ['scheduled_for' => Carbon::parse('2027-07-20 14:00:00')]);
        $contact = $this->clientUser($a['client']);

        $notification = new WorkOrderVisitScheduledNotification($order, 'rescheduled', Carbon::parse('2027-01-15 09:00:00 UTC'));
        $data = $notification->toDatabase($contact);

        self::assertStringContainsString('15/01/2027 10:00', $data['body']);
        self::assertStringContainsString('20/07/2027 14:00', $data['body']);
        self::assertSame('2027-01-15T09:00:00+00:00', $data['viewData']['previous_scheduled_for']);
    }

    // ── content, message, privacy, channels, locales ─────────────────────────

    /** @return array<string, array{string}> */
    public static function equipmentKeys(): array
    {
        return [
            'luminaire' => ['luminaire'],
            'electrical board' => ['board'],
            'structure' => ['structure'],
            'terrain' => ['terrain'],
        ];
    }

    #[DataProvider('equipmentKeys')]
    public function test_every_equipment_type_announces_the_visit_with_its_site_and_label(string $key): void
    {
        $a = $this->topology('A');
        [$contact] = $this->contacts($a['client'], 1);
        $equipment = $a[$key];
        $order = $this->order($a, ['scheduled_for' => Carbon::parse('2027-07-20 14:00:00')], $equipment);

        $this->notify($this->admin(), $order)->assertOk();

        Notification::assertSentToTimes($contact, WorkOrderVisitScheduledNotification::class, 1);
        $label = $this->withLocale($this->captured($contact)['locale'] ?? config('app.locale'), fn (): string => app(MaintenanceEquipmentContextService::class)->equipmentLabel($equipment));
        $text = $this->mailText($this->renderedMail($contact));

        self::assertStringContainsString('A site', $text);
        self::assertStringContainsString($label, $text);
        self::assertStringContainsString('20/07/2027 14:00', $text);
    }

    public function test_the_notice_links_the_request_the_order_came_from_and_otherwise_the_portal_home(): void
    {
        $a = $this->topology('A');
        $reporter = $this->clientUser($a['client']);
        $this->typeId('corrective');
        $request = FoMaintenanceRequest::query()->create([
            'client_id' => $a['client']->id,
            'reported_by_user_id' => $reporter->id,
            'source' => 'client_portal',
            'status' => 'received',
            'description' => 'The installation is not operating correctly.',
            'maintainable_type' => Luminaire::class,
            'maintainable_id' => $a['luminaire']->id,
        ]);
        $admin = $this->admin();
        $orderId = $this->api($admin)->postJson(self::BASE."/maintenance-requests/{$request->id}/convert", ['scheduled_for' => '2027-03-10 09:00:00'])->assertOk()->json('work_order_id');
        $portal = rtrim((string) config('fieldops.client_portal_url'), '/');

        $this->notify($admin, FoMaintenanceWorkOrder::query()->findOrFail($orderId))->assertOk();
        self::assertSame("{$portal}/requests/{$request->id}", $this->renderedMail($reporter)->actionUrl);
        self::assertSame("{$portal}/requests/{$request->id}", $this->captured($reporter)['notification']->toDatabase($reporter)['viewData']['url']);

        $plain = $this->order($a);
        $this->notify($admin, $plain)->assertOk();
        self::assertSame($portal, $this->renderedMail($reporter)->actionUrl);
    }

    public function test_the_optional_message_travels_in_the_mail_and_the_database_payload_escaped(): void
    {
        $a = $this->topology('A');
        $contact = $this->clientUser($a['client'], ['language' => 'en']);
        $order = $this->order($a);
        $message = 'Please open the gate <script>alert(1)</script> & keep the dog inside.';

        $this->notify($this->admin(), $order, ['message' => $message])->assertOk();

        $notification = $this->captured($contact)['notification'];
        self::assertSame($message, $notification->toDatabase($contact)['viewData']['message']);
        $mail = $this->renderedMail($contact);
        self::assertStringContainsString("Message: {$message}", $this->mailText($mail));
        $html = (string) $mail->render();
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_the_database_body_ends_with_the_message_when_there_is_one_and_is_unchanged_without_it(): void
    {
        $a = $this->topology('A');
        $contact = $this->clientUser($a['client'], ['language' => 'en']);
        $admin = $this->admin();
        $base = 'A maintenance visit has been planned for your installation on 15/01/2027 10:00.';
        $withMessage = $this->order($a, ['scheduled_for' => Carbon::parse(self::OLD_DATE)]);
        $without = $this->order($a, ['scheduled_for' => Carbon::parse(self::OLD_DATE)]);

        $this->notify($admin, $withMessage, ['message' => "Please open the gate <b>early</b>.\nThanks"])->assertOk();
        $this->notify($admin, $without)->assertOk();

        [$first, $second] = array_values(Notification::sentNotifications()[User::class][(string) $contact->id][WorkOrderVisitScheduledNotification::class]);
        $sent = $this->withLocale('en', fn (): array => $first['notification']->toDatabase($contact));
        self::assertSame("{$base}\n\nMessage: Please open the gate <b>early</b>.\nThanks", $sent['body']);
        self::assertSame("Please open the gate <b>early</b>.\nThanks", $sent['viewData']['message']);
        $mail = $this->withLocale('en', fn (): MailMessage => $first['notification']->toMail($contact));
        self::assertSame($base, $mail->introLines[0], 'the mail keeps the plain body and its own message line');
        self::assertSame('Message: Please open the gate <b>early</b>. Thanks', $mail->introLines[3]);

        $plain = $this->withLocale('en', fn (): array => $second['notification']->toDatabase($contact));
        self::assertSame($base, $plain['body']);
        self::assertNull($plain['viewData']['message']);
    }

    public function test_without_a_message_the_notice_has_no_message_line_and_a_null_payload_message(): void
    {
        $a = $this->topology('A');
        $contact = $this->clientUser($a['client'], ['language' => 'en']);
        $admin = $this->admin();

        $this->notify($admin, $this->order($a))->assertOk();
        $this->notify($admin, $this->order($a), ['message' => '   '])->assertOk();

        foreach (Notification::sentNotifications()[User::class][(string) $contact->id][WorkOrderVisitScheduledNotification::class] as $sent) {
            self::assertNull($sent['notification']->toDatabase($contact)['viewData']['message']);
            $text = $this->withLocale($sent['locale'] ?? 'en', fn (): string => $this->mailText($sent['notification']->toMail($contact)));
            self::assertStringNotContainsString('Message:', $text);
        }
    }

    public function test_the_notice_carries_no_technician_and_no_internal_text(): void
    {
        $a = $this->topology('A');
        [$contact] = $this->contacts($a['client'], 1);
        $employee = Employee::create(['id' => 'B8C-TECH', 'name' => 'Zorro Technicus', 'fl_active' => true]);
        UserFactory::new()->create(['employee_id' => $employee->id, 'name' => 'Zorro Technicus', 'email' => 'zorro.tech@example.test']);
        $order = $this->order($a, [
            'assigned_employee_id' => $employee->id,
            'status' => MaintenanceWorkOrderStatus::ASSIGNED,
            'instructions' => 'SECRET-INSTRUCTION use the back gate',
            'problem_description' => 'SECRET-PROBLEM internal diagnosis',
        ]);

        $this->notify($this->admin(), $order)->assertOk();

        Notification::assertSentToTimes($contact, WorkOrderVisitScheduledNotification::class, 1);
        $notification = $this->captured($contact)['notification'];
        $mail = $this->renderedMail($contact);
        $everything = json_encode([$notification->toDatabase($contact), $mail->subject, $mail->greeting, $mail->introLines, $mail->outroLines, $mail->actionText, $mail->actionUrl]);

        foreach (['Zorro', 'Technicus', 'zorro.tech@example.test', 'B8C-TECH', 'SECRET-INSTRUCTION', 'SECRET-PROBLEM', 'assigned_employee', 'instructions'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, (string) $everything, $forbidden);
        }
        self::assertSame($order->id, $notification->toDatabase($contact)['viewData']['work_order_id']);
    }

    public function test_the_notice_is_rendered_in_dutch_and_english_by_recipient_preference(): void
    {
        $a = $this->topology('A');
        $nl = $this->clientUser($a['client'], ['language' => 'nl', 'name' => 'Nora']);
        $en = $this->clientUser($a['client'], ['language' => 'en', 'name' => 'Emma']);
        $order = $this->order($a, ['scheduled_for' => Carbon::parse(self::OLD_DATE)]);
        $admin = $this->admin();

        $this->notify($admin, $order, ['message' => 'Tot dan'])->assertOk();

        self::assertSame('nl', $this->captured($nl)['locale']);
        self::assertSame('en', $this->captured($en)['locale']);
        $label = app(MaintenanceEquipmentContextService::class)->equipmentLabel($a['luminaire']);

        $mail = $this->renderedMail($nl);
        self::assertSame('Onderhoudsbezoek gepland'.self::BRAND, $mail->subject);
        self::assertSame('Hallo Nora,', $mail->greeting);
        self::assertSame([
            'Er is een onderhoudsbezoek gepland voor uw installatie op 15/01/2027 10:00.',
            'Locatie: A site',
            "Onderdeel: {$label}",
            'Bericht: Tot dan',
        ], array_slice($mail->introLines, 0, 4));
        self::assertSame('Klantenportaal openen', $mail->actionText);
        self::assertSame('Onderhoudsbezoek gepland', $this->withLocale('nl', fn (): array => $this->captured($nl)['notification']->toDatabase($nl))['title']);

        $mail = $this->renderedMail($en);
        self::assertSame('Maintenance visit planned'.self::BRAND, $mail->subject);
        self::assertSame('Hello Emma,', $mail->greeting);
        self::assertSame([
            'A maintenance visit has been planned for your installation on 15/01/2027 10:00.',
            'Site: A site',
            "Equipment: {$label}",
            'Message: Tot dan',
        ], array_slice($mail->introLines, 0, 4));
        self::assertSame('Open the client portal', $mail->actionText);

        $order->update(['scheduled_for' => Carbon::parse('2027-07-20 14:00:00')]);
        $this->notify($admin, $order)->assertOk();
        $resched = collect(Notification::sentNotifications()[User::class][(string) $nl->id][WorkOrderVisitScheduledNotification::class])->last();
        $mail = $this->withLocale('nl', fn (): MailMessage => $resched['notification']->toMail($nl));
        self::assertSame('Onderhoudsbezoek verplaatst'.self::BRAND, $mail->subject);
        self::assertStringContainsString('van 15/01/2027 10:00 naar 20/07/2027 14:00', $this->mailText($mail));
        $resched = collect(Notification::sentNotifications()[User::class][(string) $en->id][WorkOrderVisitScheduledNotification::class])->last();
        $mail = $this->withLocale('en', fn (): MailMessage => $resched['notification']->toMail($en));
        self::assertSame('Maintenance visit rescheduled'.self::BRAND, $mail->subject);
        self::assertStringContainsString('from 15/01/2027 10:00 to 20/07/2027 14:00', $this->mailText($mail));
    }

    public function test_the_channels_follow_the_user_preferences(): void
    {
        $a = $this->topology('A');
        $order = $this->order($a);
        $notification = new WorkOrderVisitScheduledNotification($order, 'planned');
        $both = UserFactory::new()->create();
        $mailOnly = UserFactory::new()->create(['preferences_data' => ['notifications' => ['fieldopsDatabase' => false]]]);
        $databaseOnly = UserFactory::new()->create(['preferences_data' => ['notifications' => ['fieldopsEmail' => false]]]);
        $noEmail = UserFactory::new()->create(['email' => '']);

        self::assertSame(['database', 'mail'], $notification->via($both));
        self::assertSame(['mail'], $notification->via($mailOnly));
        self::assertSame(['database'], $notification->via($databaseOnly));
        self::assertSame(['database'], $notification->via($noEmail));
        self::assertTrue($notification instanceof ShouldQueue);
        self::assertTrue($notification->afterCommit);
    }

    public function test_every_notice_key_exists_in_all_four_languages_with_the_same_placeholders(): void
    {
        $load = fn (string $locale): array => Arr::dot(require base_path("Modules/FieldOps/lang/{$locale}/resource.php"));
        $noticeKeys = [
            'work_orders.actions.notify_client',
            'work_orders.actions.notify_client_description',
            'work_orders.fields.notice_message',
            'work_orders.fields.notice_message_help',
            'work_orders.notifications.client_notified',
            'work_orders.notifications.client_not_notified',
            'work_orders.validation.notice_status',
            'work_orders.validation.notice_date_past',
            'work_orders.validation.notice_no_contacts',
            'work_orders.events.client_notified',
        ];
        $keys = fn (array $flat): array => array_values(array_filter(array_keys($flat), fn (string $key): bool => str_starts_with($key, 'client_visit_notifications.')));
        $placeholders = function (string $text): array {
            preg_match_all('/:[a-z_]+/', $text, $matches);
            sort($matches[0]);

            return $matches[0];
        };

        $en = $load('en');
        $reference = [...$keys($en), ...$noticeKeys];
        self::assertContains('client_visit_notifications.message', $reference);
        foreach (['nl', 'fr', 'de'] as $locale) {
            $flat = $load($locale);
            self::assertEqualsCanonicalizing($keys($en), $keys($flat), "keys of {$locale}");
            foreach ($reference as $key) {
                self::assertArrayHasKey($key, $en, "en {$key}");
                self::assertArrayHasKey($key, $flat, "{$locale} {$key}");
                self::assertNotSame('', trim((string) $flat[$key]), "{$locale} {$key}");
                self::assertSame($placeholders($en[$key]), $placeholders($flat[$key]), "{$locale} {$key}");
            }
        }
    }

    // ── audit and work order payload ─────────────────────────────────────────

    public function test_each_notice_is_recorded_as_an_event_with_the_sender_and_the_summary(): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client'], 3);
        $order = $this->order($a, ['scheduled_for' => Carbon::parse('2027-07-20 14:00:00'), 'status' => MaintenanceWorkOrderStatus::ASSIGNED]);
        $admin = $this->admin();
        $pm = $this->projectManager($a['client']);

        $this->notify($admin, $order, ['message' => 'See you then'])->assertOk();
        $this->notify($pm, $order)->assertOk();

        $events = $this->noticeEvents($order);
        self::assertCount(2, $events);
        [$first, $second] = [$events[0], $events[1]];
        self::assertSame($admin->id, $first->actor_user_id);
        self::assertSame($pm->id, $second->actor_user_id);
        self::assertSame('assigned', $first->from_status);
        self::assertSame('assigned', $first->to_status);
        self::assertTrue(Carbon::parse(self::NOW)->equalTo($first->occurred_at));
        self::assertSame($order->fresh()->scheduled_for->toIso8601String(), $first->data['scheduled_for']);
        self::assertSame(3, $first->data['recipients_count']);
        self::assertTrue($first->data['has_message']);
        self::assertSame('See you then', $first->data['message'], 'events already keep free text (return and cancellation reasons)');
        self::assertFalse($second->data['has_message']);
        self::assertNull($second->data['message']);
    }

    public function test_a_rejected_notice_records_no_event(): void
    {
        $a = $this->topology('A');
        $order = $this->order($a);

        $this->notify($this->admin(), $order)->assertUnprocessable();
        $this->notify($this->admin(), $order, ['message' => str_repeat('a', 1001)])->assertUnprocessable();

        self::assertSame(0, $this->noticeEvents($order)->count());
        self::assertSame(0, DB::table('fo_maintenance_work_order_events')->where('event_type', 'client_notified')->count());
    }

    public function test_the_work_order_exposes_the_latest_client_notice_and_is_null_without_one(): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client'], 1);
        $order = $this->order($a, ['scheduled_for' => Carbon::parse(self::OLD_DATE)]);
        $admin = $this->admin();
        $pm = $this->projectManager($a['client']);

        $this->api($admin)->getJson(self::BASE."/maintenance-work-orders/{$order->id}")->assertOk()->assertJsonPath('data.client_notice', null);

        $this->notify($admin, $order)->assertOk();
        $order->update(['scheduled_for' => Carbon::parse('2027-07-20 14:00:00')]);
        $this->travelTo(Carbon::parse(self::NOW)->addDay());
        $this->notify($pm, $order)->assertOk();

        $this->api($admin)->getJson(self::BASE."/maintenance-work-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.client_notice', [
                'sent_at' => Carbon::parse(self::NOW)->addDay()->toIso8601String(),
                'scheduled_for' => $order->fresh()->scheduled_for->toIso8601String(),
                'sent_by_user_id' => $pm->id,
            ])
            ->assertJsonPath('data.events.1.type', 'client_notified');
    }

    public function test_the_list_exposes_client_notice_without_extra_queries_per_order(): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client'], 1);
        $admin = $this->admin();
        $count = function () use ($admin): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->api($admin)->getJson(self::BASE.'/maintenance-work-orders')->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $one = $this->order($a);
        $this->notify($admin, $one)->assertOk();
        $few = $count();
        foreach (range(1, 5) as $i) {
            $this->notify($admin, $this->order($a))->assertOk();
        }

        self::assertSame($few, $count());
        $rows = $this->api($admin)->getJson(self::BASE.'/maintenance-work-orders')->assertOk()->json('data');
        self::assertCount(6, $rows);
        foreach ($rows as $row) {
            self::assertSame($admin->id, $row['client_notice']['sent_by_user_id']);
        }
        $none = $this->order($a, ['scheduled_for' => now()->addDays(9)]);
        $row = collect($this->api($admin)->getJson(self::BASE.'/maintenance-work-orders')->json('data'))->firstWhere('id', $none->id);
        self::assertNull($row['client_notice']);
    }

    // ── Filament: «Avisar al cliente» ────────────────────────────────────────

    public function test_the_filament_action_notifies_the_contacts_with_the_message_and_records_the_sender(): void
    {
        $a = $this->topology('A');
        $contacts = $this->contacts($a['client'], 2);
        $order = $this->order($a, ['scheduled_for' => Carbon::parse('2027-07-20 14:00:00')]);
        $admin = $this->userWithRole('super_admin', broad: true);
        $this->actingAs($admin);

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $order->getKey()])
            ->assertActionVisible('notifyClient')
            ->assertActionExists('notifyClient', fn ($action): bool => $action->getLabel() === 'Notify client')
            ->callAction('notifyClient', ['message' => 'Filament message'])
            ->assertHasNoActionErrors()
            ->assertNotified('The client has been notified. Contacts reached: 2.');

        foreach ($contacts as $contact) {
            Notification::assertSentToTimes($contact, WorkOrderVisitScheduledNotification::class, 1);
            self::assertSame('Filament message', $this->captured($contact)['notification']->toDatabase($contact)['viewData']['message']);
        }
        self::assertSame($admin->id, $this->noticeEvents($order)->sole()->actor_user_id);
    }

    public function test_the_filament_action_works_without_a_message(): void
    {
        $a = $this->topology('A');
        [$contact] = $this->contacts($a['client'], 1);
        $order = $this->order($a);
        $this->actingAs($this->userWithRole('super_admin', broad: true));

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $order->getKey()])
            ->callAction('notifyClient')
            ->assertHasNoActionErrors();

        self::assertNull($this->captured($contact)['notification']->toDatabase($contact)['viewData']['message']);
    }

    public function test_the_filament_action_reports_a_failure_when_the_client_has_no_contacts(): void
    {
        $a = $this->topology('A');
        $order = $this->order($a);
        $this->actingAs($this->userWithRole('super_admin', broad: true));

        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $order->getKey()])
            ->callAction('notifyClient', ['message' => 'Hello'])
            ->assertNotified('The client could not be notified');

        $this->assertNothingAnnounced();
    }

    public function test_the_filament_action_is_hidden_when_the_api_would_refuse_the_order(): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client'], 1);
        $this->actingAs($this->userWithRole('super_admin', broad: true));
        $hidden = [
            $this->order($a, ['status' => MaintenanceWorkOrderStatus::COMPLETED]),
            $this->order($a, ['status' => MaintenanceWorkOrderStatus::CANCELLED]),
            $this->order($a, ['status' => MaintenanceWorkOrderStatus::AWAITING_VALIDATION]),
            $this->order($a, ['scheduled_for' => Carbon::parse('2026-12-31 10:00:00')]),
        ];

        foreach ($hidden as $order) {
            Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $order->getKey()])->assertActionHidden('notifyClient');
        }
        Livewire::test(ViewMaintenanceWorkOrder::class, ['record' => $this->order($a, ['status' => MaintenanceWorkOrderStatus::IN_PROGRESS])->getKey()])
            ->assertActionVisible('notifyClient');
    }

    // ── recipients ───────────────────────────────────────────────────────────

    public function test_the_recipient_query_count_does_not_grow_with_the_number_of_contacts(): void
    {
        $a = $this->topology('A');
        $this->contacts($a['client'], 1);
        $count = function () use ($a): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(WorkOrderNotificationService::class)->clientVisitRecipients($a['client']->id);

            return count(DB::getQueryLog());
        };
        $few = $count();
        $this->contacts($a['client'], 6);

        self::assertSame($few, $count());
        self::assertCount(7, app(WorkOrderNotificationService::class)->clientVisitRecipients($a['client']->id));
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /** Authenticates the next request as $user (drops any guard cached from a previous request). */
    private function api(User $user): static
    {
        Auth::forgetGuards();

        return $this->withToken($user->createToken('b8-visit')->plainTextToken);
    }

    /**
     * @return array{notification: WorkOrderVisitScheduledNotification, channels: array<int, string>, notifiable: User, locale: ?string}
     */
    private function captured(User $user): array
    {
        $all = Notification::sentNotifications()[User::class][(string) $user->id][WorkOrderVisitScheduledNotification::class] ?? [];
        self::assertNotEmpty($all, "no visit notice recorded for user {$user->id}");

        return Arr::last($all);
    }

    private function renderedMail(User $user): MailMessage
    {
        $captured = $this->captured($user);

        return $this->withLocale($captured['locale'] ?? config('app.locale'), fn (): MailMessage => $captured['notification']->toMail($user));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function withLocale(?string $locale, Closure $callback): mixed
    {
        $previous = App::getLocale();
        App::setLocale($locale ?? $previous);

        try {
            return $callback();
        } finally {
            App::setLocale($previous);
        }
    }

    private function mailText(MailMessage $mail): string
    {
        return implode("\n", [$mail->subject, $mail->greeting, ...$mail->introLines, ...$mail->outroLines, $mail->actionText, $mail->actionUrl]);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'fo_maintenance_type_id' => $this->typeId('corrective'),
            'scheduled_for' => '2027-07-20 14:00:00',
            'priority' => 'medium',
        ];
    }

    private function admin(): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole('admin');
        $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));

        return $user;
    }

    /** A project manager: with every client by default, or scoped to $client through fo_client_user. */
    private function projectManager(?FoClient $client = null, ?Employee $employee = null, ?bool $broad = null): User
    {
        $user = UserFactory::new()->create(['employee_id' => $employee?->id]);
        $user->assignRole('project_manager');
        if ($broad ?? $client === null) {
            $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        }
        if ($client) {
            $user->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true]);
        }

        return $user;
    }

    private function userWithRole(string $role, bool $broad = false): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole($role);
        if ($broad) {
            $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    private function notify(User $user, FoMaintenanceWorkOrder $order, array $body = [], array $headers = []): TestResponse
    {
        return $this->api($user)->withHeaders($headers)->postJson(self::BASE."/maintenance-work-orders/{$order->id}/notify-client", $body);
    }

    /** No visit notice was sent and none was recorded, anywhere. */
    private function assertNothingAnnounced(): void
    {
        Notification::assertSentTimes(WorkOrderVisitScheduledNotification::class, 0);
        self::assertSame(0, DB::table('fo_maintenance_work_order_events')->where('event_type', 'client_notified')->count());
    }

    /** @return EloquentCollection<int, FoMaintenanceWorkOrderEvent> */
    private function noticeEvents(FoMaintenanceWorkOrder $order): EloquentCollection
    {
        return FoMaintenanceWorkOrderEvent::query()
            ->where('work_order_id', $order->id)
            ->where('event_type', 'client_notified')
            ->orderBy('id')
            ->get();
    }

    /** @param array<string, mixed> $attributes */
    private function clientUser(FoClient $client, array $attributes = [], array $pivot = []): User
    {
        $user = UserFactory::new()->create($attributes);
        $user->assignRole('client');
        $user->fieldOpsClients()->attach($client->id, array_merge(['is_active' => true, 'can_view' => true, 'can_report' => true], $pivot));

        return $user;
    }

    /** @return list<User> */
    private function contacts(FoClient $client, int $count = 2): array
    {
        return array_map(fn (): User => $this->clientUser($client), range(1, $count));
    }

    private function technician(FoClient $client): User
    {
        $employee = Employee::create(['id' => 'B8C-'.++$this->seq, 'name' => 'Technician '.$this->seq, 'fl_active' => true]);
        $user = UserFactory::new()->create(['employee_id' => $employee->id]);
        $user->assignRole('technician');
        $user->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => false]);

        return $user;
    }

    /**
     * Everyone who shares the order's client, or is near it, and must never be told.
     *
     * @return array<string, User>
     */
    private function excludedUsers(array $a, array $b): array
    {
        return [
            'technician assigned to the client' => $this->technician($a['client']),
            'inactive pivot' => $this->clientUser($a['client'], pivot: ['is_active' => false]),
            'can_view false' => $this->clientUser($a['client'], pivot: ['can_view' => false]),
            'inactive user' => $this->clientUser($a['client'], ['is_active' => false]),
            'other client user' => $this->clientUser($b['client']),
            'admin linked to the client' => tap($this->admin(), fn (User $user) => $user->fieldOpsClients()->attach($a['client']->id, ['is_active' => true, 'can_view' => true])),
            'project manager linked to the client' => $this->projectManager($a['client']),
        ];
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

    /** @param array<string, mixed> $extra */
    private function order(array $topology, array $extra = [], ?Model $maintainable = null): FoMaintenanceWorkOrder
    {
        return FoMaintenanceWorkOrder::factory()->forMaintainable($maintainable ?? $topology['luminaire'])->create(array_merge([
            'fo_maintenance_type_id' => $this->typeId('corrective'),
            'client_id' => $topology['client']->id,
            'status' => MaintenanceWorkOrderStatus::PLANNED,
            'scheduled_for' => now()->addDay(),
        ], $extra));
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

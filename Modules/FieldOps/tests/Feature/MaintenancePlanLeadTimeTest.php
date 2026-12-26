<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Cafca\Models\Employee;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceWorkOrderEventType;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenancePlan;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Notifications\WorkOrderOperationalNotification;
use Modules\FieldOps\Notifications\WorkOrderVisitScheduledNotification;
use Modules\FieldOps\Services\MaintenanceWorkOrderService;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-875 — the generator creates the order of the next cycle ahead of time, so the project
 * manager can plan it and tell the client before the visit. A plan is generated when
 * `next_due_at <= now + min(lead_days, one cycle of the plan)`: the lead window
 * (`fieldops.maintenance_plans.lead_days`, default 14) never exceeds one cycle, so a plan never
 * has more than one future open order. A plan that missed cycles gets ONE order dated now and
 * `next_due_at` jumps to the first future cycle.
 */
class MaintenancePlanLeadTimeTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/fieldops';

    /** The pinned "now" of every test (naive Europe/Brussels wall-clock time). */
    private const NOW = '2027-01-01 08:00:00';

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(self::NOW));
        Notification::fake();
        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        foreach (['client', 'admin', 'super_admin', 'project_manager', 'technician'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_the_shipped_default_lead_window_is_14_days(): void
    {
        // Read the shipped default, not the variable a developer may have set locally.
        Env::getRepository()->clear('FIELDOPS_MAINTENANCE_LEAD_DAYS');
        $config = require base_path('Modules/FieldOps/Config/config.php');

        self::assertSame(14, $config['maintenance_plans']['lead_days']);
    }

    public function test_a_monthly_plan_due_in_5_days_generates_one_future_order_and_advances_one_month(): void
    {
        $due = now()->addDays(5);
        $plan = $this->plan('months', 1, $due);

        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(1, $plan->workOrders()->count());
        $order = $plan->workOrders()->firstOrFail();
        self::assertEquals($due->toDateTimeString(), $order->scheduled_for->toDateTimeString());
        self::assertTrue($order->scheduled_for->isFuture());
        self::assertSame('maintenance_plan', $order->source);
        self::assertSame(MaintenanceWorkOrderStatus::PLANNED, $order->status);
        self::assertNull($order->due_at);
        self::assertEquals($due->copy()->addMonthNoOverflow()->toDateTimeString(), $plan->fresh()->next_due_at->toDateTimeString());
    }

    public function test_a_monthly_plan_due_in_20_days_generates_nothing(): void
    {
        $due = now()->addDays(20);
        $plan = $this->plan('months', 1, $due);

        self::assertSame(0, $this->service()->generateDueOrders(true));
        self::assertSame(0, $this->service()->generateDueOrders());

        self::assertSame(0, $plan->workOrders()->count());
        self::assertEquals($due->toDateTimeString(), $plan->fresh()->next_due_at->toDateTimeString());
    }

    public function test_the_window_includes_exactly_the_lead_day_boundary_and_excludes_a_second_later(): void
    {
        $edge = $this->plan('months', 1, now()->addDays(14));
        $beyond = $this->plan('months', 1, now()->addDays(14)->addSecond());

        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(1, $edge->workOrders()->count());
        self::assertSame(0, $beyond->workOrders()->count());
    }

    public function test_a_second_run_generates_nothing_more(): void
    {
        $plan = $this->plan('months', 1, now()->addDays(5));

        self::assertSame(1, $this->service()->generateDueOrders());
        self::assertSame(0, $this->service()->generateDueOrders(true));
        self::assertSame(0, $this->service()->generateDueOrders());

        self::assertSame(1, $plan->workOrders()->count());
    }

    public function test_the_window_of_a_weekly_plan_is_capped_at_one_cycle_of_7_days(): void
    {
        $tooFar = $this->plan('weeks', 1, now()->addDays(10));
        $inside = $this->plan('weeks', 1, now()->addDays(6));

        self::assertSame(1, $this->service()->generateDueOrders(true));
        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(0, $tooFar->workOrders()->count());
        self::assertSame(1, $inside->workOrders()->count());
        self::assertEquals(now()->addDays(13)->toDateTimeString(), $inside->fresh()->next_due_at->toDateTimeString());
    }

    public function test_a_two_weekly_plan_uses_the_full_14_day_window(): void
    {
        $inside = $this->plan('weeks', 2, now()->addDays(12));
        $outside = $this->plan('weeks', 2, now()->addDays(15));

        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(1, $inside->workOrders()->count());
        self::assertSame(0, $outside->workOrders()->count());
    }

    public function test_a_daily_plan_never_has_more_than_one_future_open_order(): void
    {
        $plan = $this->plan('days', 1, now()->addHours(10));

        foreach (range(0, 72) as $hour) {
            $this->travelTo(Carbon::parse(self::NOW)->addHours($hour));
            $this->service()->generateDueOrders();

            $future = $plan->workOrders()->where('scheduled_for', '>', now())->count();
            self::assertLessThanOrEqual(1, $future, "more than one future order at +{$hour}h");
            self::assertTrue($plan->fresh()->next_due_at->isFuture(), "next_due_at not in the future at +{$hour}h");
        }

        // One order per day over 72 hours, the first one 10 hours after the start.
        self::assertSame(4, $plan->workOrders()->count());
    }

    public function test_three_missed_monthly_cycles_create_one_order_dated_now_and_jump_to_the_first_future_cycle(): void
    {
        $missed = Carbon::parse('2026-10-15 09:00:00');
        $plan = $this->plan('months', 1, $missed);

        self::assertSame(1, $this->service()->generateDueOrders(true));
        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(1, $plan->workOrders()->count());
        $order = $plan->workOrders()->firstOrFail();
        self::assertEquals(self::NOW, $order->scheduled_for->toDateTimeString());
        // 2026-11-15, 2026-12-15 and 2027-01-15 follow the missed one: the first one after now is 2027-01-15.
        self::assertEquals('2027-01-15 09:00:00', $plan->fresh()->next_due_at->toDateTimeString());
        self::assertTrue($plan->fresh()->next_due_at->isFuture());

        self::assertSame(0, $this->service()->generateDueOrders());
        self::assertSame(1, $plan->workOrders()->count());
    }

    public function test_missed_cycles_keep_the_original_day_of_the_month(): void
    {
        $plan = $this->plan('months', 1, Carbon::parse('2026-07-31 09:00:00'));

        $this->service()->generateDueOrders();

        // Advancing from the first missed date keeps the 31st whenever the month has one.
        self::assertEquals('2027-01-31 09:00:00', $plan->fresh()->next_due_at->toDateTimeString());
    }

    public function test_a_plan_due_exactly_now_is_dated_now_and_advances_one_cycle(): void
    {
        $plan = $this->plan('months', 1, now());

        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertEquals(self::NOW, $plan->workOrders()->firstOrFail()->scheduled_for->toDateTimeString());
        self::assertEquals('2027-02-01 08:00:00', $plan->fresh()->next_due_at->toDateTimeString());
    }

    public function test_the_dry_run_counts_exactly_what_the_real_run_generates(): void
    {
        $this->plan('months', 1, now()->subMonths(3));   // missed → 1
        $this->plan('months', 1, now()->addDays(5));     // inside the window → 1
        $this->plan('months', 1, now()->addDays(20));    // beyond the window → 0
        $this->plan('weeks', 1, now()->addDays(10));     // beyond one cycle → 0
        $this->plan('weeks', 1, now()->addDays(6));      // inside one cycle → 1
        $inactive = $this->plan('months', 1, now()->addDays(2));
        $inactive->update(['is_active' => false]);       // inactive → 0

        $dry = $this->service()->generateDueOrders(true);
        self::assertSame(0, FoMaintenanceWorkOrder::query()->count());

        self::assertSame(3, $dry);
        self::assertSame($dry, $this->service()->generateDueOrders());
        self::assertSame(3, FoMaintenanceWorkOrder::query()->count());
        self::assertSame(0, $inactive->workOrders()->count());
    }

    public function test_the_command_dry_run_reports_the_plans_inside_the_window(): void
    {
        $this->plan('months', 1, now()->addDays(5));
        $this->plan('months', 1, now()->addDays(20));

        $this->artisan('fieldops:generate-maintenance-work-orders', ['--dry-run' => true])
            ->expectsOutput('1 maintenance plan(s) are due. No work orders were created.')
            ->assertSuccessful();
        self::assertSame(0, FoMaintenanceWorkOrder::query()->count());

        $this->artisan('fieldops:generate-maintenance-work-orders')
            ->expectsOutput('1 maintenance work order(s) generated.')
            ->assertSuccessful();
        self::assertSame(1, FoMaintenanceWorkOrder::query()->count());
    }

    public function test_the_lead_window_comes_from_the_config_and_zero_restores_the_due_now_behaviour(): void
    {
        config(['fieldops.maintenance_plans.lead_days' => 0]);
        $future = $this->plan('months', 1, now()->addDays(5));
        $due = $this->plan('months', 1, now()->subMinute());

        self::assertSame(1, $this->service()->generateDueOrders(true));
        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(0, $future->workOrders()->count());
        self::assertSame(1, $due->workOrders()->count());
        self::assertEquals(self::NOW, $due->workOrders()->firstOrFail()->scheduled_for->toDateTimeString());
    }

    public function test_a_larger_lead_window_is_still_capped_at_one_cycle(): void
    {
        config(['fieldops.maintenance_plans.lead_days' => 60]);
        $monthly = $this->plan('months', 1, now()->addDays(40));
        $daily = $this->plan('days', 1, now()->addDays(3));
        $inside = $this->plan('months', 1, now()->addDays(25));

        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(0, $monthly->workOrders()->count());
        self::assertSame(0, $daily->workOrders()->count());
        self::assertSame(1, $inside->workOrders()->count());
    }

    public function test_a_negative_lead_window_is_treated_as_zero(): void
    {
        config(['fieldops.maintenance_plans.lead_days' => -5]);
        $future = $this->plan('months', 1, now()->addHour());
        $due = $this->plan('months', 1, now()->subHour());

        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(0, $future->workOrders()->count());
        self::assertSame(1, $due->workOrders()->count());
    }

    public function test_the_assigned_technician_is_notified_on_creation_and_the_client_is_not(): void
    {
        $a = $this->topology('A');
        $contacts = [$this->clientUser($a['client']), $this->clientUser($a['client'])];
        $employee = Employee::create(['id' => 'LEAD-001', 'name' => 'Field Worker', 'fl_active' => true]);
        $worker = UserFactory::new()->create(['employee_id' => $employee->id, 'is_active' => true]);
        $worker->assignRole('technician');
        $plan = $this->plan('months', 1, now()->addDays(5), [
            'maintainable_id' => $a['luminaire']->id,
            'client_id' => $a['client']->id,
            'assigned_employee_id' => $employee->id,
        ]);

        self::assertSame(1, $this->service()->generateDueOrders());

        $order = $plan->workOrders()->firstOrFail();
        self::assertSame(MaintenanceWorkOrderStatus::ASSIGNED, $order->status);
        self::assertSame($employee->id, $order->assigned_employee_id);
        self::assertNotNull($order->assigned_at);
        self::assertSame(
            [MaintenanceWorkOrderEventType::CREATED, MaintenanceWorkOrderEventType::ASSIGNED],
            $order->events()->orderBy('id')->get()->pluck('event_type')->all(),
        );
        Notification::assertSentToTimes($worker, WorkOrderOperationalNotification::class, 1);
        Notification::assertSentTo($worker, WorkOrderOperationalNotification::class, function (WorkOrderOperationalNotification $notification) use ($worker, $order): bool {
            $data = $notification->toDatabase($worker);

            return $data['viewData']['event'] === 'assigned' && $data['viewData']['work_order_id'] === $order->id;
        });
        Notification::assertSentTimes(WorkOrderOperationalNotification::class, 1);
        Notification::assertSentTimes(WorkOrderVisitScheduledNotification::class, 0);
        foreach ($contacts as $contact) {
            Notification::assertNotSentTo($contact, WorkOrderVisitScheduledNotification::class);
        }
    }

    public function test_a_plan_without_an_active_technician_user_creates_a_planned_order_and_notifies_nobody(): void
    {
        $employee = Employee::create(['id' => 'LEAD-002', 'name' => 'No Account', 'fl_active' => true]);
        $plan = $this->plan('months', 1, now()->addDays(5), ['assigned_employee_id' => $employee->id]);

        self::assertSame(1, $this->service()->generateDueOrders());

        $order = $plan->workOrders()->firstOrFail();
        self::assertSame(MaintenanceWorkOrderStatus::PLANNED, $order->status);
        self::assertNull($order->assigned_employee_id);
        Notification::assertNothingSent();
    }

    public function test_a_generated_future_order_can_be_announced_to_the_client_by_an_admin(): void
    {
        $a = $this->topology('A');
        $contacts = [$this->clientUser($a['client']), $this->clientUser($a['client'])];
        $plan = $this->plan('months', 1, now()->addDays(5), [
            'maintainable_id' => $a['luminaire']->id,
            'client_id' => $a['client']->id,
        ]);
        $this->service()->generateDueOrders();
        $order = $plan->workOrders()->firstOrFail();
        Notification::assertSentTimes(WorkOrderVisitScheduledNotification::class, 0);

        $admin = UserFactory::new()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        Auth::forgetGuards();

        $this->withToken($admin->createToken('lead-time')->plainTextToken)
            ->postJson(self::BASE."/maintenance-work-orders/{$order->id}/notify-client")
            ->assertOk()
            ->assertJsonPath('data.recipients_count', 2);

        foreach ($contacts as $contact) {
            Notification::assertSentToTimes($contact, WorkOrderVisitScheduledNotification::class, 1);
        }
    }

    public function test_a_catch_up_order_dated_now_cannot_be_announced(): void
    {
        $a = $this->topology('A');
        $this->clientUser($a['client']);
        $plan = $this->plan('months', 1, now()->subMonths(2), [
            'maintainable_id' => $a['luminaire']->id,
            'client_id' => $a['client']->id,
        ]);
        $this->service()->generateDueOrders();
        $order = $plan->workOrders()->firstOrFail();

        $admin = UserFactory::new()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        Auth::forgetGuards();

        $this->withToken($admin->createToken('lead-time')->plainTextToken)
            ->postJson(self::BASE."/maintenance-work-orders/{$order->id}/notify-client")
            ->assertUnprocessable();

        Notification::assertSentTimes(WorkOrderVisitScheduledNotification::class, 0);
    }

    public function test_a_plan_on_an_archived_terrain_inside_the_window_is_still_skipped(): void
    {
        $a = $this->topology('A');
        $archived = Terrain::factory()->create(['complex_id' => $a['complex']->id]);
        $due = now()->addDays(3);
        $archivedPlan = $this->plan('months', 1, $due, ['maintainable_type' => Terrain::class, 'maintainable_id' => $archived->id]);
        $terrainPlan = $this->plan('months', 1, $due, ['maintainable_type' => Terrain::class, 'maintainable_id' => $a['terrain']->id]);
        $archived->forceFill(['archived_at' => now()])->save();

        self::assertSame(1, $this->service()->generateDueOrders(true));
        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(0, $archivedPlan->workOrders()->count());
        self::assertTrue($archivedPlan->fresh()->is_active);
        self::assertEquals($due->toDateTimeString(), $archivedPlan->fresh()->next_due_at->toDateTimeString());
        self::assertSame(1, $terrainPlan->workOrders()->count());
    }

    public function test_a_plan_that_left_the_window_after_it_was_selected_is_not_generated_under_the_lock(): void
    {
        $plan = $this->plan('weeks', 1, now()->addDays(6));
        $moved = false;
        // Deterministic seam: right before the per-plan `select … for update`, another process moves the
        // plan out of its window. The candidate selection (no lock) has already picked it.
        DB::beforeExecuting(function (string $query) use ($plan, &$moved): void {
            if ($moved || ! str_contains($query, 'fo_maintenance_plans') || ! str_contains($query, 'for update')) {
                return;
            }
            $moved = true;
            DB::table('fo_maintenance_plans')->where('id', $plan->id)->update(['next_due_at' => now()->addDays(10)]);
        });

        self::assertSame(0, $this->service()->generateDueOrders());

        self::assertTrue($moved, 'the plan was never locked, so the under-lock re-check was not exercised');
        self::assertSame(0, $plan->workOrders()->count());
        self::assertEquals(now()->addDays(10)->toDateTimeString(), $plan->fresh()->next_due_at->toDateTimeString());
    }

    public function test_a_plan_that_is_outside_its_window_is_not_even_selected(): void
    {
        $plan = $this->plan('weeks', 1, now()->addDays(10));

        self::assertSame(0, $this->service()->generateDueOrders(true));
        self::assertSame(0, $this->service()->generateDueOrders());
        self::assertSame(0, $plan->workOrders()->count());
    }

    public function test_a_daily_plan_never_has_two_future_orders_across_the_spring_dst_change(): void
    {
        // Europe/Brussels switches to summer time on 2027-03-28: the day before is only 23 hours long.
        $start = Carbon::parse('2027-03-27 09:00:00', 'Europe/Brussels');
        $this->travelTo($start);
        $plan = $this->plan('days', 1, Carbon::parse('2027-03-27 10:00:00', 'Europe/Brussels'));

        foreach (range(0, 100) as $step) {
            $this->travelTo($start->copy()->addMinutes(30 * $step));
            $this->service()->generateDueOrders();

            self::assertLessThanOrEqual(
                1,
                $plan->workOrders()->where('scheduled_for', '>', now())->count(),
                'more than one future order at '.now()->toDateTimeString(),
            );
        }

        // One order per day; each one appears once the previous visit is no longer in the future.
        self::assertSame(['2027-03-27 10:00:00', '2027-03-28 10:00:00', '2027-03-29 10:00:00', '2027-03-30 10:00:00'], $this->scheduledDates($plan));
    }

    public function test_a_monthly_plan_with_a_wide_lead_window_never_creates_the_next_order_before_the_current_visit(): void
    {
        config(['fieldops.maintenance_plans.lead_days' => 60]);
        $this->travelTo(Carbon::parse('2027-01-29 08:00:00'));
        $plan = $this->plan('months', 1, Carbon::parse('2027-02-01 10:00:00'));

        $this->service()->generateDueOrders();
        self::assertSame(['2027-02-01 10:00:00'], $this->scheduledDates($plan));
        self::assertEquals('2027-03-01 10:00:00', $plan->fresh()->next_due_at->toDateTimeString());

        foreach (['2027-01-30 08:00:00', '2027-02-01 09:59:00'] as $at) {
            $this->travelTo(Carbon::parse($at));
            self::assertSame(0, $this->service()->generateDueOrders(true), "dry run at {$at}");
            self::assertSame(0, $this->service()->generateDueOrders(), "run at {$at}");
        }
        self::assertSame(['2027-02-01 10:00:00'], $this->scheduledDates($plan));

        // Once the February visit is no longer in the future, the March order comes ahead.
        $this->travelTo(Carbon::parse('2027-02-01 10:00:00'));
        self::assertSame(1, $this->service()->generateDueOrders());
        self::assertSame(['2027-02-01 10:00:00', '2027-03-01 10:00:00'], $this->scheduledDates($plan));
        self::assertEquals('2027-04-01 10:00:00', $plan->fresh()->next_due_at->toDateTimeString());
    }

    public function test_a_yearly_plan_is_generated_inside_the_window_and_advances_one_year(): void
    {
        $inside = $this->plan('years', 1, Carbon::parse('2027-01-10 09:00:00'));
        $outside = $this->plan('years', 1, Carbon::parse('2027-01-20 09:00:00'));

        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(['2027-01-10 09:00:00'], $this->scheduledDates($inside));
        self::assertEquals('2028-01-10 09:00:00', $inside->fresh()->next_due_at->toDateTimeString());
        self::assertSame(0, $outside->workOrders()->count());
    }

    public function test_a_yearly_plan_on_29_february_advances_to_28_february_of_a_common_year(): void
    {
        $this->travelTo(Carbon::parse('2028-02-20 08:00:00'));
        $plan = $this->plan('years', 1, Carbon::parse('2028-02-29 09:00:00'));

        self::assertSame(1, $this->service()->generateDueOrders());

        self::assertSame(['2028-02-29 09:00:00'], $this->scheduledDates($plan));
        self::assertEquals('2029-02-28 09:00:00', $plan->fresh()->next_due_at->toDateTimeString());
    }

    public function test_a_monthly_plan_on_the_31st_follows_the_usual_cycle_when_it_is_not_catching_up(): void
    {
        $this->travelTo(Carbon::parse('2027-01-25 08:00:00'));
        $plan = $this->plan('months', 1, Carbon::parse('2027-01-31 09:00:00'));

        self::assertSame(1, $this->service()->generateDueOrders());
        self::assertSame(['2027-01-31 09:00:00'], $this->scheduledDates($plan));
        self::assertEquals('2027-02-28 09:00:00', $plan->fresh()->next_due_at->toDateTimeString());

        $this->travelTo(Carbon::parse('2027-02-20 08:00:00'));
        self::assertSame(1, $this->service()->generateDueOrders());
        self::assertSame(['2027-01-31 09:00:00', '2027-02-28 09:00:00'], $this->scheduledDates($plan));
        // One cycle at a time keeps the day it reached (no anchor), exactly as before CLA-875.
        self::assertEquals('2027-03-28 09:00:00', $plan->fresh()->next_due_at->toDateTimeString());
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function service(): MaintenanceWorkOrderService
    {
        return app(MaintenanceWorkOrderService::class);
    }

    /** @param array<string, mixed> $attributes */
    private function plan(string $unit, int $interval, \DateTimeInterface $dueAt, array $attributes = []): FoMaintenancePlan
    {
        $this->seq++;

        return FoMaintenancePlan::factory()->create(array_merge([
            'fo_maintenance_type_id' => $this->preventiveTypeId(),
            'recurrence_unit' => $unit,
            'recurrence_interval' => $interval,
            'next_due_at' => $dueAt,
        ], $attributes));
    }

    /** @return list<string> */
    private function scheduledDates(FoMaintenancePlan $plan): array
    {
        return $plan->workOrders()->orderBy('scheduled_for')->get()
            ->map(fn (FoMaintenanceWorkOrder $order): string => $order->scheduled_for->toDateTimeString())
            ->all();
    }

    private function preventiveTypeId(): int
    {
        return (int) (FoMaintenanceType::query()->where('code', 'preventive')->value('id')
            ?? FoMaintenanceType::factory()->preventive()->create()->id);
    }

    private function clientUser(FoClient $client): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole('client');
        $user->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        return $user;
    }

    /**
     * @return array{client: FoClient, complex: Complex, terrain: Terrain, luminaire: Luminaire}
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

        return compact('client', 'complex', 'terrain', 'luminaire');
    }
}

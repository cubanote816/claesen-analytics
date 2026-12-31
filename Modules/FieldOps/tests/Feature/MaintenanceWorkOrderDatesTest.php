<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-896 (LightAtlas mailbox 017): `scheduled_for`, `due_at` and `completed_at` that arrive
 * with a zone (`Z`, `+02:00`) are the same instant once stored and returned (Europe/Brussels
 * wall clock); a date without zone is read as Brussels time exactly as before; the `from`/`to`
 * day filters take the Brussels day of a zoned value.
 */
class MaintenanceWorkOrderDatesTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private Luminaire $luminaire;

    private FoMaintenanceType $type;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-29 12:00:00', 'Europe/Brussels'));

        $this->mock(GeminiService::class, fn ($mock) => $mock->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        foreach (['super_admin', 'admin', 'project_manager', 'technician'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $client = FoClient::factory()->create();
        $complex = Complex::factory()->create(['client_id' => $client->id]);
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $structure = Structure::factory()->create();
        $structure->terrains()->attach($terrain);
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structure);
        $this->luminaire = Luminaire::factory()->create(['luminaire_frame_id' => $frame->id]);

        $this->type = FoMaintenanceType::factory()->corrective()->create();

        $admin = UserFactory::new()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));
        $this->token = $admin->createToken('test')->plainTextToken;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ── POST …/maintenance-work-orders: scheduled_for / due_at ───────────────────

    public function test_creating_an_order_with_summer_utc_dates_keeps_the_same_instants(): void
    {
        $response = $this->createOrder(['scheduled_for' => '2026-06-15T08:00:00Z', 'due_at' => '2026-06-15T14:00:00Z'])->assertCreated();

        $this->assertSameInstant('2026-06-15T08:00:00Z', $response->json('data.scheduled_for'));
        $this->assertSameInstant('2026-06-15T14:00:00Z', $response->json('data.due_at'));
        $this->assertStored($response->json('data.id'), 'scheduled_for', '2026-06-15 10:00:00');
        $this->assertStored($response->json('data.id'), 'due_at', '2026-06-15 16:00:00');
    }

    public function test_creating_an_order_with_winter_utc_dates_keeps_the_same_instants(): void
    {
        $response = $this->createOrder(['scheduled_for' => '2026-01-15T09:00:00Z', 'due_at' => '2026-01-15T15:00:00Z'])->assertCreated();

        $this->assertSameInstant('2026-01-15T09:00:00Z', $response->json('data.scheduled_for'));
        $this->assertSameInstant('2026-01-15T15:00:00Z', $response->json('data.due_at'));
        $this->assertStored($response->json('data.id'), 'scheduled_for', '2026-01-15 10:00:00');
        $this->assertStored($response->json('data.id'), 'due_at', '2026-01-15 16:00:00');
    }

    public function test_creating_an_order_with_dates_without_zone_reads_them_as_brussels_time_as_before(): void
    {
        $response = $this->createOrder(['scheduled_for' => '2026-07-24 08:00:00', 'due_at' => '2026-07-24T12:00:00'])->assertCreated();

        $this->assertSame('2026-07-24T08:00:00+02:00', $response->json('data.scheduled_for'));
        $this->assertSame('2026-07-24T12:00:00+02:00', $response->json('data.due_at'));
        $this->assertStored($response->json('data.id'), 'scheduled_for', '2026-07-24 08:00:00');
        $this->assertStored($response->json('data.id'), 'due_at', '2026-07-24 12:00:00');
    }

    // ── PATCH …/planning ─────────────────────────────────────────────────────────

    public function test_updating_the_planning_with_utc_dates_keeps_the_same_instants(): void
    {
        $order = $this->openOrder();

        $response = $this->withToken($this->token)
            ->patchJson("/api/v1/fieldops/maintenance-work-orders/{$order->id}/planning", [
                'scheduled_for' => '2026-06-15T08:00:00Z',
                'due_at' => '2026-06-15T14:00:00Z',
            ])->assertOk();

        $this->assertSameInstant('2026-06-15T08:00:00Z', $response->json('data.scheduled_for'));
        $this->assertSameInstant('2026-06-15T14:00:00Z', $response->json('data.due_at'));
        $this->assertStored($order->id, 'scheduled_for', '2026-06-15 10:00:00');
        $this->assertStored($order->id, 'due_at', '2026-06-15 16:00:00');
    }

    public function test_updating_the_planning_with_dates_without_zone_reads_them_as_brussels_time_as_before(): void
    {
        $order = $this->openOrder();

        $this->withToken($this->token)
            ->patchJson("/api/v1/fieldops/maintenance-work-orders/{$order->id}/planning", [
                'scheduled_for' => '2026-07-24 08:00:00',
                'due_at' => '2026-07-24 12:00:00',
            ])->assertOk();

        $this->assertStored($order->id, 'scheduled_for', '2026-07-24 08:00:00');
        $this->assertStored($order->id, 'due_at', '2026-07-24 12:00:00');
    }

    // ── POST …/submit: completed_at ──────────────────────────────────────────────

    public function test_submitting_with_a_summer_utc_completed_at_keeps_the_same_instant(): void
    {
        $order = $this->inProgressOrder('2026-06-15 09:00:00');

        $response = $this->submit($order, ['completed_at' => '2026-06-15T08:30:00Z'])->assertOk();

        $this->assertSameInstant('2026-06-15T08:30:00Z', $response->json('data.completed_at'));
        $this->assertStored($order->id, 'completed_at', '2026-06-15 10:30:00');
    }

    public function test_submitting_with_a_winter_utc_completed_at_keeps_the_same_instant(): void
    {
        $order = $this->inProgressOrder('2026-01-15 09:00:00');

        $response = $this->submit($order, ['completed_at' => '2026-01-15T09:30:00Z'])->assertOk();

        $this->assertSameInstant('2026-01-15T09:30:00Z', $response->json('data.completed_at'));
        $this->assertStored($order->id, 'completed_at', '2026-01-15 10:30:00');
    }

    public function test_submitting_with_a_completed_at_without_zone_reads_it_as_brussels_time_as_before(): void
    {
        $order = $this->inProgressOrder('2026-06-15 09:00:00');

        $this->submit($order, ['completed_at' => '2026-06-15 10:30:00'])->assertOk();

        $this->assertStored($order->id, 'completed_at', '2026-06-15 10:30:00');
    }

    public function test_submitting_a_utc_completed_at_before_the_start_instant_is_still_rejected(): void
    {
        $order = $this->inProgressOrder('2026-06-15 09:00:00');

        // 06:30Z = 08:30 Brussels, before the 09:00 start.
        $this->submit($order, ['completed_at' => '2026-06-15T06:30:00Z'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('completed_at');

        $order->refresh();
        $this->assertSame(MaintenanceWorkOrderStatus::IN_PROGRESS, $order->status);
        $this->assertNull($order->completed_at);
    }

    // ── GET …/assigned and /history: from / to read as the Brussels day ──────────

    public function test_from_filter_with_a_utc_value_uses_the_brussels_day_of_that_instant(): void
    {
        // 2026-06-15 23:30 Brussels.
        $order = $this->openOrder(['scheduled_for' => '2026-06-15 23:30:00']);

        // 22:30Z on the 15th is already the 16th in Brussels: the order (the 15th) is before it.
        $this->withToken($this->token)
            ->getJson('/api/v1/fieldops/maintenance-work-orders/assigned?from=2026-06-15T22:30:00Z')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withToken($this->token)
            ->getJson('/api/v1/fieldops/maintenance-work-orders/assigned?from=2026-06-15T21:30:00Z')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order->id);
    }

    public function test_to_filter_with_a_utc_value_uses_the_brussels_day_of_that_instant(): void
    {
        // 2026-06-16 00:30 Brussels.
        $order = $this->openOrder(['scheduled_for' => '2026-06-16 00:30:00']);

        // 22:30Z on the 15th is the 16th in Brussels: the whole 16th is inside the range.
        $this->withToken($this->token)
            ->getJson('/api/v1/fieldops/maintenance-work-orders/assigned?to=2026-06-15T22:30:00Z')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order->id);

        $this->withToken($this->token)
            ->getJson('/api/v1/fieldops/maintenance-work-orders/assigned?to=2026-06-15T21:30:00Z')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_from_and_to_filters_with_plain_dates_keep_their_day_boundaries(): void
    {
        $inside = $this->openOrder(['scheduled_for' => '2026-06-15 23:30:00']);
        $this->openOrder(['scheduled_for' => '2026-06-16 00:30:00']);

        $this->withToken($this->token)
            ->getJson('/api/v1/fieldops/maintenance-work-orders/assigned?from=2026-06-15&to=2026-06-15')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inside->id);
    }

    // ── helpers ──────────────────────────────────────────────────────────────────

    private function createOrder(array $overrides)
    {
        return $this->withToken($this->token)->postJson(
            "/api/v1/fieldops/luminaires/{$this->luminaire->id}/maintenance-work-orders",
            array_merge([
                'fo_maintenance_type_id' => $this->type->id,
                'priority' => 'medium',
            ], $overrides),
        );
    }

    private function openOrder(array $attributes = []): FoMaintenanceWorkOrder
    {
        return FoMaintenanceWorkOrder::factory()->forMaintainable($this->luminaire)->create(array_merge([
            'fo_maintenance_type_id' => $this->type->id,
            'status' => MaintenanceWorkOrderStatus::PLANNED,
            'scheduled_for' => '2026-05-01 09:00:00',
            'due_at' => null,
        ], $attributes));
    }

    private function inProgressOrder(string $startedAt): FoMaintenanceWorkOrder
    {
        return $this->openOrder([
            'status' => MaintenanceWorkOrderStatus::IN_PROGRESS,
            'started_at' => $startedAt,
        ]);
    }

    private function submit(FoMaintenanceWorkOrder $order, array $overrides)
    {
        return $this->withToken($this->token)->postJson(
            "/api/v1/fieldops/maintenance-work-orders/{$order->id}/submit",
            array_merge(['solution_applied' => 'Driver replaced.'], $overrides),
        );
    }

    private function assertSameInstant(string $expected, ?string $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertTrue(
            Carbon::parse($expected)->equalTo(Carbon::parse($actual)),
            "Expected the instant {$expected}, got {$actual}.",
        );
    }

    /** Raw column value: naive Europe/Brussels wall clock, the way the app stores dates. */
    private function assertStored(int $orderId, string $column, string $expected): void
    {
        $this->assertSame($expected, (string) DB::table('fo_maintenance_work_orders')->where('id', $orderId)->value($column));
    }
}

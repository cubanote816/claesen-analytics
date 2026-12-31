<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\FieldOps\Support\FieldOpsDateTime;
use Modules\FieldOps\Models\FoMaintenanceRecord;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminaireSubgroup;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Services\LuminaireRemovalService;
use Modules\FieldOps\Services\LuminaireReplacementService;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-896 (LightAtlas mailbox 017): a replacement/removal date that arrives with a
 * zone (`08:00Z`) is the same instant once stored and returned (Europe/Brussels wall
 * clock), a date without zone behaves as before, and a `maintenance_at` in the
 * future (beyond a small clock-skew margin) is rejected without writing anything.
 */
class LuminaireMaintenanceDatesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private LuminaireFrame $frame;

    private LuminaireSubgroup $originalSubgroup;

    private LuminaireType $originalType;

    private LuminaireSubgroup $replacementSubgroup;

    private LuminaireType $replacementType;

    protected function setUp(): void
    {
        parent::setUp();

        // Pinned "now": 2026-12-29 12:00 Brussels (11:00 UTC), after every date used below.
        Carbon::setTestNow(Carbon::parse('2026-12-29 12:00:00', 'Europe/Brussels'));

        $this->mock(GeminiService::class, fn ($mock) => $mock
            ->shouldReceive('translateAndDetect')
            ->andReturn(['translations' => [], 'detected_locale' => 'nl']));

        $this->user = User::factory()->create();
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $this->user->assignRole('super_admin');
        $this->frame = LuminaireFrame::factory()->create();
        $this->originalSubgroup = LuminaireSubgroup::factory()->create();
        $this->originalType = LuminaireType::factory()->create([
            'luminaire_subgroup_id' => $this->originalSubgroup->id,
        ]);
        $this->replacementSubgroup = LuminaireSubgroup::factory()->create();
        $this->replacementType = LuminaireType::factory()->create([
            'luminaire_subgroup_id' => $this->replacementSubgroup->id,
        ]);

        FoMaintenanceType::query()->updateOrCreate(
            ['code' => FoMaintenanceType::CODE_REPLACEMENT],
            ['name' => ['nl' => 'Vervanging', 'en' => 'Replacement']],
        );
        FoMaintenanceType::query()->updateOrCreate(
            ['code' => FoMaintenanceType::CODE_REMOVAL],
            ['name' => ['nl' => 'Verwijdering', 'en' => 'Removal']],
        );
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ── Replacement API: zoned dates keep their instant ──────────────────────────

    public function test_replacement_with_a_summer_utc_date_keeps_the_same_instant(): void
    {
        $previous = $this->originalLuminaire();

        $response = $this->replace($previous, ['maintenance_at' => '2026-06-15T08:00:00Z'])->assertCreated();

        $this->assertSameInstant('2026-06-15T08:00:00Z', $response->json('data.maintenance_record.maintenance_at'));
        $this->assertSameInstant('2026-06-15T08:00:00Z', $response->json('data.previous_luminaire.removed_at'));
        $this->assertSameInstant('2026-06-15T08:00:00Z', $response->json('data.current_luminaire.installed_at'));
        $this->assertStoredWallClock('2026-06-15 10:00:00', $previous);
    }

    public function test_replacement_with_a_winter_utc_date_keeps_the_same_instant(): void
    {
        $previous = $this->originalLuminaire();

        $response = $this->replace($previous, ['maintenance_at' => '2026-01-15T09:00:00Z'])->assertCreated();

        $this->assertSameInstant('2026-01-15T09:00:00Z', $response->json('data.maintenance_record.maintenance_at'));
        $this->assertSameInstant('2026-01-15T09:00:00Z', $response->json('data.previous_luminaire.removed_at'));
        $this->assertSameInstant('2026-01-15T09:00:00Z', $response->json('data.current_luminaire.installed_at'));
        $this->assertStoredWallClock('2026-01-15 10:00:00', $previous);
    }

    public function test_replacement_with_an_offset_date_keeps_the_same_instant(): void
    {
        $previous = $this->originalLuminaire();

        $response = $this->replace($previous, ['maintenance_at' => '2026-06-15T05:00:00-03:00'])->assertCreated();

        $this->assertSameInstant('2026-06-15T08:00:00Z', $response->json('data.maintenance_record.maintenance_at'));
        $this->assertStoredWallClock('2026-06-15 10:00:00', $previous);
    }

    public function test_replacement_with_a_date_without_zone_is_read_as_brussels_time_as_before(): void
    {
        $previous = $this->originalLuminaire();

        $response = $this->replace($previous, ['maintenance_at' => '2026-06-15T10:00:00'])->assertCreated();

        $this->assertSameInstant('2026-06-15T08:00:00Z', $response->json('data.maintenance_record.maintenance_at'));
        $this->assertSame('2026-06-15T10:00:00+02:00', $response->json('data.maintenance_record.maintenance_at'));
        $this->assertStoredWallClock('2026-06-15 10:00:00', $previous);
    }

    public function test_replacement_without_a_date_still_uses_now(): void
    {
        $previous = $this->originalLuminaire();
        $payload = $this->replacementPayload();
        unset($payload['maintenance_at']);

        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/fieldops/luminaires/{$previous->id}/replacement", $payload)
            ->assertCreated();

        $this->assertSame('2026-12-29T12:00:00+01:00', $response->json('data.maintenance_record.maintenance_at'));
    }

    // ── Replacement API: future dates ────────────────────────────────────────────

    public function test_replacement_with_a_future_date_beyond_the_margin_is_422_and_stores_nothing(): void
    {
        $previous = $this->originalLuminaire();

        $this->replace($previous, ['maintenance_at' => '2027-06-15T08:00:00Z'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('maintenance_at');

        $this->assertNothingReplaced($previous);
    }

    public function test_replacement_just_beyond_the_margin_is_422_and_stores_nothing(): void
    {
        $previous = $this->originalLuminaire();
        $justBeyond = now()->addMinutes(FieldOpsDateTime::FUTURE_MARGIN_MINUTES)->addMinute();

        $this->replace($previous, ['maintenance_at' => $justBeyond->clone()->utc()->toIso8601ZuluString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('maintenance_at');

        $this->assertNothingReplaced($previous);
    }

    public function test_replacement_within_the_margin_is_accepted(): void
    {
        $previous = $this->originalLuminaire();
        $withinMargin = now()->addMinutes(FieldOpsDateTime::FUTURE_MARGIN_MINUTES - 1);

        $response = $this->replace($previous, ['maintenance_at' => $withinMargin->clone()->utc()->toIso8601ZuluString()])
            ->assertCreated();

        $this->assertSameInstant($withinMargin->toIso8601String(), $response->json('data.maintenance_record.maintenance_at'));
    }

    public function test_replacement_future_date_error_is_translated_in_every_locale(): void
    {
        $previous = $this->originalLuminaire();
        $messages = [];

        foreach (['en', 'nl', 'fr', 'de'] as $locale) {
            app()->setLocale($locale);
            $messages[$locale] = __('fieldops::resource.luminaires.validation.maintenance_at_future');
            $this->assertNotSame('fieldops::resource.luminaires.validation.maintenance_at_future', $messages[$locale]);
        }

        $this->assertCount(4, array_unique($messages));

        app()->setLocale('en');
        $this->replace($previous, ['maintenance_at' => '2027-06-15T08:00:00Z'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.maintenance_at.0', $messages['en']);
    }

    // ── Replacement through the service (Filament flow: no FormRequest) ──────────

    public function test_replacement_service_with_a_future_date_beyond_the_margin_is_rejected_and_stores_nothing(): void
    {
        $previous = $this->originalLuminaire();

        try {
            app(LuminaireReplacementService::class)->replace($previous, $this->replacementPayload(['maintenance_at' => '2027-06-15T08:00:00Z']), $this->user->id);
            $this->fail('A future replacement date must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('maintenance_at', $e->errors());
        }

        $this->assertNothingReplaced($previous);
    }

    public function test_replacement_service_within_the_margin_is_accepted(): void
    {
        $previous = $this->originalLuminaire();

        $result = app(LuminaireReplacementService::class)->replace($previous, $this->replacementPayload([
            'maintenance_at' => now()->addMinutes(FieldOpsDateTime::FUTURE_MARGIN_MINUTES - 1)->utc()->toIso8601ZuluString(),
        ]), $this->user->id);

        $this->assertNotNull($result['previous']->removed_at);
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    // ── Removal (Filament flow: no API endpoint, the service is the only entry) ──

    public function test_removal_with_a_summer_utc_date_keeps_the_same_instant(): void
    {
        $luminaire = $this->originalLuminaire();

        $result = app(LuminaireRemovalService::class)->remove($luminaire, $this->removalData(['maintenance_at' => '2026-06-15T08:00:00Z']), $this->user->id);

        $this->assertSameInstant('2026-06-15T08:00:00Z', $result['luminaire']->removed_at->toIso8601String());
        $this->assertSameInstant('2026-06-15T08:00:00Z', $result['maintenance']->maintenance_at->toIso8601String());
        $this->assertStoredWallClock('2026-06-15 10:00:00', $luminaire, replacement: false);
    }

    public function test_removal_with_a_winter_utc_date_keeps_the_same_instant(): void
    {
        $luminaire = $this->originalLuminaire();

        $result = app(LuminaireRemovalService::class)->remove($luminaire, $this->removalData(['maintenance_at' => '2026-01-15T09:00:00Z']), $this->user->id);

        $this->assertSameInstant('2026-01-15T09:00:00Z', $result['luminaire']->removed_at->toIso8601String());
        $this->assertStoredWallClock('2026-01-15 10:00:00', $luminaire, replacement: false);
    }

    public function test_removal_with_a_date_without_zone_is_read_as_brussels_time_as_before(): void
    {
        $luminaire = $this->originalLuminaire();

        app(LuminaireRemovalService::class)->remove($luminaire, $this->removalData(['maintenance_at' => '2026-06-15 10:00:00']), $this->user->id);

        $this->assertStoredWallClock('2026-06-15 10:00:00', $luminaire, replacement: false);
    }

    public function test_removal_with_a_future_date_beyond_the_margin_is_rejected_and_stores_nothing(): void
    {
        $luminaire = $this->originalLuminaire();

        try {
            app(LuminaireRemovalService::class)->remove($luminaire, $this->removalData(['maintenance_at' => '2027-06-15T08:00:00Z']), $this->user->id);
            $this->fail('A future removal date must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('maintenance_at', $e->errors());
        }

        $luminaire->refresh();
        $this->assertNull($luminaire->removed_at);
        $this->assertNotNull($luminaire->active_position_id);
        $this->assertSame(0, FoMaintenanceRecord::count());
    }

    public function test_removal_within_the_margin_is_accepted(): void
    {
        $luminaire = $this->originalLuminaire();

        $result = app(LuminaireRemovalService::class)->remove($luminaire, $this->removalData([
            'maintenance_at' => now()->addMinutes(FieldOpsDateTime::FUTURE_MARGIN_MINUTES - 1)->utc()->toIso8601ZuluString(),
        ]), $this->user->id);

        $this->assertNotNull($result['luminaire']->removed_at);
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    // ── helpers ──────────────────────────────────────────────────────────────────

    private function assertSameInstant(string $expected, ?string $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertTrue(
            Carbon::parse($expected)->equalTo(Carbon::parse($actual)),
            "Expected the instant {$expected}, got {$actual}.",
        );
    }

    /** Raw column values: naive Europe/Brussels wall clock, the way the app stores dates. */
    private function assertStoredWallClock(string $expected, Luminaire $previous, bool $replacement = true): void
    {
        $this->assertSame($expected, (string) DB::table('fo_luminaires')->where('id', $previous->id)->value('removed_at'));
        $this->assertSame($expected, (string) DB::table('fo_maintenance_records')->value('maintenance_at'));

        if ($replacement) {
            $this->assertSame($expected, (string) DB::table('fo_luminaires')->whereNotNull('installed_at')->where('id', '!=', $previous->id)->value('installed_at'));
        }
    }

    private function assertNothingReplaced(Luminaire $previous): void
    {
        $this->assertSame(1, Luminaire::count());
        $this->assertSame(0, FoMaintenanceRecord::count());
        $this->assertDatabaseMissing('fo_luminaires', ['serial_number' => 'SN-REPLACEMENT-001']);
        $previous->refresh();
        $this->assertNull($previous->removed_at);
        $this->assertNull($previous->replaced_by_luminaire_id);
        $this->assertSame($previous->luminaire_position_id, $previous->active_position_id);
    }

    private function replace(Luminaire $luminaire, array $overrides = [])
    {
        return $this->actingAs($this->user)
            ->postJson("/api/v1/fieldops/luminaires/{$luminaire->id}/replacement", $this->replacementPayload($overrides));
    }

    private function replacementPayload(array $overrides = []): array
    {
        return array_merge([
            'luminaire_type_id' => $this->replacementType->id,
            'luminaire_subgroup_id' => $this->replacementSubgroup->id,
            'serial_number' => 'SN-REPLACEMENT-001',
            'replacement_reason' => 'Damaged beyond repair',
            'position_version' => 7,
        ], $overrides);
    }

    private function removalData(array $overrides = []): array
    {
        return array_merge([
            'removal_reason' => 'Frame is being decommissioned.',
            'position_version' => 7,
        ], $overrides);
    }

    private function originalLuminaire(): Luminaire
    {
        return Luminaire::factory()->create([
            'luminaire_frame_id' => $this->frame->id,
            'luminaire_type_id' => $this->originalType->id,
            'luminaire_subgroup_id' => $this->originalSubgroup->id,
            'frame_position' => 3,
            'serial_number' => 'SN-ORIGINAL-001',
            'position_version' => 7,
            'position_source' => 'frontend',
            'position_verified_by_user_id' => $this->user->id,
            'position_verified_at' => now()->subHour()->startOfSecond(),
        ])->load('position');
    }
}

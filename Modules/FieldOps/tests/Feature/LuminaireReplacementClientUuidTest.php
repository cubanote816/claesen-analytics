<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\FieldOps\Exceptions\ReplacementClientUuidReplay;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceRecord;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminaireSubgroup;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\LuminaireReplacementService;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-874: optional `client_uuid` on POST /luminaires/{luminaire}/replacement.
 *
 * Same user + same luminaire + same uuid replays the original result (200,
 * nothing written); any other owner of the uuid is a 409 (B7 rule). Existing
 * conflicts stay 422 and authorization (403) always runs first.
 */
class LuminaireReplacementClientUuidTest extends TestCase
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

    // ── Happy path and replay ────────────────────────────────────────────────

    public function test_first_call_with_client_uuid_is_201_and_stores_the_uuid(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();

        $this->replace($token, $previous, ['client_uuid' => $uuid])
            ->assertCreated()
            ->assertJsonPath('data.previous_luminaire.id', $previous->id)
            ->assertJsonPath('data.current_luminaire.client_uuid', $uuid)
            ->assertJsonPath('data.current_luminaire.serial_number', 'SN-REPLACEMENT-001');

        $this->assertDatabaseHas('fo_luminaires', ['client_uuid' => $uuid, 'serial_number' => 'SN-REPLACEMENT-001']);
        $this->assertSame(2, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    public function test_null_client_uuid_behaves_like_an_absent_one(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);

        $this->replace($token, $previous, ['client_uuid' => null])
            ->assertCreated()
            ->assertJsonPath('data.current_luminaire.client_uuid', null);

        $this->assertSame(2, Luminaire::count());
    }

    public function test_same_user_retry_with_the_same_client_uuid_replays_the_original_result_and_writes_nothing(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();

        $first = $this->replace($token, $previous, ['client_uuid' => $uuid])->assertCreated();
        $luminaires = Luminaire::withTrashed()->count();
        $records = FoMaintenanceRecord::count();
        $previousUpdatedAt = $previous->fresh()->updated_at;

        $retry = $this->replace($token, $previous, ['client_uuid' => $uuid])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.previous_luminaire.id', $first->json('data.previous_luminaire.id'))
            ->assertJsonPath('data.current_luminaire.id', $first->json('data.current_luminaire.id'))
            ->assertJsonPath('data.current_luminaire.client_uuid', $uuid)
            ->assertJsonPath('data.maintenance_record.id', $first->json('data.maintenance_record.id'));

        $this->assertEquals($first->json('data'), $retry->json('data'));
        $this->assertSame($luminaires, Luminaire::withTrashed()->count());
        $this->assertSame($records, FoMaintenanceRecord::count());
        $this->assertEquals($previousUpdatedAt, $previous->fresh()->updated_at);
    }

    public function test_retry_replays_even_when_it_is_repeated_several_times(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();

        $first = $this->replace($token, $previous, ['client_uuid' => $uuid])->assertCreated();

        foreach (range(1, 3) as $ignored) {
            $this->replace($token, $previous, ['client_uuid' => $uuid])
                ->assertOk()
                ->assertJsonPath('data.current_luminaire.id', $first->json('data.current_luminaire.id'));
        }

        $this->assertSame(2, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    public function test_retry_with_a_different_serial_still_replays_the_original(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();

        $first = $this->replace($token, $previous, ['client_uuid' => $uuid])->assertCreated();

        $this->replace($token, $previous, [
            'client_uuid' => $uuid,
            'serial_number' => 'SN-REPLACEMENT-OTHER',
            'replacement_reason' => 'A different reason',
        ])
            ->assertOk()
            ->assertJsonPath('data.current_luminaire.id', $first->json('data.current_luminaire.id'))
            ->assertJsonPath('data.current_luminaire.serial_number', 'SN-REPLACEMENT-001');

        $this->assertDatabaseMissing('fo_luminaires', ['serial_number' => 'SN-REPLACEMENT-OTHER']);
        $this->assertSame(2, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    public function test_retry_with_a_stale_position_version_still_replays_the_original(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();

        $first = $this->replace($token, $previous, ['client_uuid' => $uuid])->assertCreated();

        $this->replace($token, $previous, ['client_uuid' => $uuid, 'position_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.current_luminaire.id', $first->json('data.current_luminaire.id'));
    }

    // ── 409: the uuid belongs to somebody / something else ───────────────────

    public function test_client_uuid_owned_by_another_user_is_409_and_writes_nothing(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $ownerToken] = $this->technicianToken($client);
        [, $otherToken] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();

        $first = $this->replace($ownerToken, $previous, ['client_uuid' => $uuid])->assertCreated();

        $this->replace($otherToken, $previous, ['client_uuid' => $uuid])
            ->assertStatus(409)
            ->assertExactJson(['message' => __('fieldops::resource.luminaires.replacement.client_uuid_conflict')])
            ->assertJsonMissing(['SN-REPLACEMENT-001']);

        $this->assertSame(2, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
        $this->assertSame($first->json('data.current_luminaire.id'), Luminaire::where('client_uuid', $uuid)->value('id'));
    }

    public function test_client_uuid_already_used_for_a_replacement_of_another_luminaire_is_409(): void
    {
        [$client, $a] = $this->installationUnderClient();
        $b = $this->luminaireAt(4, 'SN-ORIGINAL-002');
        [, $token] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();

        $this->replace($token, $a, ['client_uuid' => $uuid])->assertCreated();
        $luminaires = Luminaire::count();
        $records = FoMaintenanceRecord::count();

        $this->replace($token, $b, ['client_uuid' => $uuid, 'serial_number' => 'SN-REPLACEMENT-002'])
            ->assertStatus(409)
            ->assertExactJson(['message' => __('fieldops::resource.luminaires.replacement.client_uuid_conflict')]);

        $this->assertSame($luminaires, Luminaire::count());
        $this->assertSame($records, FoMaintenanceRecord::count());
        $this->assertNull($b->fresh()->removed_at);
        $this->assertNull($b->fresh()->replaced_by_luminaire_id);
        $this->assertDatabaseMissing('fo_luminaires', ['serial_number' => 'SN-REPLACEMENT-002']);
    }

    public function test_client_uuid_of_a_plain_luminaire_create_is_409_even_for_the_same_user(): void
    {
        [, $previous] = $this->installationUnderClient();
        $token = $this->user->createToken('admin')->plainTextToken;
        $uuid = (string) Str::uuid();

        $this->withToken($token)->postJson('/api/v1/fieldops/luminaires', [
            'luminaire_frame_id' => $this->frame->id,
            'luminaire_type_id' => $this->originalType->id,
            'luminaire_subgroup_id' => $this->originalSubgroup->id,
            'serial_number' => 'SN-PLAIN-001',
            'client_uuid' => $uuid,
        ])->assertCreated();

        $this->replace($token, $previous, ['client_uuid' => $uuid])
            ->assertStatus(409)
            ->assertExactJson(['message' => __('fieldops::resource.luminaires.replacement.client_uuid_conflict')]);

        $this->assertSame(2, Luminaire::count());
        $this->assertSame(0, FoMaintenanceRecord::count());
        $this->assertNull($previous->fresh()->removed_at);
        $this->assertNull($previous->fresh()->replaced_by_luminaire_id);
    }

    public function test_client_uuid_of_a_soft_deleted_replacement_is_409(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();

        $first = $this->replace($token, $previous, ['client_uuid' => $uuid])->assertCreated();
        Luminaire::findOrFail($first->json('data.current_luminaire.id'))->delete();

        $this->replace($token, $previous, ['client_uuid' => $uuid])
            ->assertStatus(409)
            ->assertExactJson(['message' => __('fieldops::resource.luminaires.replacement.client_uuid_conflict')]);

        $this->assertSame(1, Luminaire::count());
        $this->assertSame(2, Luminaire::withTrashed()->count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    // ── 401 / 403 / 422 ──────────────────────────────────────────────────────

    public function test_unauthenticated_replacement_with_client_uuid_is_401(): void
    {
        $this->postJson('/api/v1/fieldops/luminaires/999999/replacement', ['client_uuid' => (string) Str::uuid()])
            ->assertUnauthorized();
    }

    public function test_unauthorized_roles_get_403_with_an_existing_uuid_and_never_200_or_409(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $ownerToken] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();

        $this->replace($ownerToken, $previous, ['client_uuid' => $uuid])->assertCreated();
        $luminaires = Luminaire::count();
        $records = FoMaintenanceRecord::count();

        foreach (['viewer', 'financial_manager', 'hr_manager'] as $role) {
            [, $token] = $this->tokenUser($role, null, ['fieldops.view-all-clients']);

            $this->replace($token, $previous, ['client_uuid' => $uuid])->assertForbidden();
        }

        [, $clientToken] = $this->tokenUser('client', $client);
        $this->replace($clientToken, $previous, ['client_uuid' => $uuid])->assertForbidden();

        [, $foreignToken] = $this->technicianToken(FoClient::factory()->create());
        $this->replace($foreignToken, $previous, ['client_uuid' => $uuid])->assertForbidden();

        $this->assertSame($luminaires, Luminaire::count());
        $this->assertSame($records, FoMaintenanceRecord::count());
    }

    public function test_invalid_client_uuid_is_422_and_changes_nothing(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);

        foreach (['not-a-uuid', 12345, ['x']] as $invalid) {
            $this->replace($token, $previous, ['client_uuid' => $invalid])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('client_uuid');
        }

        $this->assertSame(1, Luminaire::count());
        $this->assertSame(0, FoMaintenanceRecord::count());
        $this->assertNull($previous->fresh()->removed_at);
    }

    public function test_existing_conflicts_stay_422_with_a_fresh_client_uuid(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);

        // Stale position version.
        $stale = (string) Str::uuid();
        $this->replace($token, $previous, ['client_uuid' => $stale, 'position_version' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('position_version');
        $this->assertDatabaseMissing('fo_luminaires', ['client_uuid' => $stale]);
        $this->assertSame(1, Luminaire::count());

        // Duplicate serial number.
        $duplicate = (string) Str::uuid();
        $this->replace($token, $previous, ['client_uuid' => $duplicate, 'serial_number' => 'SN-ORIGINAL-001'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('serial_number');
        $this->assertDatabaseMissing('fo_luminaires', ['client_uuid' => $duplicate]);
        $this->assertSame(1, Luminaire::count());
        $this->assertSame(0, FoMaintenanceRecord::count());

        // Already replaced, retried with a NEW uuid.
        $this->replace($token, $previous, ['client_uuid' => (string) Str::uuid()])->assertCreated();
        $fresh = (string) Str::uuid();
        $this->replace($token, $previous, ['client_uuid' => $fresh, 'serial_number' => 'SN-REPLACEMENT-NEW'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('luminaire');
        $this->assertDatabaseMissing('fo_luminaires', ['client_uuid' => $fresh]);
        $this->assertSame(2, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    public function test_retry_without_client_uuid_is_still_422(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);

        $this->replace($token, $previous)->assertCreated();

        $this->replace($token, $previous)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('serial_number');

        $this->assertSame(2, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    // ── Client isolation ─────────────────────────────────────────────────────

    public function test_another_clients_user_cannot_probe_or_reuse_a_client_uuid(): void
    {
        [$clientA, $luminaireA] = $this->installationUnderClient();
        [, $tokenA] = $this->technicianToken($clientA);
        $uuid = (string) Str::uuid();

        $this->replace($tokenA, $luminaireA, ['client_uuid' => $uuid])->assertCreated();

        [$clientB, $luminaireB] = $this->secondInstallationUnderClient();
        [, $tokenB] = $this->technicianToken($clientB);

        // On client A's luminaire: authorization comes first.
        $this->replace($tokenB, $luminaireA, ['client_uuid' => $uuid])->assertForbidden();

        // On their own luminaire, the uuid is not theirs: 409 without leaking data.
        $this->replace($tokenB, $luminaireB, ['client_uuid' => $uuid, 'serial_number' => 'SN-B-REPLACEMENT'])
            ->assertStatus(409)
            ->assertExactJson(['message' => __('fieldops::resource.luminaires.replacement.client_uuid_conflict')]);

        $this->assertNull($luminaireB->fresh()->removed_at);
        $this->assertDatabaseMissing('fo_luminaires', ['serial_number' => 'SN-B-REPLACEMENT']);
        $this->assertSame(3, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    // ── Backoffice twin route ────────────────────────────────────────────────

    public function test_backoffice_replacement_retry_with_the_same_client_uuid_is_200(): void
    {
        [, $previous] = $this->installationUnderClient();
        [$admin] = $this->tokenUser('admin', null, ['fieldops.view-all-clients', 'fieldops.update']);
        $uuid = (string) Str::uuid();
        $url = route('fieldops.luminaire-frame-editor.luminaires.replace', ['luminaire' => $previous->id]);

        $first = $this->actingAs($admin)
            ->postJson($url, $this->payload(['client_uuid' => $uuid]))
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson($url, $this->payload(['client_uuid' => $uuid]))
            ->assertOk()
            ->assertJsonPath('data.current_luminaire.id', $first->json('data.current_luminaire.id'))
            ->assertJsonPath('data.maintenance_record.id', $first->json('data.maintenance_record.id'));

        $this->assertSame(2, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    public function test_backoffice_replacement_forbids_an_admin_without_update_even_with_an_existing_uuid(): void
    {
        [, $previous] = $this->installationUnderClient();
        [$writer] = $this->tokenUser('admin', null, ['fieldops.view-all-clients', 'fieldops.update']);
        [$reader] = $this->tokenUser('admin', null, ['fieldops.view-all-clients']);
        $uuid = (string) Str::uuid();
        $url = route('fieldops.luminaire-frame-editor.luminaires.replace', ['luminaire' => $previous->id]);

        $this->actingAs($writer)->postJson($url, $this->payload(['client_uuid' => $uuid]))->assertCreated();

        $this->actingAs($reader)->postJson($url, $this->payload(['client_uuid' => $uuid]))->assertForbidden();
    }

    // ── Concurrency ──────────────────────────────────────────────────────────

    public function test_service_aborts_without_writing_when_the_uuid_already_exists_for_the_same_replacement(): void
    {
        [, $previous] = $this->installationUnderClient();
        $uuid = (string) Str::uuid();
        $service = app(LuminaireReplacementService::class);

        $winner = $service->replace($previous, $this->payload(['client_uuid' => $uuid]), $this->user->id);
        $luminaires = Luminaire::withTrashed()->count();
        $records = FoMaintenanceRecord::count();

        try {
            // The racing request passed the controller pre-check before the winner committed.
            $service->replace($previous->fresh(), $this->payload(['client_uuid' => $uuid, 'serial_number' => 'SN-RACE']), $this->user->id);
            $this->fail('Expected ReplacementClientUuidReplay.');
        } catch (ReplacementClientUuidReplay $replay) {
            $this->assertSame($winner['current']->id, $replay->luminaire->id);
        }

        $this->assertSame($luminaires, Luminaire::withTrashed()->count());
        $this->assertSame($records, FoMaintenanceRecord::count());
        $this->assertDatabaseMissing('fo_luminaires', ['serial_number' => 'SN-RACE']);
    }

    public function test_service_aborts_without_writing_when_the_uuid_exists_for_another_luminaire(): void
    {
        [, $a] = $this->installationUnderClient();
        $b = $this->luminaireAt(4, 'SN-ORIGINAL-002');
        $uuid = (string) Str::uuid();
        $service = app(LuminaireReplacementService::class);

        $winner = $service->replace($a, $this->payload(['client_uuid' => $uuid]), $this->user->id);
        $luminaires = Luminaire::count();

        try {
            $service->replace($b, $this->payload(['client_uuid' => $uuid, 'serial_number' => 'SN-RACE']), $this->user->id);
            $this->fail('Expected ReplacementClientUuidReplay.');
        } catch (ReplacementClientUuidReplay $replay) {
            $this->assertSame($winner['current']->id, $replay->luminaire->id);
        }

        $this->assertSame($luminaires, Luminaire::count());
        $this->assertNull($b->fresh()->removed_at);
        $this->assertNull($b->fresh()->replaced_by_luminaire_id);
    }

    public function test_race_lost_inside_the_service_resolves_to_200_for_the_same_user(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [$user, $token] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();
        $payload = $this->payload(['client_uuid' => $uuid]);

        $this->app->instance(LuminaireReplacementService::class, $this->racingService(
            fn (LuminaireReplacementService $real) => $real->replace($previous, $payload, $user->id),
            fn (Luminaire $winner) => new ReplacementClientUuidReplay($winner),
        ));

        $this->replace($token, $previous, ['client_uuid' => $uuid])
            ->assertOk()
            ->assertJsonPath('data.previous_luminaire.id', $previous->id)
            ->assertJsonPath('data.current_luminaire.client_uuid', $uuid);

        $this->assertSame(2, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    public function test_race_lost_inside_the_service_resolves_to_409_for_another_user(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [$winnerUser] = $this->technicianToken($client);
        [, $loserToken] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();
        $payload = $this->payload(['client_uuid' => $uuid]);

        $this->app->instance(LuminaireReplacementService::class, $this->racingService(
            fn (LuminaireReplacementService $real) => $real->replace($previous, $payload, $winnerUser->id),
            fn (Luminaire $winner) => new ReplacementClientUuidReplay($winner),
        ));

        $this->replace($loserToken, $previous, ['client_uuid' => $uuid])
            ->assertStatus(409)
            ->assertExactJson(['message' => __('fieldops::resource.luminaires.replacement.client_uuid_conflict')]);

        $this->assertSame(2, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    public function test_client_uuid_unique_violation_resolves_to_200_for_the_same_user_instead_of_500(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [$user, $token] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();
        $payload = $this->payload(['client_uuid' => $uuid]);

        $this->app->instance(LuminaireReplacementService::class, $this->racingService(
            fn (LuminaireReplacementService $real) => $real->replace($previous, $payload, $user->id),
            fn (Luminaire $winner) => $this->clientUuidUniqueViolation(),
        ));

        $this->replace($token, $previous, ['client_uuid' => $uuid])
            ->assertOk()
            ->assertJsonPath('data.current_luminaire.client_uuid', $uuid);

        $this->assertSame(2, Luminaire::count());
        $this->assertSame(1, FoMaintenanceRecord::count());
    }

    public function test_client_uuid_unique_violation_resolves_to_409_for_another_user_instead_of_500(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [$winnerUser] = $this->technicianToken($client);
        [, $loserToken] = $this->technicianToken($client);
        $uuid = (string) Str::uuid();
        $payload = $this->payload(['client_uuid' => $uuid]);

        $this->app->instance(LuminaireReplacementService::class, $this->racingService(
            fn (LuminaireReplacementService $real) => $real->replace($previous, $payload, $winnerUser->id),
            fn (Luminaire $winner) => $this->clientUuidUniqueViolation(),
        ));

        $this->replace($loserToken, $previous, ['client_uuid' => $uuid])
            ->assertStatus(409)
            ->assertExactJson(['message' => __('fieldops::resource.luminaires.replacement.client_uuid_conflict')]);

        $this->assertSame(2, Luminaire::count());
    }

    public function test_unrelated_unique_violations_are_not_swallowed(): void
    {
        [$client, $previous] = $this->installationUnderClient();
        [, $token] = $this->technicianToken($client);

        $this->app->instance(LuminaireReplacementService::class, new class extends LuminaireReplacementService
        {
            public function replace(Luminaire $luminaire, array $data, ?int $userId): array
            {
                throw new UniqueConstraintViolationException('mysql', 'insert into fo_luminaires', [], new \Exception('Duplicate entry for key fo_luminaires_other_unique'));
            }
        });
        $this->withoutExceptionHandling();

        $this->expectException(UniqueConstraintViolationException::class);

        $this->replace($token, $previous, ['client_uuid' => (string) Str::uuid()]);
    }

    // ── Helpers (copied from LuminaireReplacementTest) ───────────────────────

    /**
     * A service whose replace() first lets a competing request win (`$winner`),
     * then fails the way the losing request of a race fails (`$failure`).
     *
     * @param  \Closure(LuminaireReplacementService): array{current: Luminaire}  $winner
     * @param  \Closure(Luminaire): \Throwable  $failure
     */
    private function racingService(\Closure $winner, \Closure $failure): LuminaireReplacementService
    {
        return new class($winner, $failure) extends LuminaireReplacementService
        {
            private bool $raced = false;

            public function __construct(private \Closure $winner, private \Closure $failure) {}

            public function replace(Luminaire $luminaire, array $data, ?int $userId): array
            {
                if (! $this->raced) {
                    $this->raced = true;
                    $result = ($this->winner)(new LuminaireReplacementService);

                    throw ($this->failure)($result['current']);
                }

                return parent::replace($luminaire, $data, $userId);
            }
        };
    }

    private function clientUuidUniqueViolation(): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException(
            'mysql',
            'insert into `fo_luminaires` (`client_uuid`) values (?)',
            [],
            new \Exception("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'fo_luminaires.fo_luminaires_client_uuid_unique'"),
        );
    }

    /** @param array<string, mixed> $overrides */
    private function replace(string $token, Luminaire $luminaire, array $overrides = [])
    {
        // The guard caches the user of the previous request; switching tokens needs a reset.
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson(
            "/api/v1/fieldops/luminaires/{$luminaire->id}/replacement",
            $this->payload($overrides),
        );
    }

    /** @return array{0: FoClient, 1: Luminaire} */
    private function installationUnderClient(): array
    {
        $client = FoClient::factory()->create();
        $complex = Complex::factory()->create(['client_id' => $client->id]);
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $structure = Structure::factory()->create();
        $structure->terrains()->attach($terrain);
        $this->frame->structures()->attach($structure);

        return [$client, $this->originalLuminaire()];
    }

    /** @return array{0: FoClient, 1: Luminaire} a second client with its own frame and luminaire */
    private function secondInstallationUnderClient(): array
    {
        $client = FoClient::factory()->create();
        $complex = Complex::factory()->create(['client_id' => $client->id]);
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $structure = Structure::factory()->create();
        $structure->terrains()->attach($terrain);
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structure);

        $luminaire = Luminaire::factory()->create([
            'luminaire_frame_id' => $frame->id,
            'luminaire_type_id' => $this->originalType->id,
            'luminaire_subgroup_id' => $this->originalSubgroup->id,
            'frame_position' => 1,
            'serial_number' => 'SN-ORIGINAL-B',
            'position_version' => 7,
        ])->load('position');

        return [$client, $luminaire];
    }

    /** @return array{0: User, 1: string} a technician assigned to the client */
    private function technicianToken(FoClient $client): array
    {
        return $this->tokenUser('technician', $client, ['fieldops.update']);
    }

    /** @return array{0: User, 1: string} */
    private function tokenUser(string $role, ?FoClient $client = null, array $permissions = []): array
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        if ($client) {
            $user->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);
        }

        return [$user, $user->createToken('test')->plainTextToken];
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'luminaire_type_id' => $this->replacementType->id,
            'luminaire_subgroup_id' => $this->replacementSubgroup->id,
            'serial_number' => 'SN-REPLACEMENT-001',
            'replacement_reason' => 'Damaged beyond repair',
            'root_cause' => 'Driver and housing failure',
            'solution_applied' => 'Installed replacement luminaire',
            'maintenance_at' => now()->toIso8601String(),
            'position_version' => 7,
        ], $overrides);
    }

    private function originalLuminaire(): Luminaire
    {
        return $this->luminaireAt(3, 'SN-ORIGINAL-001');
    }

    private function luminaireAt(int $framePosition, string $serial): Luminaire
    {
        return Luminaire::factory()->create([
            'luminaire_frame_id' => $this->frame->id,
            'luminaire_type_id' => $this->originalType->id,
            'luminaire_subgroup_id' => $this->originalSubgroup->id,
            'frame_position' => $framePosition,
            'serial_number' => $serial,
            'frame_x' => 0.2713,
            'frame_y' => 0.6842,
            'scale_x' => 1.75,
            'scale_y' => 1.75,
            'position_version' => 7,
            'position_source' => 'frontend',
            'position_verified_by_user_id' => $this->user->id,
            'position_verified_at' => now()->subHour()->startOfSecond(),
        ])->load('position');
    }
}

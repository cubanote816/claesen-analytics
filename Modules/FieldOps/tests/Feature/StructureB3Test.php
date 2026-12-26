<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
use Modules\FieldOps\Models\StructureType;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\ComplexCountsService;
use Modules\FieldOps\Services\FieldOpsClientAssignmentService;
use Modules\FieldOps\Services\FieldOpsTenantService;
use Modules\FieldOps\Services\MaintenanceEquipmentContextService;
use Modules\FieldOps\Services\StructureProximityService;
use Modules\FieldOps\Services\WorkOrderReportingService;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-836 (LightAtlas B3): structures own a complex (complex_id), get a server-side code
 * (P1, P2, ...), keep height (m) and height_cm (cm) in sync, accept an empty terrain set and
 * expose PUT/DELETE /structures/{structure}/terrains/{terrain}. Ownership moves from the
 * terrains to complex_id, with the terrains as fallback only while complex_id is null.
 */
class StructureB3Test extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/fieldops/structures';

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        foreach (['client', 'technician', 'project_manager', 'admin', 'super_admin', 'viewer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    // ── fixtures ─────────────────────────────────────────────────────────────

    /** @return array{client: FoClient, complex: Complex, t1: Terrain, t2: Terrain} */
    private function tenant(): array
    {
        $client = FoClient::factory()->create();
        $complex = Complex::factory()->create(['client_id' => $client->id]);

        return [
            'client' => $client,
            'complex' => $complex,
            't1' => Terrain::factory()->create(['complex_id' => $complex->id]),
            't2' => Terrain::factory()->create(['complex_id' => $complex->id]),
        ];
    }

    /** Broad-access writer (admin-like). */
    private function admin(array $permissions = ['fieldops.create', 'fieldops.update', 'fieldops.delete-infrastructure']): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole('admin');
        foreach (array_merge(['fieldops.view-all-clients'], $permissions) as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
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

    /** Technician scoped to the given clients, with write permissions. */
    private function technician(array $clients): User
    {
        $employee = Employee::create(['id' => 'B3-EMP-'.++$this->seq, 'name' => 'Employee '.$this->seq, 'fl_active' => true]);
        $user = UserFactory::new()->create(['employee_id' => $employee->id]);
        $user->assignRole('technician');
        foreach (['fieldops.create', 'fieldops.update'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        app(FieldOpsClientAssignmentService::class)->sync($user, array_map(fn (FoClient $c): int => $c->id, $clients));

        return $user;
    }

    private function clientUser(FoClient $client): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole('client');
        $user->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true]);

        return $user;
    }

    private function token(User $user): string
    {
        return $user->createToken('b3')->plainTextToken;
    }

    private function type(): StructureType
    {
        return StructureType::factory()->create();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge(['structure_type_id' => $this->type()->id], $overrides);
    }

    private function pole(Complex $complex, array $attributes = []): Structure
    {
        return Structure::factory()->create(array_merge(['complex_id' => $complex->id], $attributes));
    }

    // ── store: S29 / S28 ─────────────────────────────────────────────────────

    public function test_store_with_complex_id_and_empty_terrain_ids_creates_a_pole_with_code_p1(): void
    {
        $a = $this->tenant();
        $token = $this->token($this->admin());

        $this->withToken($token)->postJson(self::BASE, $this->payload([
            'complex_id' => $a['complex']->id,
            'terrain_ids' => [],
            'height_cm' => 850,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.complex_id', $a['complex']->id)
            ->assertJsonPath('data.code', 'P1')
            ->assertJsonPath('data.terrain_ids', [])
            ->assertJsonPath('data.height_cm', 850)
            ->assertJsonPath('data.height', 9);

        $this->assertDatabaseHas('fo_structures', ['complex_id' => $a['complex']->id, 'code' => 'P1', 'height_cm' => 850, 'height' => 9]);
    }

    public function test_store_with_complex_id_and_terrain_omitted_is_accepted(): void
    {
        $a = $this->tenant();

        $this->withToken($this->token($this->admin()))
            ->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id]))
            ->assertCreated()
            ->assertJsonPath('data.terrain_ids', []);
    }

    public function test_store_deduces_complex_id_from_terrain_ids_for_sport(): void
    {
        $a = $this->tenant();

        $this->withToken($this->token($this->admin()))
            ->postJson(self::BASE, $this->payload(['terrain_ids' => [$a['t1']->id, $a['t2']->id], 'height' => 8]))
            ->assertCreated()
            ->assertJsonPath('data.complex_id', $a['complex']->id)
            ->assertJsonPath('data.code', 'P1')
            ->assertJsonPath('data.terrain_ids', [$a['t1']->id, $a['t2']->id])
            ->assertJsonPath('data.height', 8)
            ->assertJsonPath('data.height_cm', 800);
    }

    public function test_store_requires_complex_id_or_a_terrain(): void
    {
        $token = $this->token($this->admin());

        $this->withToken($token)->postJson(self::BASE, $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors(['complex_id']);
        $this->withToken($token)->postJson(self::BASE, $this->payload(['terrain_ids' => []]))
            ->assertUnprocessable()->assertJsonValidationErrors(['complex_id']);

        $this->assertDatabaseCount('fo_structures', 0);
    }

    public function test_store_rejects_a_terrain_from_another_complex_than_complex_id(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();

        $this->withToken($this->token($this->admin()))
            ->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id, 'terrain_ids' => [$b['t1']->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['terrain_ids']);

        $this->assertDatabaseCount('fo_structures', 0);
    }

    public function test_store_rejects_an_unknown_complex(): void
    {
        $this->withToken($this->token($this->admin()))
            ->postJson(self::BASE, $this->payload(['complex_id' => 999999]))
            ->assertUnprocessable()->assertJsonValidationErrors(['complex_id']);
    }

    public function test_store_rejects_height_cm_out_of_range(): void
    {
        $a = $this->tenant();
        $token = $this->token($this->admin());

        foreach ([299, 8001, 0, -5] as $bad) {
            $this->withToken($token)
                ->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id, 'height_cm' => $bad]))
                ->assertUnprocessable()->assertJsonValidationErrors(['height_cm']);
        }

        $this->assertDatabaseCount('fo_structures', 0);

        $this->withToken($token)->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id, 'height_cm' => 300]))
            ->assertCreated()->assertJsonPath('data.height', 3);
        $this->withToken($token)->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id, 'height_cm' => 8000]))
            ->assertCreated()->assertJsonPath('data.height', 80);
    }

    public function test_code_is_server_generated_and_ignored_on_input(): void
    {
        $a = $this->tenant();

        $this->withToken($this->token($this->admin()))
            ->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id, 'code' => 'HACK9']))
            ->assertCreated()
            ->assertJsonPath('data.code', 'P1');

        $this->assertDatabaseMissing('fo_structures', ['code' => 'HACK9']);
    }

    public function test_codes_are_sequential_independent_per_complex_and_never_reused_after_soft_delete(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $token = $this->token($this->admin());

        $codes = [];
        foreach ([$a, $a, $a, $b] as $tenant) {
            $codes[] = $this->withToken($token)
                ->postJson(self::BASE, $this->payload(['complex_id' => $tenant['complex']->id]))
                ->assertCreated()->json('data.code');
        }
        $this->assertSame(['P1', 'P2', 'P3', 'P1'], $codes);

        Structure::query()->where('complex_id', $a['complex']->id)->where('code', 'P3')->firstOrFail()->delete();

        $this->withToken($token)->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id]))
            ->assertCreated()->assertJsonPath('data.code', 'P4');
    }

    public function test_model_creation_with_complex_id_assigns_the_next_code(): void
    {
        $a = $this->tenant();

        $first = $this->pole($a['complex']);
        $second = $this->pole($a['complex']);
        $legacy = Structure::factory()->create();

        $this->assertSame('P1', $first->code);
        $this->assertSame('P2', $second->code);
        $this->assertNull($legacy->code);
        $this->assertNull($legacy->complex_id);
    }

    public function test_code_generation_locks_the_complex_row_inside_a_transaction(): void
    {
        $a = $this->tenant();
        $token = $this->token($this->admin());
        $payload = $this->payload(['complex_id' => $a['complex']->id]);
        $captured = [];
        DB::listen(function ($query) use (&$captured): void {
            if (str_contains(strtolower($query->sql), 'for update')) {
                $captured[] = ['sql' => $query->sql, 'level' => DB::transactionLevel()];
            }
        });

        $this->withToken($token)->postJson(self::BASE, $payload)->assertCreated();

        $this->assertNotEmpty($captured, 'The complex row must be locked with FOR UPDATE.');
        $this->assertStringContainsString('fo_complexes', $captured[0]['sql']);
        $this->assertGreaterThanOrEqual(1, $captured[0]['level']);
    }

    public function test_interleaved_creations_never_collide_and_the_database_rejects_a_duplicate_code(): void
    {
        $a = $this->tenant();

        $codes = [];
        for ($i = 0; $i < 6; $i++) {
            $codes[] = $this->pole($a['complex'])->code;
            if ($i === 2) {
                Structure::query()->where('code', 'P2')->where('complex_id', $a['complex']->id)->firstOrFail()->delete();
            }
        }

        $this->assertSame(['P1', 'P2', 'P3', 'P4', 'P5', 'P6'], $codes);

        $this->expectException(QueryException::class);
        DB::table('fo_structures')->insert([
            'structure_type_id' => $this->type()->id,
            'complex_id' => $a['complex']->id,
            'code' => 'P1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ── auth / roles ─────────────────────────────────────────────────────────

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex']);

        $this->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id]))->assertUnauthorized();
        $this->putJson(self::BASE."/{$pole->id}/terrains/{$a['t1']->id}")->assertUnauthorized();
        $this->deleteJson(self::BASE."/{$pole->id}/terrains/{$a['t1']->id}")->assertUnauthorized();
    }

    public function test_read_only_and_client_users_cannot_write(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex']);

        foreach ([$this->viewer(), $this->clientUser($a['client'])] as $user) {
            $token = $this->token($user);
            $this->withToken($token)->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id]))->assertForbidden();
            $this->withToken($token)->putJson(self::BASE."/{$pole->id}/terrains/{$a['t1']->id}")->assertForbidden();
            $this->withToken($token)->deleteJson(self::BASE."/{$pole->id}/terrains/{$a['t1']->id}")->assertForbidden();
        }

        $this->assertDatabaseCount('fo_structure_terrain', 0);
    }

    public function test_assigned_technician_and_project_manager_can_write(): void
    {
        $a = $this->tenant();
        $pm = $this->admin(['fieldops.create', 'fieldops.update']);
        $tech = $this->technician([$a['client']]);

        foreach ([$tech, $pm] as $user) {
            $token = $this->token($user);
            $created = $this->withToken($token)->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id]))
                ->assertCreated()->json('data.id');
            $this->withToken($token)->putJson(self::BASE."/{$created}/terrains/{$a['t1']->id}")->assertOk();
            $this->withToken($token)->deleteJson(self::BASE."/{$created}/terrains/{$a['t1']->id}")->assertOk();
        }
    }

    public function test_technician_cannot_create_in_a_complex_of_an_unassigned_client(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $tech = $this->technician([$a['client']]);

        $this->withToken($this->token($tech))
            ->postJson(self::BASE, $this->payload(['complex_id' => $b['complex']->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['complex_id']);

        $this->assertDatabaseCount('fo_structures', 0);
    }

    // ── update ───────────────────────────────────────────────────────────────

    public function test_update_allows_empty_terrain_ids_when_the_pole_has_a_complex(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex']);
        $pole->terrains()->attach([$a['t1']->id, $a['t2']->id]);

        $this->withToken($this->token($this->admin()))
            ->putJson(self::BASE."/{$pole->id}", ['terrain_ids' => []])
            ->assertOk()
            ->assertJsonPath('data.terrain_ids', [])
            ->assertJsonPath('data.complex_id', $a['complex']->id);

        $this->assertDatabaseCount('fo_structure_terrain', 0);
    }

    public function test_update_still_requires_a_terrain_when_the_pole_has_no_complex(): void
    {
        $a = $this->tenant();
        $legacy = Structure::factory()->create();
        $legacy->terrains()->attach($a['t1']->id);

        $this->withToken($this->token($this->admin()))
            ->putJson(self::BASE."/{$legacy->id}", ['terrain_ids' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['terrain_ids']);

        $this->assertDatabaseCount('fo_structure_terrain', 1);
    }

    public function test_update_rejects_terrains_of_another_complex(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $pole = $this->pole($a['complex']);

        $this->withToken($this->token($this->admin()))
            ->putJson(self::BASE."/{$pole->id}", ['terrain_ids' => [$b['t1']->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['terrain_ids']);
    }

    public function test_update_keeps_complex_id_and_code_immutable(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $pole = $this->pole($a['complex']);

        $this->withToken($this->token($this->admin()))
            ->putJson(self::BASE."/{$pole->id}", ['complex_id' => $b['complex']->id, 'code' => 'P99', 'lat' => 51.5])
            ->assertOk()
            ->assertJsonPath('data.complex_id', $a['complex']->id)
            ->assertJsonPath('data.code', 'P1');

        $this->assertDatabaseHas('fo_structures', ['id' => $pole->id, 'complex_id' => $a['complex']->id, 'code' => 'P1']);
    }

    public function test_update_height_stays_in_sync_from_both_sides(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex'], ['height' => null]);
        $token = $this->token($this->admin());

        $this->withToken($token)->putJson(self::BASE."/{$pole->id}", ['height_cm' => 1050])
            ->assertOk()->assertJsonPath('data.height_cm', 1050)->assertJsonPath('data.height', 11);

        $this->withToken($token)->putJson(self::BASE."/{$pole->id}", ['height' => 9])
            ->assertOk()->assertJsonPath('data.height', 9)->assertJsonPath('data.height_cm', 900);

        $this->withToken($token)->putJson(self::BASE."/{$pole->id}", ['height' => 450])
            ->assertOk()->assertJsonPath('data.height', 5)->assertJsonPath('data.height_cm', 450);

        $this->withToken($token)->putJson(self::BASE."/{$pole->id}", ['height' => 100])
            ->assertOk()->assertJsonPath('data.height', 100)->assertJsonPath('data.height_cm', null);

        $this->withToken($token)->putJson(self::BASE."/{$pole->id}", ['height_cm' => null])
            ->assertOk()->assertJsonPath('data.height', null)->assertJsonPath('data.height_cm', null);

        $this->withToken($token)->putJson(self::BASE."/{$pole->id}", ['height_cm' => 100])
            ->assertUnprocessable()->assertJsonValidationErrors(['height_cm']);
    }

    public function test_height_cm_wins_when_both_are_sent(): void
    {
        $a = $this->tenant();

        $this->withToken($this->token($this->admin()))
            ->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id, 'height' => 3, 'height_cm' => 1200]))
            ->assertCreated()->assertJsonPath('data.height_cm', 1200)->assertJsonPath('data.height', 12);
    }

    public function test_sport_height_only_sync_on_create(): void
    {
        $a = $this->tenant();
        $token = $this->token($this->admin());

        $cases = [[8, 8, 800], [60, 60, 6000], [350, 4, 350], [100, 100, null], [0, 0, null]];
        foreach ($cases as [$sent, $height, $cm]) {
            $this->withToken($token)
                ->postJson(self::BASE, $this->payload(['complex_id' => $a['complex']->id, 'height' => $sent]))
                ->assertCreated()
                ->assertJsonPath('data.height', $height)
                ->assertJsonPath('data.height_cm', $cm);
        }
    }

    // ── PUT / DELETE terrain ─────────────────────────────────────────────────

    public function test_put_terrain_attaches_idempotently_and_returns_the_structure(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex']);
        $token = $this->token($this->admin());

        foreach ([1, 2] as $_) {
            $this->withToken($token)->putJson(self::BASE."/{$pole->id}/terrains/{$a['t1']->id}")
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.id', $pole->id)
                ->assertJsonPath('data.terrain_ids', [$a['t1']->id])
                ->assertJsonPath('data.terrains.0.id', $a['t1']->id);
        }

        $this->assertDatabaseCount('fo_structure_terrain', 1);
    }

    public function test_put_terrain_of_another_complex_is_unprocessable(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $pole = $this->pole($a['complex']);

        $this->withToken($this->token($this->admin()))
            ->putJson(self::BASE."/{$pole->id}/terrains/{$b['t1']->id}")
            ->assertUnprocessable()->assertJsonValidationErrors(['terrain']);

        $this->assertDatabaseCount('fo_structure_terrain', 0);
    }

    public function test_put_terrain_on_a_legacy_pole_must_match_its_existing_terrains(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $legacy = Structure::factory()->create();
        $legacy->terrains()->attach($a['t1']->id);
        $token = $this->token($this->admin());

        $this->withToken($token)->putJson(self::BASE."/{$legacy->id}/terrains/{$b['t1']->id}")->assertUnprocessable();
        $this->withToken($token)->putJson(self::BASE."/{$legacy->id}/terrains/{$a['t2']->id}")
            ->assertOk()->assertJsonPath('data.terrain_ids', [$a['t1']->id, $a['t2']->id]);
    }

    public function test_delete_terrain_detaches_idempotently_down_to_zero_terrains(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex']);
        $pole->terrains()->attach([$a['t1']->id, $a['t2']->id]);
        $token = $this->token($this->admin());

        $this->withToken($token)->deleteJson(self::BASE."/{$pole->id}/terrains/{$a['t1']->id}")
            ->assertOk()->assertJsonPath('data.terrain_ids', [$a['t2']->id]);
        $this->withToken($token)->deleteJson(self::BASE."/{$pole->id}/terrains/{$a['t2']->id}")
            ->assertOk()->assertJsonPath('data.terrain_ids', [])->assertJsonPath('data.complex_id', $a['complex']->id);
        $this->withToken($token)->deleteJson(self::BASE."/{$pole->id}/terrains/{$a['t2']->id}")
            ->assertOk()->assertJsonPath('data.terrain_ids', []);

        $this->assertDatabaseHas('fo_structures', ['id' => $pole->id, 'complex_id' => $a['complex']->id, 'deleted_at' => null]);
    }

    public function test_delete_terrain_does_not_crash_before_b4_adds_the_terrain_columns(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex']);
        $pole->terrains()->attach($a['t1']->id);

        // fo_luminaire_frames.terrain_id / fo_luminaire_positions.terrain_id arrive with B4.
        $this->withToken($this->token($this->admin()))
            ->deleteJson(self::BASE."/{$pole->id}/terrains/{$a['t1']->id}")
            ->assertOk();
    }

    public function test_terrain_routes_return_404_for_missing_records(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex']);
        $token = $this->token($this->admin());

        $this->withToken($token)->putJson(self::BASE."/{$pole->id}/terrains/999999")->assertNotFound();
        $this->withToken($token)->putJson(self::BASE.'/999999/terrains/'.$a['t1']->id)->assertNotFound();
        $this->withToken($token)->deleteJson(self::BASE."/{$pole->id}/terrains/999999")->assertNotFound();
    }

    public function test_terrain_routes_are_isolated_between_clients(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $poleA = $this->pole($a['complex']);
        $poleB = $this->pole($b['complex']);
        $poleB->terrains()->attach($b['t1']->id);
        $tech = $this->technician([$a['client']]);
        $token = $this->token($tech);

        // Pole of another client.
        $this->withToken($token)->putJson(self::BASE."/{$poleB->id}/terrains/{$b['t2']->id}")->assertForbidden();
        $this->withToken($token)->deleteJson(self::BASE."/{$poleB->id}/terrains/{$b['t1']->id}")->assertForbidden();
        // Own pole, terrain of another client.
        $this->withToken($token)->putJson(self::BASE."/{$poleA->id}/terrains/{$b['t1']->id}")->assertForbidden();
        $this->withToken($token)->deleteJson(self::BASE."/{$poleA->id}/terrains/{$b['t1']->id}")->assertForbidden();

        $this->assertDatabaseCount('fo_structure_terrain', 1);
        $this->assertDatabaseHas('fo_structure_terrain', ['structure_id' => $poleB->id, 'terrain_id' => $b['t1']->id]);
    }

    // ── index filter ─────────────────────────────────────────────────────────

    public function test_index_filters_by_complex_id_with_terrain_fallback_for_legacy_poles(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $owned = $this->pole($a['complex']);
        $legacy = Structure::factory()->create();
        $legacy->terrains()->attach($a['t1']->id);
        $other = $this->pole($b['complex']);
        $legacyOther = Structure::factory()->create();
        $legacyOther->terrains()->attach($b['t1']->id);

        $ids = collect($this->withToken($this->token($this->admin()))
            ->getJson(self::BASE.'?complex_id='.$a['complex']->id)->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();

        $this->assertSame(collect([$owned->id, $legacy->id])->sort()->values()->all(), $ids);
        $this->assertNotContains($other->id, $ids);
        $this->assertNotContains($legacyOther->id, $ids);
    }

    public function test_resource_exposes_the_new_fields_and_keeps_the_legacy_ones(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex'], ['height' => 8]);
        $pole->terrains()->attach($a['t1']->id);

        $this->withToken($this->token($this->admin()))->getJson(self::BASE."/{$pole->id}")
            ->assertOk()
            ->assertJsonPath('data.complex_id', $a['complex']->id)
            ->assertJsonPath('data.code', 'P1')
            ->assertJsonPath('data.height', 8)
            ->assertJsonPath('data.height_cm', 800)
            ->assertJsonPath('data.terrain_ids', [$a['t1']->id])
            ->assertJsonPath('data.terrains.0.id', $a['t1']->id);
    }

    // ── S30: ownership / isolation ───────────────────────────────────────────

    public function test_a_pole_without_terrains_is_owned_through_complex_id_and_fails_closed_otherwise(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $poleA = $this->pole($a['complex']);
        $poleB = $this->pole($b['complex']);
        $orphan = Structure::factory()->create(); // complex_id null, 0 terrains
        $tenants = app(FieldOpsTenantService::class);
        $techA = $this->technician([$a['client']]);

        $visible = $tenants->scopeForUser(Structure::query(), $techA, Structure::class)->pluck('id')->all();
        $this->assertSame([$poleA->id], $visible);
        $this->assertTrue($tenants->canView($techA, $poleA));
        $this->assertFalse($tenants->canView($techA, $poleB));
        $this->assertFalse($tenants->canView($techA, $orphan));
        $this->assertSame([$a['client']->id], $tenants->ownerClientIds($poleA)->all());
        $this->assertSame([], $tenants->ownerClientIds($orphan)->all());

        $token = $this->token($techA);
        $this->withToken($token)->getJson(self::BASE."/{$poleA->id}")->assertOk();
        $this->withToken($token)->getJson(self::BASE."/{$poleB->id}")->assertForbidden();
        $this->withToken($token)->getJson(self::BASE."/{$orphan->id}")->assertForbidden();
        $this->assertSame([$poleA->id], collect($this->withToken($token)->getJson(self::BASE)->json('data'))->pluck('id')->all());
    }

    public function test_complex_id_takes_precedence_over_terrains_for_ownership(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $pole = $this->pole($a['complex']);
        // Stale link to a terrain of another client must not hand the pole to client B.
        $pole->terrains()->attach($b['t1']->id);

        $tenants = app(FieldOpsTenantService::class);
        $techB = $this->technician([$b['client']]);

        $this->assertSame([], $tenants->scopeForUser(Structure::query(), $techB, Structure::class)->pluck('id')->all());
        $this->assertFalse($tenants->canView($techB, $pole));
        $this->assertSame([$a['client']->id], $tenants->ownerClientIds($pole)->all());
    }

    public function test_legacy_pole_without_complex_id_keeps_the_terrain_fallback(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $legacy = Structure::factory()->create();
        $legacy->terrains()->attach($a['t1']->id);
        $straddling = Structure::factory()->create();
        $straddling->terrains()->attach([$a['t1']->id, $b['t1']->id]);
        $tenants = app(FieldOpsTenantService::class);
        $techA = $this->technician([$a['client']]);

        $this->assertSame([$legacy->id], $tenants->scopeForUser(Structure::query(), $techA, Structure::class)->pluck('id')->all());
        $this->assertTrue($tenants->canView($techA, $legacy));
        $this->assertFalse($tenants->canView($techA, $straddling));
    }

    public function test_frames_luminaires_of_a_pole_without_terrains_follow_complex_id(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        [$frameA, $luminaireA] = $this->frameWithLuminaire($this->pole($a['complex']));
        [$frameB, $luminaireB] = $this->frameWithLuminaire($this->pole($b['complex']));
        $tenants = app(FieldOpsTenantService::class);
        $techA = $this->technician([$a['client']]);

        $this->assertSame([$frameA->id], $tenants->scopeForUser(LuminaireFrame::query(), $techA, LuminaireFrame::class)->pluck('id')->all());
        $this->assertSame([$luminaireA->id], $tenants->scopeForUser(Luminaire::query(), $techA, Luminaire::class)->pluck('id')->all());
        $this->assertTrue($tenants->canView($techA, $frameA));
        $this->assertFalse($tenants->canView($techA, $frameB));
        $this->assertTrue($tenants->canView($techA, $luminaireA));
        $this->assertFalse($tenants->canView($techA, $luminaireB));
    }

    public function test_open_work_order_grants_the_pole_chain_even_without_terrains(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $pole = $this->pole($b['complex']);
        [, $luminaire] = $this->frameWithLuminaire($pole);
        $tech = $this->technician([$a['client']]);
        $this->order($luminaire, MaintenanceWorkOrderStatus::ASSIGNED, $tech->employee_id);

        $tenants = app(FieldOpsTenantService::class);
        $this->assertTrue($tenants->canView($tech, $pole));
        $this->assertTrue($tenants->canView($tech, $b['complex']));
    }

    public function test_client_portal_shows_poles_through_their_terrains_only(): void
    {
        $a = $this->tenant();
        $withTerrain = $this->pole($a['complex']);
        $withTerrain->terrains()->attach($a['t1']->id);
        $this->pole($a['complex']); // no terrain: not part of the terrain-based portal tree
        $client = $this->clientUser($a['client']);

        $response = $this->withToken($this->token($client))
            ->getJson('/api/v1/fieldops/client-portal/infrastructure')->assertOk();

        $structureIds = collect($response->json('data.0.terrains'))->flatMap(fn ($t) => collect($t['structures'])->pluck('id'))->all();
        $this->assertSame([$withTerrain->id], $structureIds);
    }

    // ── S30: consumers ───────────────────────────────────────────────────────

    public function test_complex_counts_count_a_multi_terrain_pole_once_and_a_zero_terrain_pole(): void
    {
        $a = $this->tenant();
        $multi = $this->pole($a['complex']);
        $multi->terrains()->attach([$a['t1']->id, $a['t2']->id]);
        $zero = $this->pole($a['complex']);
        $legacy = Structure::factory()->create();
        $legacy->terrains()->attach($a['t1']->id);
        $deleted = $this->pole($a['complex']);
        $deleted->delete();
        $this->frameWithLuminaire($multi);
        $this->frameWithLuminaire($zero);
        $this->frameWithLuminaire($legacy);

        $counts = app(ComplexCountsService::class)->forComplexes([$a['complex']->id], $this->admin());

        $this->assertSame(2, $counts[$a['complex']->id]['terrains']);
        $this->assertSame(3, $counts[$a['complex']->id]['structures']); // multi, zero, legacy
        $this->assertSame(3, $counts[$a['complex']->id]['luminaires']);
    }

    public function test_complex_counts_include_open_work_orders_of_zero_terrain_poles(): void
    {
        $a = $this->tenant();
        $admin = $this->admin();
        [, $luminaire] = $this->frameWithLuminaire($this->pole($a['complex']));
        $this->order($luminaire, MaintenanceWorkOrderStatus::ASSIGNED);

        $counts = app(ComplexCountsService::class)->forComplexes([$a['complex']->id], $admin);

        $this->assertSame(1, $counts[$a['complex']->id]['open_work_orders']);
    }

    public function test_luminaire_index_filters_by_complex_id_for_zero_terrain_and_legacy_poles(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        [, $zero] = $this->frameWithLuminaire($this->pole($a['complex']));
        $legacy = Structure::factory()->create();
        $legacy->terrains()->attach($a['t1']->id);
        [, $legacyLuminaire] = $this->frameWithLuminaire($legacy);
        [, $other] = $this->frameWithLuminaire($this->pole($b['complex']));

        $ids = collect($this->withToken($this->token($this->admin()))
            ->getJson('/api/v1/fieldops/luminaires?complex_id='.$a['complex']->id)->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();

        $this->assertSame(collect([$zero->id, $legacyLuminaire->id])->sort()->values()->all(), $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_proximity_service_finds_a_zero_terrain_pole_in_the_same_complex(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        $near = $this->pole($a['complex'], ['lat' => 51.0, 'lng' => 5.0]);
        $this->pole($b['complex'], ['lat' => 51.0, 'lng' => 5.0]);

        $match = app(StructureProximityService::class)->findNearbyStructure([$a['t1']->id], 51.0, 5.0, 10);

        $this->assertNotNull($match);
        $this->assertSame($near->id, $match['structure']->id);
    }

    public function test_equipment_context_resolves_complex_and_client_for_a_zero_terrain_pole(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex']);
        [, $luminaire] = $this->frameWithLuminaire($pole);

        $context = app(MaintenanceEquipmentContextService::class)->resolve(Luminaire::class, $luminaire->id);

        $this->assertSame($a['client']->id, $context['client_id']);
        $this->assertSame($a['complex']->id, $context['complex_id']);
        $this->assertSame($pole->id, $context['structure_id']);
        $this->assertNull($context['terrain_id']);
        $this->assertSame($a['complex']->name, $context['site_label']);
    }

    public function test_equipment_context_prefers_complex_id_over_the_first_terrain(): void
    {
        $a = $this->tenant();
        $pole = $this->pole($a['complex']);
        $pole->terrains()->attach($a['t1']->id);
        [, $luminaire] = $this->frameWithLuminaire($pole);

        $context = app(MaintenanceEquipmentContextService::class)->resolve(Luminaire::class, $luminaire->id);

        $this->assertSame($a['complex']->id, $context['complex_id']);
        $this->assertSame($a['t1']->id, $context['terrain_id']);
    }

    public function test_work_order_reporting_complex_filter_matches_zero_terrain_poles_and_legacy_poles(): void
    {
        $a = $this->tenant();
        $b = $this->tenant();
        [, $zero] = $this->frameWithLuminaire($this->pole($a['complex']));
        $legacy = Structure::factory()->create();
        $legacy->terrains()->attach($a['t1']->id);
        [, $legacyLuminaire] = $this->frameWithLuminaire($legacy);
        [, $other] = $this->frameWithLuminaire($this->pole($b['complex']));
        $orders = [];
        foreach ([$zero, $legacyLuminaire, $other] as $luminaire) {
            $orders[$luminaire->id] = $this->order($luminaire, MaintenanceWorkOrderStatus::ASSIGNED);
        }

        $ids = app(WorkOrderReportingService::class)
            ->query($this->admin(), ['complex_id' => $a['complex']->id])
            ->pluck('fo_maintenance_work_orders.id')->sort()->values()->all();

        $this->assertSame(
            collect([$orders[$zero->id]->id, $orders[$legacyLuminaire->id]->id])->sort()->values()->all(),
            $ids,
        );
    }

    private function order(Luminaire $luminaire, MaintenanceWorkOrderStatus $status, ?string $employeeId = null): FoMaintenanceWorkOrder
    {
        $type = FoMaintenanceType::query()->where('code', 'preventive')->first()
            ?? FoMaintenanceType::factory()->preventive()->create();

        return FoMaintenanceWorkOrder::factory()->create([
            'fo_maintenance_type_id' => $type->id,
            'maintainable_id' => $luminaire->id,
            'maintainable_type' => $luminaire::class,
            'status' => $status,
            'assigned_employee_id' => $employeeId,
        ]);
    }

    /** @return array{0: LuminaireFrame, 1: Luminaire} */
    private function frameWithLuminaire(Structure $structure): array
    {
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structure);
        $luminaire = Luminaire::factory()->create(['luminaire_frame_id' => $frame->id]);

        return [$frame, $luminaire];
    }
}

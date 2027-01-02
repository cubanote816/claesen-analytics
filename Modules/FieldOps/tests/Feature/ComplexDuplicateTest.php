<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\ComplexDuplicateService;
use Modules\FieldOps\Services\ComplexRelationDeliverySyncService;
use Modules\FieldOps\Services\ComplexSportsFacilityService;
use Modules\FieldOps\Support\SportsReviewReason;
use Modules\Intelligence\Services\GeminiService;
use Modules\Performance\Models\Mirror\MirrorRelationDelivery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-938 (019 phase 3, slice R1; owner decisions S18 (1) and (2)) — a person marks a complex as the duplicate of
 * another (`fo_complexes.duplicate_of_complex_id` + who/when). It is hidden from the LightAtlas map only (list and
 * detail map), independent of `is_sports_facility`, left out of «To review», never written by the API or the nightly sync.
 */
class ComplexDuplicateTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/fieldops';

    private const COLUMNS = ['duplicate_of_complex_id', 'duplicate_marked_by_user_id', 'duplicate_marked_at'];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));

        foreach (['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (['super_admin', 'admin', 'project_manager'] as $role) {
            Role::findOrCreate($role, 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update']);
        }
        Role::findOrCreate('technician', 'web')->syncPermissions(['fieldops.create', 'fieldops.update']);
        Role::findOrCreate('client', 'web')->syncPermissions([]);

        $this->admin = $this->userWithRole('admin');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function asUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('cla-938')->plainTextToken);
    }

    private function service(): ComplexDuplicateService
    {
        return app(ComplexDuplicateService::class);
    }

    private function mark(Complex $duplicate, Complex $kept): void
    {
        $this->service()->markAsDuplicate($duplicate, $kept, $this->admin);
    }

    /** @return array<string, mixed> */
    private function row(Complex $complex): array
    {
        return (array) DB::table('fo_complexes')->where('id', $complex->id)->first();
    }

    private function assertNotMarked(Complex $complex): void
    {
        $row = $this->row($complex);
        foreach (self::COLUMNS as $column) {
            $this->assertNull($row[$column], "{$column} must stay null");
        }
    }

    private function assertRejected(callable $action, string $messageFragment): void
    {
        try {
            $action();
            $this->fail('The change must be rejected with a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('duplicate_of_complex_id', $e->errors());
            $this->assertStringContainsString($messageFragment, $e->errors()['duplicate_of_complex_id'][0]);
        }
    }

    private function addField(Complex $complex, array $extra = []): Terrain
    {
        return Terrain::factory()->create(['complex_id' => $complex->id] + $extra);
    }

    private function addPole(Complex $complex, array $extra = []): Structure
    {
        return Structure::factory()->create(['complex_id' => $complex->id] + $extra);
    }

    private function addBoard(Complex $complex): ElectricalBoard
    {
        $board = ElectricalBoard::factory()->create();
        $complex->electricalBoards()->attach($board);

        return $board;
    }

    // ---------------------------------------------------------------- schema

    public function test_migration_adds_nullable_columns_with_null_on_delete_foreign_keys_and_is_reversible(): void
    {
        $this->assertTrue(Schema::hasColumns('fo_complexes', self::COLUMNS));

        $complex = Complex::factory()->create();
        $this->assertNotMarked($complex);

        $migration = require base_path('Modules/FieldOps/database/migrations/2027_01_01_046_add_duplicate_marker_to_fo_complexes.php');
        $migration->down();
        foreach (self::COLUMNS as $column) {
            $this->assertFalse(Schema::hasColumn('fo_complexes', $column), "{$column} must be dropped");
        }

        $migration->up();
        $this->assertTrue(Schema::hasColumns('fo_complexes', self::COLUMNS));
        $migration->up(); // idempotent
        $this->assertTrue(Schema::hasColumns('fo_complexes', self::COLUMNS));
    }

    public function test_deleting_the_kept_complex_or_the_marking_user_keeps_the_duplicate_and_clears_the_reference(): void
    {
        $kept = Complex::factory()->create();
        $duplicate = Complex::factory()->create();
        $marker = $this->userWithRole('admin');
        $this->service()->markAsDuplicate($duplicate, $kept, $marker);

        $marker->delete();
        $row = $this->row($duplicate);
        $this->assertSame($kept->id, (int) $row['duplicate_of_complex_id']);
        $this->assertNull($row['duplicate_marked_by_user_id']);
        $this->assertNotNull($row['duplicate_marked_at']);

        DB::table('fo_complexes')->where('id', $kept->id)->delete();
        $row = $this->row($duplicate);
        $this->assertNull($row['duplicate_of_complex_id']);
    }

    // ---------------------------------------------------------------- service: mark / unmark

    public function test_mark_records_who_and_when_touches_only_the_duplicate_and_does_not_bump_the_version(): void
    {
        $kept = Complex::factory()->create();
        $duplicate = Complex::factory()->create();
        $bystander = Complex::factory()->create();
        $versionBefore = (int) $duplicate->fresh()->version;

        $this->travelTo(now()->startOfSecond());
        $this->service()->markAsDuplicate($duplicate, $kept, $this->admin);

        $fresh = $duplicate->fresh();
        $this->assertSame($kept->id, $fresh->duplicate_of_complex_id);
        $this->assertSame($this->admin->id, $fresh->duplicate_marked_by_user_id);
        $this->assertEquals(now(), $fresh->duplicate_marked_at);
        $this->assertSame($versionBefore, (int) $fresh->version, 'pending offline changes must still apply');
        $this->assertSame($kept->id, $fresh->duplicateOf->id);
        $this->assertSame($this->admin->id, $fresh->duplicateMarkedBy->id);
        $this->assertSame([$duplicate->id], $kept->duplicates()->pluck('id')->all());

        $this->assertNotMarked($kept);
        $this->assertNotMarked($bystander);
    }

    public function test_mark_is_allowed_across_different_clients(): void
    {
        $kept = Complex::factory()->create(['client_id' => FoClient::factory()->create()->id]);
        $duplicate = Complex::factory()->create(['client_id' => FoClient::factory()->create()->id]);

        $this->mark($duplicate, $kept);

        $this->assertSame($kept->id, $duplicate->fresh()->duplicate_of_complex_id);
    }

    public function test_unmark_clears_all_three_columns_and_a_second_unmark_is_a_no_op(): void
    {
        $kept = Complex::factory()->create();
        $duplicate = Complex::factory()->create();
        $this->mark($duplicate, $kept);

        $this->assertTrue($this->service()->unmark($duplicate, $this->admin));
        $this->assertNotMarked($duplicate);

        $this->assertFalse($this->service()->unmark($duplicate, $this->admin));
        $this->assertFalse($this->service()->unmark($kept, $this->admin));
        $this->assertNotMarked($kept);
    }

    public function test_marking_again_against_the_same_complex_is_a_no_op_and_against_another_one_repoints_it(): void
    {
        $kept = Complex::factory()->create();
        $other = Complex::factory()->create();
        $duplicate = Complex::factory()->create();

        $this->travelTo(now()->startOfSecond());
        $this->mark($duplicate, $kept);
        $firstAt = $duplicate->fresh()->duplicate_marked_at;

        $this->travel(5)->minutes();
        $this->service()->markAsDuplicate($duplicate->fresh(), $kept, $this->userWithRole('super_admin'));
        $this->assertEquals($firstAt, $duplicate->fresh()->duplicate_marked_at);
        $this->assertSame($this->admin->id, $duplicate->fresh()->duplicate_marked_by_user_id);

        $this->service()->markAsDuplicate($duplicate->fresh(), $other, $this->admin);
        $this->assertSame($other->id, $duplicate->fresh()->duplicate_of_complex_id);
        $this->assertEquals(now(), $duplicate->fresh()->duplicate_marked_at);
    }

    public function test_a_complex_cannot_be_its_own_duplicate(): void
    {
        $complex = Complex::factory()->create();

        $this->assertRejected(fn () => $this->mark($complex, $complex), 'itself');
        $this->assertNotMarked($complex);
    }

    public function test_the_kept_complex_cannot_itself_be_a_duplicate_so_there_are_no_chains_or_cycles(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();
        $c = Complex::factory()->create();
        $this->mark($b, $a);

        // chain: c -> b -> a
        $this->assertRejected(fn () => $this->mark($c, $b), 'already a duplicate');
        $this->assertNotMarked($c);

        // cycle: a -> b -> a
        $this->assertRejected(fn () => $this->mark($a, $b), 'already a duplicate');
        $this->assertNotMarked($a);
        $this->assertSame($a->id, $b->fresh()->duplicate_of_complex_id);
    }

    public function test_a_complex_that_others_point_to_cannot_become_a_duplicate(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();
        $c = Complex::factory()->create();
        $this->mark($b, $a);

        // a is the kept one of b: marking a as a duplicate of c would make b -> a -> c.
        $this->assertRejected(fn () => $this->mark($a, $c), 'marked as duplicates of this site');
        $this->assertNotMarked($a);
        $this->assertSame($a->id, $b->fresh()->duplicate_of_complex_id);

        $this->service()->unmark($b, $this->admin);
        $this->mark($a, $c);
        $this->assertSame($c->id, $a->fresh()->duplicate_of_complex_id);
    }

    public function test_a_soft_deleted_complex_is_rejected_on_either_side(): void
    {
        $live = Complex::factory()->create();
        $trashed = Complex::factory()->create();
        $trashed->delete();

        $this->assertRejected(fn () => $this->mark($live, Complex::withTrashed()->find($trashed->id)), 'deleted');
        $this->assertNotMarked($live);

        $this->assertRejected(fn () => $this->mark(Complex::withTrashed()->find($trashed->id), $live), 'deleted');
        $this->assertNotMarked(Complex::withTrashed()->find($trashed->id));
    }

    public function test_a_write_that_violates_the_foreign_key_is_not_swallowed_and_leaves_no_trace(): void
    {
        $kept = Complex::factory()->create();
        $duplicate = Complex::factory()->create();

        $ghost = new User;
        $ghost->id = 999999;
        try {
            $this->service()->markAsDuplicate($duplicate, $kept, $ghost);
            $this->fail('A write that violates the FK must not be swallowed.');
        } catch (QueryException) {
            // expected
        }

        $this->assertNotMarked($duplicate);
    }

    // ---------------------------------------------------------------- S18 (1): equipment

    public function test_both_sites_with_equipment_are_refused_with_the_choose_which_one_stays_message_and_nothing_is_moved_or_deleted(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();
        $terrain = $this->addField($a);
        $pole = $this->addPole($b);

        foreach ([[$a, $b], [$b, $a]] as [$duplicate, $kept]) {
            $this->assertRejected(fn () => $this->mark($duplicate, $kept), 'Choose which site stays');
        }

        $this->assertNotMarked($a);
        $this->assertNotMarked($b);
        $this->assertSame($a->id, $terrain->fresh()->complex_id);
        $this->assertSame($b->id, $pole->fresh()->complex_id);
        $this->assertSame(1, Terrain::query()->where('complex_id', $a->id)->count());
        $this->assertSame(1, Structure::query()->where('complex_id', $b->id)->count());
    }

    public function test_each_kind_of_equipment_counts_fields_poles_and_electrical_boards(): void
    {
        foreach ([
            'field' => fn (Complex $c) => $this->addField($c),
            'pole' => fn (Complex $c) => $this->addPole($c),
            'board' => fn (Complex $c) => $this->addBoard($c),
        ] as $kind => $add) {
            $a = Complex::factory()->create();
            $b = Complex::factory()->create();
            $add($a);
            $add($b);

            $this->assertRejected(fn () => $this->mark($b, $a), 'Choose which site stays');
            $this->assertNotMarked($b);
        }
    }

    public function test_when_only_one_side_has_equipment_either_direction_is_allowed(): void
    {
        $withEquipment = Complex::factory()->create();
        $empty = Complex::factory()->create();
        $this->addField($withEquipment);
        $this->addPole($withEquipment);

        // The usual case: the empty one is the duplicate.
        $this->mark($empty, $withEquipment);
        $this->assertSame($withEquipment->id, $empty->fresh()->duplicate_of_complex_id);
        $this->service()->unmark($empty, $this->admin);

        // The person chose the one WITH equipment to be hidden: allowed, R2 warns through impactFor().
        $this->mark($withEquipment, $empty);
        $this->assertSame($empty->id, $withEquipment->fresh()->duplicate_of_complex_id);
        $this->assertSame(1, Terrain::query()->where('complex_id', $withEquipment->id)->count());
    }

    public function test_archived_fields_and_soft_deleted_poles_and_boards_are_not_equipment(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();
        $this->addField($a);
        $this->addField($b, ['archived_at' => now()]);
        $this->addPole($b)->delete();
        $this->addBoard($b)->delete();

        $this->mark($b, $a);

        $this->assertSame($a->id, $b->fresh()->duplicate_of_complex_id);
    }

    public function test_impact_for_adds_the_equipment_total_to_the_sports_site_counts(): void
    {
        $busy = Complex::factory()->create();
        $empty = Complex::factory()->create();
        $this->addField($busy);
        $this->addField($busy);
        $this->addPole($busy);
        $this->addBoard($busy);

        $impact = $this->service()->impactFor([$busy->id, $empty->id]);

        $this->assertSame(['terrains' => 2, 'structures' => 1, 'electrical_boards' => 1, 'open_requests' => 0, 'open_work_orders' => 0, 'equipment' => 4], $impact[$busy->id]);
        $this->assertSame(['terrains' => 0, 'structures' => 0, 'electrical_boards' => 0, 'open_requests' => 0, 'open_work_orders' => 0, 'equipment' => 0], $impact[$empty->id]);
        $this->assertSame([], $this->service()->impactFor([]));
    }

    // ---------------------------------------------------------------- candidates

    public function test_candidates_share_the_normalised_street_and_zipcode_ignoring_case_accents_and_punctuation(): void
    {
        $base = Complex::factory()->create(['name' => 'Base', 'street' => 'Rue de l\'Église 12', 'zipcode' => '1000']);
        $same = Complex::factory()->create(['name' => 'Same', 'street' => 'RUE DE L EGLISE, 12', 'zipcode' => ' 1000 ']);
        $punctuated = Complex::factory()->create(['name' => 'Punctuated', 'street' => 'rue-de-l\'eglise 12.', 'zipcode' => '1000']);
        Complex::factory()->create(['name' => 'Other number', 'street' => 'Rue de l\'Église 14', 'zipcode' => '1000']);
        Complex::factory()->create(['name' => 'Other zip', 'street' => 'Rue de l\'Église 12', 'zipcode' => '1050']);

        $candidates = $this->service()->candidatesFor($base);

        $this->assertEqualsCanonicalizing([$same->id, $punctuated->id], $candidates->pluck('id')->all());
        $this->assertNotContains($base->id, $candidates->pluck('id')->all());
    }

    public function test_candidates_leave_out_itself_deleted_complexes_and_duplicates_but_include_other_clients(): void
    {
        $base = Complex::factory()->create(['street' => 'Stadionlaan 1', 'zipcode' => '3500', 'client_id' => FoClient::factory()->create()->id]);
        $otherClient = Complex::factory()->create(['street' => 'stadionlaan 1', 'zipcode' => '3500', 'client_id' => FoClient::factory()->create()->id]);
        $deleted = Complex::factory()->create(['street' => 'Stadionlaan 1', 'zipcode' => '3500']);
        $deleted->delete();
        $alreadyDuplicate = Complex::factory()->create(['street' => 'Stadionlaan 1', 'zipcode' => '3500']);
        $this->mark($alreadyDuplicate, $otherClient);

        $this->assertSame([$otherClient->id], $this->service()->candidatesFor($base)->pluck('id')->all());
    }

    public function test_candidates_of_a_complex_without_street_or_zipcode_are_empty(): void
    {
        $noStreet = Complex::factory()->create(['street' => null, 'zipcode' => '3500']);
        Complex::factory()->create(['street' => null, 'zipcode' => '3500']);
        Complex::factory()->create(['street' => ' - ', 'zipcode' => '3500']);
        $noZip = Complex::factory()->create(['street' => 'Stadionlaan 1', 'zipcode' => '']);
        Complex::factory()->create(['street' => 'Stadionlaan 1', 'zipcode' => null]);

        $this->assertCount(0, $this->service()->candidatesFor($noStreet));
        $this->assertCount(0, $this->service()->candidatesFor($noZip));
    }

    // ---------------------------------------------------------------- LightAtlas map

    public function test_a_duplicate_leaves_the_map_list_and_its_detail_map_answers_404_and_both_come_back_after_unmarking(): void
    {
        $kept = Complex::factory()->create();
        $duplicate = Complex::factory()->create();
        $missing = $this->asUser($this->admin)->getJson(self::BASE.'/complexes/999999/map')->assertNotFound();

        $this->mark($duplicate, $kept);

        $map = $this->asUser($this->admin)->getJson(self::BASE.'/complexes/map')->assertOk();
        $this->assertSame([$kept->id], collect($map->json('data'))->pluck('id')->all());

        $detail = $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$duplicate->id}/map")->assertNotFound();
        $this->assertSame(
            preg_replace('/\d+/', '#', (string) $missing->json('message')),
            preg_replace('/\d+/', '#', (string) $detail->json('message')),
            'same answer as an id that does not exist',
        );
        $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$kept->id}/map")->assertOk();

        $this->service()->unmark($duplicate, $this->admin);

        $map = $this->asUser($this->admin)->getJson(self::BASE.'/complexes/map')->assertOk();
        $this->assertEqualsCanonicalizing([$kept->id, $duplicate->id], collect($map->json('data'))->pluck('id')->all());
        $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$duplicate->id}/map")->assertOk();
    }

    public function test_the_duplicate_is_hidden_for_every_role_including_a_scoped_technician(): void
    {
        $client = FoClient::factory()->create();
        $kept = Complex::factory()->create(['client_id' => $client->id]);
        $duplicate = Complex::factory()->create(['client_id' => $client->id]);
        $tech = $this->userWithRole('technician');
        $tech->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => false, 'can_manage_contacts' => false]);
        $this->mark($duplicate, $kept);

        foreach (['super_admin', 'project_manager'] as $role) {
            $user = $this->userWithRole($role);
            $this->asUser($user)->getJson(self::BASE."/complexes/{$duplicate->id}/map")->assertNotFound();
        }
        $this->asUser($tech)->getJson(self::BASE."/complexes/{$duplicate->id}/map")->assertNotFound();
        $map = $this->asUser($tech)->getJson(self::BASE.'/complexes/map')->assertOk();
        $this->assertSame([$kept->id], collect($map->json('data'))->pluck('id')->all());
    }

    public function test_the_duplicate_mark_is_independent_of_the_sports_site_decision_and_unmarking_restores_the_previous_state(): void
    {
        $kept = Complex::factory()->create();
        $hiddenAsNonSports = Complex::factory()->create();
        $visible = Complex::factory()->create();
        app(ComplexSportsFacilityService::class)->setForComplexes([$hiddenAsNonSports->id], false, $this->admin);

        $this->mark($hiddenAsNonSports, $kept);
        $this->mark($visible, $kept);

        $this->assertFalse($hiddenAsNonSports->fresh()->is_sports_facility);
        $this->assertTrue($visible->fresh()->is_sports_facility);

        $this->service()->unmark($hiddenAsNonSports, $this->admin);
        $this->service()->unmark($visible, $this->admin);

        $ids = collect($this->asUser($this->admin)->getJson(self::BASE.'/complexes/map')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$kept->id, $visible->id], $ids, 'the non-sports decision is still in force');
        $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$hiddenAsNonSports->id}/map")->assertNotFound();

        // And the other way round: a duplicate marked while visible is not un-hidden by setting the sports flag.
        $this->mark($visible, $kept);
        app(ComplexSportsFacilityService::class)->setForComplexes([$visible->id], true, $this->admin);
        $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$visible->id}/map")->assertNotFound();
    }

    // ---------------------------------------------------------------- API list / detail / writes / portal

    public function test_complex_list_and_detail_are_not_filtered_and_expose_duplicate_of_complex_id(): void
    {
        $client = FoClient::factory()->create();
        $kept = Complex::factory()->create(['name' => 'Sporthal Kept']);
        $duplicate = Complex::factory()->create(['name' => 'Sporthal Copy', 'client_id' => $client->id]);
        $this->mark($duplicate, $kept);

        $list = $this->asUser($this->admin)->getJson(self::BASE.'/complexes')->assertOk();
        $this->assertSame(2, $list->json('meta.total'));
        $rows = collect($list->json('data'))->keyBy('id');
        $this->assertNull($rows[$kept->id]['duplicate_of_complex_id']);
        $this->assertSame($kept->id, $rows[$duplicate->id]['duplicate_of_complex_id']);
        $this->assertArrayNotHasKey('duplicate_marked_by_user_id', $rows[$duplicate->id]);

        $search = $this->asUser($this->admin)->getJson(self::BASE.'/complexes?search=Copy')->assertOk();
        $this->assertSame([$duplicate->id], collect($search->json('data'))->pluck('id')->all());
        $byClient = $this->asUser($this->admin)->getJson(self::BASE.'/complexes?client_id='.$client->id)->assertOk();
        $this->assertSame([$duplicate->id], collect($byClient->json('data'))->pluck('id')->all());

        $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$duplicate->id}")
            ->assertOk()
            ->assertJsonPath('data.duplicate_of_complex_id', $kept->id)
            ->assertJsonPath('data.is_sports_facility', true);
        $this->asUser($this->admin)->getJson(self::BASE."/complexes/{$kept->id}")
            ->assertOk()
            ->assertJsonPath('data.duplicate_of_complex_id', null);
    }

    public function test_patch_and_put_cannot_set_or_clear_the_duplicate_columns(): void
    {
        $kept = Complex::factory()->create();
        $other = Complex::factory()->create();
        $plain = Complex::factory()->create(['lat' => 50.9, 'lng' => 5.3]);
        $marked = Complex::factory()->create();
        $this->mark($marked, $kept);

        $this->asUser($this->admin)->patchJson(self::BASE."/complexes/{$plain->id}", [
            'duplicate_of_complex_id' => $other->id,
            'duplicate_marked_by_user_id' => $this->admin->id,
            'duplicate_marked_at' => now()->toIso8601String(),
            'zoom' => 15,
        ])->assertOk()->assertJsonPath('data.zoom', 15)->assertJsonPath('data.duplicate_of_complex_id', null);
        $this->asUser($this->admin)->putJson(self::BASE."/complexes/{$plain->id}", ['duplicate_of_complex_id' => $other->id])
            ->assertOk()->assertJsonPath('data.duplicate_of_complex_id', null);
        $this->assertNotMarked($plain);

        $this->asUser($this->admin)->patchJson(self::BASE."/complexes/{$marked->id}", ['duplicate_of_complex_id' => null, 'zoom' => 16])
            ->assertOk()->assertJsonPath('data.duplicate_of_complex_id', $kept->id);
        $this->assertSame($kept->id, $marked->fresh()->duplicate_of_complex_id);
        $this->assertNotNull($marked->fresh()->duplicate_marked_at);
    }

    public function test_client_portal_still_lists_a_duplicate(): void
    {
        $client = FoClient::factory()->create();
        $kept = Complex::factory()->create();
        $duplicate = Complex::factory()->create(['client_id' => $client->id]);
        $portalUser = $this->userWithRole('client');
        $portalUser->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);
        $this->mark($duplicate, $kept);

        $this->asUser($portalUser)->getJson(self::BASE.'/client-portal/infrastructure')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $duplicate->id);
    }

    // ---------------------------------------------------------------- nightly sync

    public function test_nightly_sync_keeps_the_duplicate_mark(): void
    {
        config(['services.google_geocoding.key' => 'test-geocoding-key']);
        Http::fake(['maps.googleapis.com/*' => Http::response([
            'status' => 'OK',
            'results' => [['geometry' => ['location' => ['lat' => 50.9, 'lng' => 5.5]]]],
        ])]);

        $client = FoClient::factory()->create(['relation_id' => 938]);
        $kept = Complex::factory()->create(['client_id' => $client->id, 'relation_id' => 938, 'delivery_seq_nr' => 2, 'name' => 'Kept']);
        $duplicate = Complex::factory()->create(['client_id' => $client->id, 'relation_id' => 938, 'delivery_seq_nr' => 1, 'name' => 'Old name']);
        $this->travelTo(now()->startOfSecond());
        $this->mark($duplicate, $kept);
        $markedAt = $duplicate->fresh()->duplicate_marked_at;

        foreach ([1 => 'Renamed by CAFCA', 2 => 'Kept'] as $seq => $name) {
            MirrorRelationDelivery::create([
                'relation_id' => 938, 'seq_nr' => $seq, 'name' => $name,
                'street' => 'Straat 1', 'city' => 'Alken', 'zipcode' => 'BE3570', 'fl_active' => true,
            ]);
        }

        app(ComplexRelationDeliverySyncService::class)->sync();

        $fresh = $duplicate->fresh();
        $this->assertSame('Renamed by CAFCA', $fresh->name);
        $this->assertSame($kept->id, $fresh->duplicate_of_complex_id);
        $this->assertSame($this->admin->id, $fresh->duplicate_marked_by_user_id);
        $this->assertEquals($markedAt, $fresh->duplicate_marked_at);
        $this->assertNotMarked($kept);

        // A soft-deleted duplicate that the sync restores stays a duplicate.
        $duplicate->delete();
        app(ComplexRelationDeliverySyncService::class)->sync();
        $this->assertSame($kept->id, $duplicate->fresh()->duplicate_of_complex_id);
    }

    // ---------------------------------------------------------------- «To review»

    public function test_duplicates_are_left_out_of_to_review_and_come_back_when_unmarked(): void
    {
        $kept = Complex::factory()->create();
        $asked = Complex::factory()->create(['sports_facility_review_reason' => SportsReviewReason::ONLY_NON_SPORTS_AT_COMPLEX]);
        $stays = Complex::factory()->create(['sports_facility_review_reason' => SportsReviewReason::CLIENT_ONLY_NON_SPORTS]);

        $this->assertEqualsCanonicalizing([$asked->id, $stays->id], Complex::query()->toReview()->pluck('id')->all());

        $this->mark($asked, $kept);

        $this->assertSame([$stays->id], Complex::query()->toReview()->pluck('id')->all());
        $this->assertFalse($asked->fresh()->isToReview());
        $this->assertTrue($stays->fresh()->isToReview());
        // The classifier's stored proposal is kept, so unmarking restores it.
        $this->assertSame(SportsReviewReason::ONLY_NON_SPORTS_AT_COMPLEX, $asked->fresh()->sports_facility_review_reason);

        $this->service()->unmark($asked, $this->admin);

        $this->assertEqualsCanonicalizing([$asked->id, $stays->id], Complex::query()->toReview()->pluck('id')->all());
        $this->assertTrue($asked->fresh()->isToReview());
    }

    public function test_the_to_review_tab_sql_agrees_with_the_model_scope_for_duplicates(): void
    {
        $kept = Complex::factory()->create();
        $asked = Complex::factory()->create(['sports_facility_review_reason' => SportsReviewReason::ONLY_NON_SPORTS_AT_COMPLEX]);
        Complex::factory()->create(['sports_facility_review_reason' => SportsReviewReason::CLIENT_ONLY_NON_SPORTS]);
        $tabIds = fn () => Complex::query()
            ->whereRaw(\Modules\FieldOps\Filament\Resources\Complexes\Support\ComplexListQuery::toReviewSql())
            ->orderBy('id')->pluck('id')->all();

        $this->mark($asked, $kept);

        // The Sites tab badge and rows use this SQL: it must leave the duplicate out, like the scope.
        $this->assertSame(Complex::query()->toReview()->orderBy('id')->pluck('id')->all(), $tabIds());
        $this->assertNotContains($asked->id, $tabIds());
    }
}

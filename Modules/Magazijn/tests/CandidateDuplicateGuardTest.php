<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Services\CandidateRegistry;
use Modules\Magazijn\Services\ProductMirror;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** MAG-32 S3/S4/S7: the server brake on a repeated new-product report, `created_in_cafca` suggestions and the concurrent uuid. */
class CandidateDuplicateGuardTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private const BASE = '/api/v1/magazijn';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        Storage::fake('public');
        $this->user = $this->worker();
    }

    private function worker(): User
    {
        $user = User::factory()->create(['is_active' => true, 'organization_id' => BertelsAccess::organization()->id]);
        $user->assignRole(Role::findOrCreate('warehouse_worker', 'web'));

        return $user;
    }

    private function report(array $data = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->postJson(self::BASE.'/candidates', $data + [
            'description' => 'Spot buiten 20W zwart', 'client_uuid' => (string) Str::uuid(),
        ]);
    }

    /** @return array{0: int, 1: int} candidates and counts */
    private function totals(): array
    {
        return [Candidate::count(), CandidateCount::count()];
    }

    private function assertRepeated(int $id, $response, array $before): void
    {
        $response->assertOk()->assertJsonPath('repeated', true)->assertJsonPath('id', $id);
        $this->assertSame($before, $this->totals(), 'a repeated report creates no candidate and no count');
    }

    // S3 — each matching field
    public function test_the_same_barcode_within_the_window_returns_the_existing_candidate(): void
    {
        $first = $this->report(['description' => 'Spot A', 'barcode' => " 5400000000099\n", 'quantity' => 3])->assertCreated()->assertJsonPath('repeated', false)->json('id');
        $before = $this->totals();

        $this->assertRepeated($first, $this->report(['description' => 'Heel iets anders', 'barcode' => '5400000000099', 'quantity' => 5]), $before);
    }

    public function test_the_same_supplier_reference_after_normalising_returns_the_existing_candidate(): void
    {
        $first = $this->report(['description' => 'Spot A', 'supplier_reference' => 'SP-20-B'])->assertCreated()->json('id');
        $before = $this->totals();

        $this->assertRepeated($first, $this->report(['description' => 'Iets anders', 'supplier_reference' => 'sp 20 b']), $before);
    }

    public function test_the_same_description_after_normalising_returns_the_existing_candidate(): void
    {
        $first = $this->report(['description' => 'Spot  buiten 20W   zwart'])->assertCreated()->json('id');
        $before = $this->totals();

        $this->assertRepeated($first, $this->report(['description' => '  SPOT buiten 20w zwart ', 'quantity' => 2]), $before);
    }

    public function test_the_most_recent_matching_candidate_is_returned(): void
    {
        $this->report(['description' => 'Spot A', 'barcode' => '5400000000099'], $this->user)->assertCreated();
        $second = Candidate::create(['description' => 'Spot B', 'barcode' => '5400000000099', 'status' => 'created_in_cafca', 'reported_by' => $this->user->id, 'source' => 'app']);

        $this->report(['description' => 'Nog iets', 'barcode' => '5400000000099'])->assertOk()->assertJsonPath('repeated', true)->assertJsonPath('id', $second->id);
    }

    public function test_a_candidate_created_in_cafca_still_counts_for_the_guard(): void
    {
        $existing = Candidate::create(['description' => 'Spot A', 'barcode' => '5400000000099', 'status' => 'created_in_cafca', 'reported_by' => $this->user->id, 'source' => 'app']);

        $this->report(['description' => 'Anders', 'barcode' => '5400000000099'])->assertOk()->assertJsonPath('repeated', true)->assertJsonPath('id', $existing->id);
        $this->assertSame(1, Candidate::count());
    }

    public function test_a_report_that_matches_nothing_is_created_with_repeated_false(): void
    {
        $this->report(['description' => 'Spot A', 'barcode' => '5400000000099', 'supplier_reference' => 'AAA-1'])->assertCreated();

        $this->report(['description' => 'Spot B', 'barcode' => '5400000000100', 'supplier_reference' => 'BBB-2'])
            ->assertCreated()->assertJsonPath('repeated', false);
        $this->assertSame(2, Candidate::count());
    }

    public function test_empty_fields_never_match(): void
    {
        $this->report(['description' => 'Spot A', 'barcode' => '  ', 'supplier_reference' => ' '])->assertCreated();

        $this->report(['description' => 'Spot B', 'barcode' => '', 'supplier_reference' => ''])->assertCreated()->assertJsonPath('repeated', false);
        $this->assertSame(2, Candidate::count());
    }

    // S3 — force, other user, window, status, guest
    public function test_force_creates_the_report_as_before(): void
    {
        $this->report(['barcode' => '5400000000099'])->assertCreated();

        $this->report(['barcode' => '5400000000099', 'force' => true, 'quantity' => 4])->assertCreated()->assertJsonPath('repeated', false);
        $this->assertSame([2, 1], $this->totals());
    }

    public function test_force_must_be_a_boolean(): void
    {
        $this->report(['force' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('force');
        $this->assertSame(0, Candidate::count());
    }

    public function test_another_user_is_not_braked(): void
    {
        $this->report(['barcode' => '5400000000099'])->assertCreated();

        $this->report(['barcode' => '5400000000099'], $this->worker())->assertCreated()->assertJsonPath('repeated', false);
        $this->assertSame(2, Candidate::count());
    }

    public function test_an_older_candidate_is_not_a_repeat(): void
    {
        $this->report(['barcode' => '5400000000099'])->assertCreated();

        $this->travel(CandidateRegistry::REPEAT_WINDOW_MINUTES - 1)->minutes();
        $this->report(['barcode' => '5400000000099'])->assertOk()->assertJsonPath('repeated', true);

        $this->travel(2)->minutes();
        $this->report(['barcode' => '5400000000099'])->assertCreated()->assertJsonPath('repeated', false);
        $this->assertSame(2, Candidate::count());
    }

    public function test_the_window_is_ten_minutes(): void
    {
        $this->assertSame(10, CandidateRegistry::REPEAT_WINDOW_MINUTES);
    }

    public function test_only_pending_and_created_in_cafca_candidates_brake(): void
    {
        foreach (['existing', 'rejected', 'duplicate'] as $status) {
            Candidate::create(['description' => 'Spot '.$status, 'barcode' => '5400000000099', 'supplier_reference' => 'SP-'.$status, 'status' => $status, 'reported_by' => $this->user->id, 'source' => 'app']);
        }

        $this->report(['description' => 'Spot existing', 'barcode' => '5400000000099', 'supplier_reference' => 'SP-rejected'])->assertCreated()->assertJsonPath('repeated', false);
        $this->assertSame(4, Candidate::count());
    }

    public function test_a_guest_with_another_chosen_cafca_user_is_not_braked(): void
    {
        $this->mirrorCafcaUsers();
        config(['magazijn.guest.enabled' => true]);
        $client = $this->withHeaders(['Origin' => 'http://localhost']);

        $client->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 6])->assertOk();
        $first = $client->postJson(self::BASE.'/candidates', ['description' => 'Spot A', 'barcode' => '5400000000099', 'client_uuid' => (string) Str::uuid()])->assertCreated()->json('id');
        $this->assertSame(6, Candidate::sole()->guest_cafca_user_id);

        $client->postJson(self::BASE.'/candidates', ['description' => 'Spot A', 'barcode' => '5400000000099', 'client_uuid' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('repeated', true)->assertJsonPath('id', $first);

        $client->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 1])->assertOk();
        $client->postJson(self::BASE.'/candidates', ['description' => 'Spot A', 'barcode' => '5400000000099', 'client_uuid' => (string) Str::uuid()])
            ->assertCreated()->assertJsonPath('repeated', false);
        $this->assertSame(2, Candidate::count());
    }

    // S3 — the uuid check stays first
    public function test_a_uuid_retry_is_still_200_with_repeated_false(): void
    {
        $uuid = (string) Str::uuid();
        $first = $this->report(['client_uuid' => $uuid, 'barcode' => '5400000000099', 'quantity' => 3])->assertCreated()->assertJsonPath('repeated', false)->json('id');

        $this->report(['client_uuid' => $uuid, 'barcode' => '5400000000099', 'quantity' => 3])->assertOk()->assertJsonPath('id', $first)->assertJsonPath('repeated', false);
        $this->assertSame([1, 1], $this->totals());
    }

    public function test_a_uuid_of_another_user_is_still_a_conflict(): void
    {
        $uuid = (string) Str::uuid();
        $this->report(['client_uuid' => $uuid, 'barcode' => '5400000000099'])->assertCreated();

        $this->report(['client_uuid' => $uuid, 'barcode' => '5400000000099'], $this->worker())->assertStatus(409);
        $this->assertSame(1, Candidate::count());
    }

    // S4(a)
    public function test_suggest_includes_created_in_cafca_candidates_with_their_status_but_not_rejected_ones(): void
    {
        $pending = Candidate::create(['description' => 'Nieuw ding', 'barcode' => '5400000000099', 'status' => 'pending', 'reported_by' => $this->user->id, 'source' => 'app']);
        $created = Candidate::create(['description' => 'Nieuw ding', 'barcode' => '5400000000099', 'status' => 'created_in_cafca', 'reported_by' => $this->user->id, 'source' => 'app']);
        foreach (['rejected', 'existing', 'duplicate'] as $status) {
            Candidate::create(['description' => 'Nieuw ding', 'barcode' => '5400000000099', 'status' => $status, 'reported_by' => $this->user->id, 'source' => 'app']);
        }

        $suggestions = $this->actingAs($this->user)->postJson(self::BASE.'/candidates/suggest', ['barcode' => '5400000000099'])->assertOk()->json('suggestions');

        $this->assertEqualsCanonicalizing([$pending->id, $created->id], array_column($suggestions, 'id'));
        $byId = array_column($suggestions, 'status', 'id');
        $this->assertSame('pending', $byId[$pending->id]);
        $this->assertSame('created_in_cafca', $byId[$created->id]);
        $this->assertSame(['candidate', 'candidate'], array_column($suggestions, 'type'));
    }

    public function test_refresh_after_a_report_can_point_at_a_created_in_cafca_candidate(): void
    {
        $created = Candidate::create(['description' => 'Nieuw ding', 'barcode' => '5400000000099', 'status' => 'created_in_cafca', 'reported_by' => $this->user->id, 'source' => 'app']);

        $this->report(['description' => 'Nieuw ding', 'barcode' => '5400000000099', 'force' => true])->assertCreated();

        $new = Candidate::where('id', '!=', $created->id)->sole();
        $this->assertSame('candidate', $new->suggestion_type);
        $this->assertSame($created->id, $new->suggestion_id);
    }

    // S4(b)
    public function test_a_concurrent_report_with_the_same_uuid_answers_like_the_retry(): void
    {
        $uuid = (string) Str::uuid();
        $this->simulateRacer($uuid, $this->user->id);

        $response = $this->report(['client_uuid' => $uuid, 'description' => 'Race', 'barcode' => '5400000000077'])
            ->assertOk()->assertJsonPath('repeated', false);

        $this->assertSame(Candidate::firstWhere('client_uuid', $uuid)->id, $response->json('id'));
        $this->assertSame(1, Candidate::count());
    }

    public function test_a_concurrent_report_with_the_uuid_of_another_user_is_a_conflict_not_a_500(): void
    {
        $uuid = (string) Str::uuid();
        $this->simulateRacer($uuid, $this->worker()->id);

        $this->report(['client_uuid' => $uuid, 'description' => 'Race'])->assertStatus(409);
        $this->assertSame(1, Candidate::count());
    }

    /** Another request wins the race: its row appears right after our uuid lookup found nothing. */
    private function simulateRacer(string $uuid, int $reportedBy): void
    {
        $done = false;
        DB::listen(function ($query) use (&$done, $uuid, $reportedBy) {
            if ($done || ! str_contains($query->sql, 'from `magazijn_candidates`') || ! str_contains($query->sql, '`client_uuid`')) {
                return;
            }
            $done = true;
            DB::table('magazijn_candidates')->insert([
                'client_uuid' => $uuid, 'description' => 'Racer row', 'status' => 'pending', 'reported_by' => $reportedBy, 'source' => 'app',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }
}

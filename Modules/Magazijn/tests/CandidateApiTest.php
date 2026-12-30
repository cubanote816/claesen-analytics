<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Services\ProductMirror;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** MAG-11 S3/S4: report a product that is not in CAFCA, get suggestions, count it while it waits. */
class CandidateApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        FakeCafca::use();
        Storage::fake('public');
        $this->user = $this->makeUser();
        app(ProductMirror::class)->sync();
    }

    private function makeUser(array $attributes = [], array $roles = []): User
    {
        $user = User::factory()->create($attributes + ['is_active' => true, 'organization_id' => BertelsAccess::organization()->id]);
        foreach ($roles as $role) {
            $user->assignRole(Role::findOrCreate($role, 'web'));
        }

        return $user;
    }

    private function report(array $data = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->postJson('/api/v1/magazijn/candidates', $data + [
            'description' => 'Spot buiten 20W zwart', 'client_uuid' => (string) Str::uuid(),
        ]);
    }

    private function candidate(array $attributes = []): Candidate
    {
        return Candidate::create($attributes + ['description' => 'Iets', 'status' => 'pending', 'reported_by' => $this->user->id, 'source' => 'app']);
    }

    // S4
    public function test_suggest_returns_existing_products_and_pending_candidates_ranked(): void
    {
        $pending = $this->candidate(['description' => 'Led armatuur sportveld 400W', 'barcode' => null]);

        $response = $this->actingAs($this->user)->postJson('/api/v1/magazijn/candidates/suggest', [
            'barcode' => '2900000001015', 'description' => 'Led armatuur sportveld 400W', 'reference' => 'arm led 400', 'supplier_reference' => 'lt-400w-s',
        ])->assertOk();

        $suggestions = $response->json('suggestions');
        $this->assertSame(['product', 'candidate'], array_column($suggestions, 'type'));
        $this->assertSame(Product::firstWhere('reference', 'ARM-LED-400')->id, $suggestions[0]['id']);
        $this->assertSame('ean', $suggestions[0]['reason']);
        $this->assertSame('strong', $suggestions[0]['strength']);
        $this->assertSame('ARM-LED-400', $suggestions[0]['reference']);
        $this->assertSame($pending->id, $suggestions[1]['id']);
        $this->assertSame('name', $suggestions[1]['reason']);
        $this->assertGreaterThan($suggestions[1]['confidence'], $suggestions[0]['confidence']);
        $this->assertSame(['type', 'id', 'label', 'reference', 'barcode', 'confidence', 'strength', 'reason'], array_keys($suggestions[0]));
    }

    // S4
    public function test_suggest_with_nothing_found_is_an_empty_list_and_writes_nothing(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/magazijn/candidates/suggest', ['description' => 'Totaal onbekend ding'])
            ->assertOk()->assertExactJson(['suggestions' => []]);
        $this->assertSame(0, Candidate::count());
    }

    // S4
    public function test_suggest_needs_something_to_search_for(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/magazijn/candidates/suggest', [])->assertUnprocessable();
        $this->actingAs($this->user)->postJson('/api/v1/magazijn/candidates/suggest', ['description' => '  '])->assertUnprocessable();
        $this->actingAs($this->user)->postJson('/api/v1/magazijn/candidates/suggest', ['barcode' => str_repeat('1', 65)])->assertUnprocessable();
    }

    // S3
    public function test_reporting_creates_a_pending_candidate_under_the_user(): void
    {
        $uuid = (string) Str::uuid();

        $this->report([
            'client_uuid' => $uuid, 'barcode' => " 5400000000099\r\n", 'description' => 'Spot buiten 20W zwart', 'brand' => 'Lumtec',
            'supplier_reference' => 'SP-20-B', 'unit' => 'st', 'warehouse' => 'Magazijn', 'position' => 'C-04-2',
        ])->assertCreated()
            ->assertJsonPath('barcode', '5400000000099')
            ->assertJsonPath('description', 'Spot buiten 20W zwart')
            ->assertJsonPath('brand', 'Lumtec')
            ->assertJsonPath('supplier_reference', 'SP-20-B')
            ->assertJsonPath('unit', 'st')
            ->assertJsonPath('warehouse', 'Magazijn')
            ->assertJsonPath('position', 'C-04-2')
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('source', 'app')
            ->assertJsonPath('reported_by', $this->user->name)
            ->assertJsonPath('latest_count', null)
            ->assertJsonPath('photos', []);

        $candidate = Candidate::firstWhere('client_uuid', $uuid);
        $this->assertSame($this->user->id, $candidate->reported_by);
        $this->assertSame('pending', $candidate->status);
        $this->assertSame(0, CandidateCount::count());
    }

    // S3 — only the description is required
    public function test_only_the_description_and_the_uuid_are_required(): void
    {
        $this->report(['description' => 'Alleen een naam'])->assertCreated()->assertJsonPath('barcode', null);
        $this->actingAs($this->user)->postJson('/api/v1/magazijn/candidates', ['client_uuid' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->actingAs($this->user)->postJson('/api/v1/magazijn/candidates', ['description' => 'X'])->assertUnprocessable()->assertJsonValidationErrors('client_uuid');
        $this->actingAs($this->user)->postJson('/api/v1/magazijn/candidates', ['description' => 'X', 'client_uuid' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('client_uuid');
        $this->assertSame(1, Candidate::count());
    }

    // S3 — a quantity records the first count
    public function test_a_quantity_records_the_first_count(): void
    {
        $this->report(['quantity' => 12.5])->assertCreated()
            ->assertJsonPath('latest_count.quantity', 12.5)
            ->assertJsonPath('latest_count.counted_by', $this->user->name);

        $count = CandidateCount::sole();
        $this->assertSame('12.500', $count->quantity);
        $this->assertSame($this->user->id, $count->user_id);
        $this->assertSame(0, StockCount::count(), 'a candidate count never touches the stock of a product');
    }

    public function test_quantity_is_validated_like_a_normal_count(): void
    {
        foreach (['abc', -1, 1000000, 1.2345] as $bad) {
            $this->report(['quantity' => $bad])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        }
        $this->assertSame(0, Candidate::count());
    }

    // S3 — idempotent on client_uuid
    public function test_reporting_twice_with_the_same_uuid_returns_the_same_candidate(): void
    {
        $uuid = (string) Str::uuid();

        $first = $this->report(['client_uuid' => $uuid, 'quantity' => 3])->assertCreated()->json('id');
        $this->report(['client_uuid' => $uuid, 'quantity' => 3])->assertOk()->assertJsonPath('id', $first);

        $this->assertSame(1, Candidate::count());
        $this->assertSame(1, CandidateCount::count());
    }

    public function test_a_uuid_used_by_somebody_else_is_a_conflict(): void
    {
        $uuid = (string) Str::uuid();
        $this->report(['client_uuid' => $uuid])->assertCreated();

        $this->report(['client_uuid' => $uuid], $this->makeUser())->assertStatus(409);
        $this->assertSame(1, Candidate::count());
    }

    // S3 — countable while pending
    public function test_a_pending_candidate_can_be_counted_again_and_again(): void
    {
        $id = $this->report(['quantity' => 2])->json('id');

        $this->actingAs($this->user)->postJson("/api/v1/magazijn/candidates/$id/counts", ['quantity' => 7, 'client_uuid' => $uuid = (string) Str::uuid()])
            ->assertCreated()->assertJsonPath('latest_count.quantity', 7)->assertJsonPath('id', $id);
        $this->assertSame(2, CandidateCount::count());

        // the retry of the phone
        $this->actingAs($this->user)->postJson("/api/v1/magazijn/candidates/$id/counts", ['quantity' => 7, 'client_uuid' => $uuid])
            ->assertOk()->assertJsonPath('latest_count.quantity', 7);
        $this->assertSame(2, CandidateCount::count());
    }

    public function test_a_count_uuid_reused_for_another_candidate_is_a_conflict(): void
    {
        $uuid = (string) Str::uuid();
        $a = $this->report()->json('id');
        $b = $this->report(['force' => true])->json('id'); // MAG-32: the same description within 10 minutes is braked unless forced
        $this->actingAs($this->user)->postJson("/api/v1/magazijn/candidates/$a/counts", ['quantity' => 1, 'client_uuid' => $uuid])->assertCreated();

        $this->actingAs($this->user)->postJson("/api/v1/magazijn/candidates/$b/counts", ['quantity' => 1, 'client_uuid' => $uuid])->assertStatus(409);
        $this->assertSame(1, CandidateCount::count());
    }

    public function test_a_candidate_that_is_no_longer_pending_cannot_be_counted(): void
    {
        foreach (['existing', 'created_in_cafca', 'rejected'] as $status) {
            $candidate = $this->candidate(['status' => $status]);

            $this->actingAs($this->user)->postJson("/api/v1/magazijn/candidates/{$candidate->id}/counts", ['quantity' => 1, 'client_uuid' => (string) Str::uuid()])
                ->assertStatus(409)->assertJsonPath('error', 'candidate_not_pending');
        }
        $this->assertSame(0, CandidateCount::count());
    }

    public function test_a_count_is_validated_and_the_candidate_must_exist(): void
    {
        $id = $this->report()->json('id');

        $this->actingAs($this->user)->postJson("/api/v1/magazijn/candidates/$id/counts", ['quantity' => -1, 'client_uuid' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->actingAs($this->user)->postJson("/api/v1/magazijn/candidates/$id/counts", ['quantity' => 1])->assertUnprocessable()->assertJsonValidationErrors('client_uuid');
        $this->actingAs($this->user)->postJson('/api/v1/magazijn/candidates/99999/counts', ['quantity' => 1, 'client_uuid' => (string) Str::uuid()])->assertNotFound();
        $this->assertSame(0, CandidateCount::count());
    }

    // S3 — list
    public function test_the_list_is_paginated_by_30_and_everybody_sees_every_candidate(): void
    {
        foreach (range(1, 31) as $i) {
            $this->candidate(['description' => "Ding $i"]);
        }

        $page = $this->actingAs($this->makeUser())->getJson('/api/v1/magazijn/candidates')->assertOk();
        $this->assertCount(30, $page->json('data'));
        $this->assertSame(31, $page->json('meta.total'));
        $this->assertSame('Ding 31', $page->json('data.0.description'), 'newest first');
    }

    public function test_the_list_searches_description_barcode_brand_and_supplier_reference_and_filters_by_status(): void
    {
        $this->candidate(['description' => 'Spot buiten', 'barcode' => '5400000000099']);
        $this->candidate(['description' => 'Kabel', 'brand' => 'Lumtec']);
        $this->candidate(['description' => 'Mof', 'supplier_reference' => 'MF-16']);
        $this->candidate(['description' => 'Oude spot', 'status' => 'rejected', 'reason' => 'dubbel']);

        $descriptions = fn (string $query) => array_column($this->actingAs($this->user)->getJson("/api/v1/magazijn/candidates?$query")->assertOk()->json('data'), 'description');

        $this->assertEqualsCanonicalizing(['Spot buiten', 'Oude spot'], $descriptions('search=spot'));
        $this->assertSame(['Spot buiten'], $descriptions('search=5400000000099'));
        $this->assertSame(['Kabel'], $descriptions('search=lumtec'));
        $this->assertSame(['Mof'], $descriptions('search=MF-16'));
        $this->assertSame(['Oude spot'], $descriptions('status=rejected'));
        $this->assertCount(3, $descriptions('status=pending'));
        $this->assertSame(['Oude spot'], $descriptions('search=spot&status=rejected'));
        $this->actingAs($this->user)->getJson('/api/v1/magazijn/candidates?status=bogus')->assertUnprocessable();
    }

    public function test_the_list_shows_the_latest_count_and_the_match(): void
    {
        $product = Product::firstWhere('reference', 'ARM-LED-400');
        $candidate = $this->candidate(['description' => 'Led', 'status' => 'existing', 'matched_product_id' => $product->id]);
        CandidateCount::create(['candidate_id' => $candidate->id, 'user_id' => $this->user->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => 2]);
        CandidateCount::create(['candidate_id' => $candidate->id, 'user_id' => $this->user->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => 9]);

        $row = $this->actingAs($this->user)->getJson('/api/v1/magazijn/candidates')->assertOk()->json('data.0');

        $this->assertEquals(9.0, $row['latest_count']['quantity']);
        $this->assertSame(['id' => $product->id, 'reference' => 'ARM-LED-400', 'name' => $product->name], $row['matched_product']);
    }

    // S2/S3 — the photo is optional
    public function test_a_candidate_needs_no_photo_and_can_get_one(): void
    {
        $id = $this->report()->assertCreated()->json('id');

        $response = $this->actingAs($this->user)->post("/api/v1/magazijn/candidates/$id/photos", ['photo' => UploadedFile::fake()->image('label.jpg', 200, 200)], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->assertCount(1, $response->json('photos'));
        $this->assertNotEmpty($response->json('photos.0.url'));
        $this->assertSame(1, Candidate::find($id)->getMedia('photos')->count());
    }

    public function test_a_photo_must_be_a_small_image(): void
    {
        $id = $this->report()->json('id');
        $post = fn ($file) => $this->actingAs($this->user)->post("/api/v1/magazijn/candidates/$id/photos", ['photo' => $file], ['Accept' => 'application/json']);

        $post(UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))->assertUnprocessable()->assertJsonValidationErrors('photo');
        $post(UploadedFile::fake()->create('run.php', 10, 'text/x-php'))->assertUnprocessable();
        $post(UploadedFile::fake()->image('huge.jpg')->size(6000))->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->actingAs($this->user)->postJson("/api/v1/magazijn/candidates/$id/photos", [])->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->assertSame(0, Candidate::find($id)->getMedia('photos')->count());
    }

    public function test_a_candidate_has_at_most_five_photos_and_only_while_pending(): void
    {
        $id = $this->report()->json('id');
        $post = fn (int $id) => $this->actingAs($this->user)->post("/api/v1/magazijn/candidates/$id/photos", ['photo' => UploadedFile::fake()->image('a.png', 50, 50)], ['Accept' => 'application/json']);

        foreach (range(1, Candidate::MAX_PHOTOS) as $ignored) {
            $post($id)->assertCreated();
        }
        $post($id)->assertUnprocessable();
        $this->assertSame(Candidate::MAX_PHOTOS, Candidate::find($id)->getMedia('photos')->count());

        $done = $this->candidate(['status' => 'rejected']);
        $post($done->id)->assertStatus(409)->assertJsonPath('error', 'candidate_not_pending');
    }

    // S3 — access
    public function test_everything_needs_a_session_and_warehouse_access(): void
    {
        $candidate = $this->candidate();
        $calls = [
            ['POST', '/api/v1/magazijn/candidates/suggest', ['description' => 'x']],
            ['POST', '/api/v1/magazijn/candidates', ['description' => 'x', 'client_uuid' => (string) Str::uuid()]],
            ['GET', '/api/v1/magazijn/candidates', []],
            ['POST', "/api/v1/magazijn/candidates/{$candidate->id}/counts", ['quantity' => 1, 'client_uuid' => (string) Str::uuid()]],
            ['POST', "/api/v1/magazijn/candidates/{$candidate->id}/photos", []],
        ];

        foreach ($calls as [$method, $uri, $body]) {
            $this->json($method, $uri, $body)->assertUnauthorized();
        }
        foreach ($calls as [$method, $uri, $body]) {
            $this->actingAs($this->makeUser(['organization_id' => Organization::claesenId()], ['admin']))->json($method, $uri, $body)->assertForbidden();
            $this->actingAs($this->makeUser(['organization_id' => BertelsAccess::organization()->id, 'is_active' => false]))->json($method, $uri, $body)->assertForbidden();
        }

        $this->assertSame(1, Candidate::count());
        $this->assertSame(0, CandidateCount::count());
    }

    public function test_bertels_users_and_warehouse_workers_can_report_and_a_claesen_super_admin_too(): void
    {
        $this->report([], $this->makeUser())->assertCreated();
        $this->report([], $this->makeUser([], ['warehouse_worker']))->assertCreated();
        $this->report([], $this->makeUser(['organization_id' => Organization::claesenId()], ['super_admin']))->assertCreated();

        $this->assertSame(3, Candidate::count());
    }

    // The existing lookup and search contracts do not change
    public function test_lookup_and_search_responses_are_unchanged(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/magazijn/products/lookup?barcode=999')
            ->assertOk()->assertExactJson(['products' => [], 'cafca_available' => true]);
        $this->assertSame(
            ['id', 'cafca_id', 'reference', 'barcode', 'name', 'brand', 'unit', 'warehouse', 'location', 'other_locations', 'location_source', 'app_location', 'cafca_quantity', 'last_counted', 'last_movement_at', 'stock', 'photo_url', 'pending_suggestions'],
            array_keys($this->actingAs($this->user)->getJson('/api/v1/magazijn/products/lookup?barcode=2900000001015')->json('products.0')),
        );
    }
}

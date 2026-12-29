<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\ProductSuggestion;
use Modules\Magazijn\Services\ProductMirror;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** MAG-21 S4–S6: suggestions for a missing barcode or brand, and the photo of a product. Nothing here touches CAFCA. */
class ProductSuggestionApiTest extends TestCase
{
    use RefreshDatabase;
    use WritesToFakeCafca;

    private const BASE = '/api/v1/magazijn';

    /** A valid EAN-13 nobody has. */
    private const FREE_EAN = '4006381333931';

    private User $user;

    /** No barcode, no brand. */
    private Product $bare;

    protected function setUp(): void
    {
        parent::setUp();
        FakeCafca::use();
        Storage::fake('public');
        $this->user = $this->makeUser();
        app(ProductMirror::class)->sync();
        $this->bare = Product::firstWhere('reference', 'GEREED-100');
    }

    private function makeUser(array $attributes = [], array $roles = []): User
    {
        $user = User::factory()->create($attributes + ['name' => 'Jan', 'is_active' => true, 'organization_id' => BertelsAccess::organization()->id]);
        foreach ($roles as $role) {
            $user->assignRole(Role::findOrCreate($role, 'web'));
        }

        return $user;
    }

    private function suggest(array $data = [], ?Product $product = null, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->postJson(self::BASE.'/products/'.($product ?? $this->bare)->id.'/suggestions', $data + [
            'client_uuid' => (string) Str::uuid(), 'barcode' => self::FREE_EAN, 'source' => 'scan',
        ]);
    }

    private function photo(?Product $product = null, ?UploadedFile $file = null, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->post(self::BASE.'/products/'.($product ?? $this->bare)->id.'/photos', ['photo' => $file ?? UploadedFile::fake()->image('box.jpg', 300, 300)], ['Accept' => 'application/json']);
    }

    // S6 — create
    public function test_a_barcode_and_a_brand_become_two_pending_suggestions(): void
    {
        $uuid = (string) Str::uuid();
        $response = $this->suggest(['client_uuid' => $uuid, 'barcode' => ' '.self::FREE_EAN.' ', 'brand' => '  Nieuw Merk ', 'source' => 'ai'])
            ->assertCreated()->assertJsonCount(2, 'suggestions');

        $rows = ProductSuggestion::orderBy('id')->get();
        $this->assertSame(['barcode', 'brand'], $rows->pluck('field')->all());
        $this->assertSame([self::FREE_EAN, 'Nieuw Merk'], $rows->pluck('value')->all());
        $this->assertSame(['ai', 'ai'], $rows->pluck('source')->all());
        $this->assertSame(['pending', 'pending'], $rows->pluck('status')->all());
        $this->assertSame([$this->user->id, $this->user->id], $rows->pluck('suggested_by')->all());
        $this->assertSame([$this->bare->id, $this->bare->id], $rows->pluck('product_id')->all());
        $this->assertNull($rows[0]->guest_cafca_user_id);
        $this->assertSame(['id', 'field', 'value', 'source', 'status', 'suggested_at'], array_keys($response->json('suggestions.0')));
        $this->assertSame(['barcode', 'brand'], array_column($response->json('suggestions'), 'field'));
        $this->assertSame($rows[0]->id, $response->json('suggestions.0.id'));
        $this->assertSame('pending', $response->json('suggestions.1.status'));
        $this->assertSame('ai', $response->json('suggestions.1.source'));
    }

    public function test_only_the_barcode_or_only_the_brand_is_enough(): void
    {
        $this->suggest(['brand' => null])->assertCreated()->assertJsonCount(1, 'suggestions')->assertJsonPath('suggestions.0.field', 'barcode');
        $this->suggest(['barcode' => '', 'brand' => 'Philips'], $this->bare)->assertCreated()->assertJsonCount(1, 'suggestions')->assertJsonPath('suggestions.0.field', 'brand');
        $this->assertSame(2, ProductSuggestion::count());
    }

    public function test_the_same_uuid_again_returns_the_same_suggestions_without_writing(): void
    {
        $uuid = (string) Str::uuid();
        $first = $this->suggest(['client_uuid' => $uuid, 'brand' => 'Philips'])->assertCreated();
        $again = $this->suggest(['client_uuid' => $uuid, 'brand' => 'Philips'])->assertOk();

        $this->assertSame($first->json('suggestions'), $again->json('suggestions'));
        $this->assertSame(2, ProductSuggestion::count());
    }

    public function test_a_uuid_of_somebody_else_is_a_conflict(): void
    {
        $uuid = (string) Str::uuid();
        $this->suggest(['client_uuid' => $uuid])->assertCreated();

        $this->suggest(['client_uuid' => $uuid, 'barcode' => '5901234123457'], null, $this->makeUser())->assertStatus(409);
        $this->assertSame(1, ProductSuggestion::count());
    }

    // S5 — rules
    public function test_both_fields_empty_is_unprocessable(): void
    {
        foreach ([['barcode' => null, 'brand' => null], ['barcode' => '  ', 'brand' => ' '], ['barcode' => '', 'brand' => '']] as $data) {
            $this->suggest($data)->assertUnprocessable();
        }
        $this->assertSame(0, ProductSuggestion::count());
    }

    public static function invalid(): array
    {
        return [
            'check digit' => [['barcode' => '4006381333932'], 'barcode'],
            'letters' => [['barcode' => 'ABC123'], 'barcode'],
            'barcode too long' => [['barcode' => str_repeat('1', 65)], 'barcode'],
            'brand too long' => [['brand' => str_repeat('a', 101), 'barcode' => null], 'brand'],
            'unknown source' => [['source' => 'magic'], 'source'],
            'no source' => [['source' => null], 'source'],
            'no uuid' => [['client_uuid' => 'nope'], 'client_uuid'],
        ];
    }

    #[DataProvider('invalid')]
    public function test_invalid_input_is_unprocessable_and_stores_nothing(array $data, string $field): void
    {
        $this->suggest($data)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame(0, ProductSuggestion::count());
    }

    public function test_a_barcode_of_another_product_is_a_conflict_with_that_product(): void
    {
        $other = Product::firstWhere('reference', 'ARM-LED-400');

        $this->suggest(['barcode' => $other->barcode])->assertStatus(409)
            ->assertExactJson(['error' => 'barcode_taken', 'product' => ['id' => $other->id, 'reference' => 'ARM-LED-400', 'name' => 'Led-armatuur sportveld 400 W']]);
        $this->assertSame(0, ProductSuggestion::count());
    }

    public function test_a_taken_barcode_is_also_found_as_upc_a_or_ean_13(): void
    {
        // 036000291452 (UPC-A) is the same article as 0036000291452 (EAN-13)
        $other = Product::create(['cafca_id' => 'UPC-1-1', 'reference' => 'UPC-1', 'name' => 'Upc', 'barcode' => '0036000291452', 'is_active' => true]);

        $this->suggest(['barcode' => '036000291452'])->assertStatus(409)->assertJsonPath('product.id', $other->id);
    }

    public function test_the_barcode_of_the_same_product_is_not_a_conflict(): void
    {
        $same = Product::firstWhere('reference', 'ARM-LED-400');

        $this->suggest(['barcode' => $same->barcode], $same)->assertCreated();
    }

    public function test_the_brand_is_written_like_the_brand_of_the_mirror(): void
    {
        $this->suggest(['barcode' => null, 'brand' => '  LUMTEC '])->assertCreated()->assertJsonPath('suggestions.0.value', 'Lumtec');
        $this->suggest(['barcode' => null, 'brand' => 'kabel pro'])->assertCreated()->assertJsonPath('suggestions.0.value', 'Kabelpro');
        $this->assertSame(['Kabelpro'], ProductSuggestion::pluck('value')->all(), 'the second one replaced the first (same product and field)');
    }

    public function test_an_unknown_brand_is_kept_as_typed_but_trimmed(): void
    {
        $this->suggest(['barcode' => null, 'brand' => '  Zeer Nieuw Merk  '])->assertCreated()->assertJsonPath('suggestions.0.value', 'Zeer Nieuw Merk');
        $this->suggest(['barcode' => null, 'brand' => str_repeat('b', 100)], Product::firstWhere('reference', 'KAB-SCH-16'))->assertCreated();
    }

    // S4 — one pending per product and field
    public function test_a_new_suggestion_replaces_the_pending_one_and_keeps_one_row(): void
    {
        $first = $this->suggest(['source' => 'scan'])->assertCreated()->json('suggestions.0.id');
        $this->travel(1)->hour();
        $second = $this->suggest(['barcode' => '5901234123457', 'source' => 'manual'])->assertCreated();

        $this->assertSame($first, $second->json('suggestions.0.id'), 'the pending row is updated, its history is created_at (first) and suggested_at (last)');
        $row = ProductSuggestion::sole();
        $this->assertSame(['5901234123457', 'manual', 'pending'], [$row->value, $row->source, $row->status]);
        $this->assertTrue($row->suggested_at->gt($row->created_at));
    }

    public function test_after_the_office_handled_a_suggestion_a_new_one_is_a_new_row(): void
    {
        $this->suggest()->assertCreated();
        ProductSuggestion::sole()->update(['status' => 'rejected', 'reason' => 'x']);

        $this->suggest(['barcode' => '5901234123457'])->assertCreated();

        $this->assertSame(['rejected', 'pending'], ProductSuggestion::orderBy('id')->pluck('status')->all());
    }

    public function test_suggestions_of_two_products_do_not_replace_each_other(): void
    {
        $this->suggest(['barcode' => self::FREE_EAN])->assertCreated();
        $this->suggest(['barcode' => '5901234123457'], Product::firstWhere('reference', 'KAB-SCH-16'))->assertCreated();

        $this->assertSame(2, ProductSuggestion::count());
    }

    public function test_a_missing_product_is_a_404(): void
    {
        $this->actingAs($this->user)->postJson(self::BASE.'/products/999999/suggestions', ['client_uuid' => (string) Str::uuid(), 'barcode' => self::FREE_EAN, 'source' => 'scan'])->assertNotFound();
    }

    // S4 — guest attribution (MAG-12)
    public function test_a_guest_suggestion_carries_the_attribution(): void
    {
        $this->mirrorCafcaUsers();
        config(['magazijn.guest.enabled' => true]);
        $this->withHeaders(['Origin' => 'http://localhost'])->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 6])->assertOk();

        $this->withHeaders(['User-Agent' => 'MagazijnApp/1.0', 'Origin' => 'http://localhost'])->withServerVariables(['REMOTE_ADDR' => '10.0.0.7'])
            ->postJson(self::BASE.'/products/'.$this->bare->id.'/suggestions', ['client_uuid' => (string) Str::uuid(), 'barcode' => self::FREE_EAN, 'source' => 'scan'])
            ->assertCreated();

        $this->assertEquals(
            ['guest_cafca_user_id' => 6, 'guest_cafca_login' => 'JP', 'guest_ip' => '10.0.0.7', 'guest_user_agent' => 'MagazijnApp/1.0'],
            ProductSuggestion::sole()->only(['guest_cafca_user_id', 'guest_cafca_login', 'guest_ip', 'guest_user_agent']),
        );
    }

    public function test_a_normal_user_suggestion_has_no_guest_attribution(): void
    {
        $this->suggest()->assertCreated();

        $this->assertNull(ProductSuggestion::sole()->guest_cafca_login);
    }

    // S6 — payload: pending_suggestions
    public function test_the_product_payload_lists_what_is_pending(): void
    {
        $this->suggest(['brand' => 'Philips'])->assertCreated();
        $bare = $this->actingAs($this->user)->getJson(self::BASE.'/products?search=GEREED')->json('data.0');

        $this->assertSame(['barcode' => self::FREE_EAN, 'brand' => 'Philips'], $bare['pending_suggestions']);
        $this->assertSame(['id', 'cafca_id', 'reference', 'barcode', 'name', 'brand', 'unit', 'warehouse', 'location', 'other_locations', 'location_source', 'app_location', 'cafca_quantity', 'last_counted', 'last_movement_at', 'stock', 'photo_url', 'pending_suggestions'], array_keys($bare));
    }

    public function test_nothing_pending_is_an_empty_json_object_and_handled_suggestions_do_not_count(): void
    {
        $other = $this->actingAs($this->user)->get(self::BASE.'/products?search=ARM-LED');
        $this->assertStringContainsString('"pending_suggestions":{}', $other->getContent());

        $this->suggest()->assertCreated();
        ProductSuggestion::sole()->update(['status' => 'entered']);
        $this->assertStringContainsString('"pending_suggestions":{}', $this->actingAs($this->user)->get(self::BASE.'/products?search=GEREED')->getContent());
    }

    public function test_lookup_and_search_carry_the_new_keys_too(): void
    {
        // KAB-SCH-16 has a brand in CAFCA but no barcode; GEREED-100 has neither
        $this->suggest(['barcode' => self::FREE_EAN], Product::firstWhere('reference', 'KAB-SCH-16'))->assertCreated();
        $this->suggest(['barcode' => null, 'brand' => 'Philips'])->assertCreated();

        $this->assertSame(['brand' => 'Philips'], $this->actingAs($this->user)->getJson(self::BASE.'/products/search?term=Kabelschaar')->json('products.0.pending_suggestions'));
        $arm = $this->actingAs($this->user)->getJson(self::BASE.'/products/lookup?barcode=2900000001015')->assertOk();
        $this->assertSame([], $arm->json('products.0.pending_suggestions'));
        $this->assertNull($arm->json('products.0.photo_url'));
        $this->assertSame([self::FREE_EAN], array_values($this->actingAs($this->user)->getJson(self::BASE.'/products?search=KAB-SCH')->json('data.0.pending_suggestions')));
    }

    // S6 — photos
    public function test_a_product_photo_is_stored_and_the_payload_has_its_url(): void
    {
        $this->assertNull($this->actingAs($this->user)->getJson(self::BASE.'/products?search=GEREED')->json('data.0.photo_url'));

        $response = $this->photo()->assertCreated();

        $this->assertSame($this->bare->id, $response->json('id'));
        $this->assertSame('GEREED-100', $response->json('reference'));
        $this->assertNotEmpty($response->json('photo_url'));
        $this->assertSame([], $response->json('pending_suggestions'));
        $this->assertSame(1, $this->bare->fresh()->getMedia('photos')->count());
        $this->assertSame($response->json('photo_url'), $this->actingAs($this->user)->getJson(self::BASE.'/products?search=GEREED')->json('data.0.photo_url'));
    }

    public function test_the_photo_url_is_the_latest_photo(): void
    {
        $first = $this->photo()->assertCreated()->json('photo_url');
        $second = $this->photo(null, UploadedFile::fake()->image('b.png', 80, 80))->assertCreated()->json('photo_url');

        $this->assertNotSame($first, $second);
        $this->assertSame("/api/v1/magazijn/products/{$this->bare->id}/photo?v=".$this->bare->fresh()->getMedia('photos')->last()->id, $second);
        $this->assertSame(2, $this->bare->fresh()->getMedia('photos')->count());
    }

    public function test_a_photo_must_be_a_small_image(): void
    {
        $this->photo(null, UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'))->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->photo(null, UploadedFile::fake()->image('huge.jpg')->size(5121))->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->actingAs($this->user)->postJson(self::BASE.'/products/'.$this->bare->id.'/photos', [])->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->photo(null, UploadedFile::fake()->image('ok.webp', 60, 60))->assertCreated();

        $this->assertSame(1, $this->bare->fresh()->getMedia('photos')->count());
    }

    public function test_a_photo_for_a_missing_product_is_a_404(): void
    {
        $this->actingAs($this->user)->post(self::BASE.'/products/999999/photos', ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertNotFound();
    }

    // Access
    public function test_both_routes_need_a_session_and_warehouse_access(): void
    {
        $calls = [
            ['POST', self::BASE."/products/{$this->bare->id}/suggestions", ['client_uuid' => (string) Str::uuid(), 'barcode' => self::FREE_EAN, 'source' => 'scan']],
            ['POST', self::BASE."/products/{$this->bare->id}/photos", []],
        ];

        foreach ($calls as [$method, $uri, $body]) {
            $this->json($method, $uri, $body)->assertUnauthorized();
        }
        foreach ($calls as [$method, $uri, $body]) {
            $this->actingAs($this->makeUser(['organization_id' => Organization::claesenId()], ['admin']))->json($method, $uri, $body)->assertForbidden();
            $this->actingAs($this->makeUser(['is_active' => false]))->json($method, $uri, $body)->assertForbidden();
        }

        $this->assertSame(0, ProductSuggestion::count());
        $this->assertSame(0, $this->bare->getMedia('photos')->count());
    }

    public function test_a_warehouse_worker_can_suggest_and_upload(): void
    {
        $worker = $this->makeUser([], ['warehouse_worker']);

        $this->suggest([], null, $worker)->assertCreated();
        $this->photo(null, null, $worker)->assertCreated();
    }

    public function test_suggesting_never_changes_the_product_or_cafca(): void
    {
        $before = $this->bare->fresh()->getAttributes();
        $this->suggest(['brand' => 'Philips'])->assertCreated();

        $this->assertSame($before, $this->bare->fresh()->getAttributes());
    }
}

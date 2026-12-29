<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\ProductSuggestion;
use Modules\Magazijn\Services\GuestMode;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * MAG-29 S2–S4: the app's autocomplete while typing (`products/suggest`) and the known brands (`brands`).
 * Both read only the MySQL mirror; the fake CAFCA must never be queried.
 */
class ProductAutocompleteApiTest extends TestCase
{
    use RefreshDatabase;
    use WritesToFakeCafca;

    private const BASE = '/api/v1/magazijn';

    private User $user;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        FakeCafca::use();
        $this->user = User::factory()->create(['name' => 'Jan', 'is_active' => true, 'organization_id' => BertelsAccess::organization()->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $extra */
    private function make(string $reference, string $name = 'Artikel', array $extra = []): Product
    {
        $this->seq++;

        return Product::create($extra + ['cafca_id' => "9{$this->seq}-1", 'reference' => $reference, 'name' => $name, 'is_active' => true]);
    }

    private function suggest(string $term, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->getJson(self::BASE.'/products/suggest?'.http_build_query(['term' => $term]));
    }

    /** @return list<string> the references, in the order returned */
    private function references(string $term): array
    {
        return array_column($this->suggest($term)->assertOk()->json('products'), 'reference');
    }

    /** @return list<string> the references, in the order returned, for somebody counting $zone */
    private function referencesIn(string $term, string $zone): array
    {
        return array_column($this->actingAs($this->user)->getJson(self::BASE.'/products/suggest?'.http_build_query(['term' => $term, 'zone' => $zone]))->assertOk()->json('products'), 'reference');
    }

    private function brands(?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->getJson(self::BASE.'/brands');
    }

    // ---- S2: match kinds ----

    public function test_it_matches_the_cafca_id_by_prefix_only(): void
    {
        $this->make('REF-A', 'Een', ['cafca_id' => '55001-1']);

        $this->assertSame(['REF-A'], $this->references('5500'));
        $this->assertSame(['REF-A'], $this->references('55001-1'));
        $this->assertSame([], $this->references('001'));
    }

    public function test_it_matches_the_reference_anywhere_ignoring_case(): void
    {
        $this->make('ARM-LED-400');

        $this->assertSame(['ARM-LED-400'], $this->references('led'));
        $this->assertSame(['ARM-LED-400'], $this->references('LED-4'));
        $this->assertSame([], $this->references('ledx'));
    }

    public function test_it_matches_the_barcode_by_prefix_only(): void
    {
        $this->make('REF-B', 'Naam', ['barcode' => '2900000001015']);

        $this->assertSame(['REF-B'], $this->references('29000000010'));
        $this->assertSame(['REF-B'], $this->references('2900000001015'));
        $this->assertSame([], $this->references('00000001'));
    }

    public function test_it_matches_a_upc_a_and_its_ean_13_equivalent(): void
    {
        $this->make('REF-EAN', 'Naam', ['barcode' => '0036000291452']);
        $this->make('REF-UPC', 'Naam', ['barcode' => '123456789012']);

        $this->assertSame(['REF-EAN'], $this->references('036000291452'));
        $this->assertSame(['REF-UPC'], $this->references('0123456789012'));
    }

    public function test_it_matches_when_every_word_of_the_term_is_in_the_name_in_any_order(): void
    {
        $this->make('REF-C', 'Led-armatuur sportveld 400 W');

        $this->assertSame(['REF-C'], $this->references('sportveld armatuur'));
        $this->assertSame(['REF-C'], $this->references('ARMATUUR   sportveld'));
        $this->assertSame(['REF-C'], $this->references('400'));
        $this->assertSame([], $this->references('sportveld kabel'));
    }

    public function test_like_wildcards_in_the_term_are_literal(): void
    {
        $this->make('REF-D', 'Kabel 100% koper');
        $this->make('REF-E', 'Kabel 100 koper');

        $this->assertSame(['REF-D'], $this->references('100%'));
        $this->assertSame([], $this->references('1_0'));
    }

    // ---- S2: order, cap, active only ----

    public function test_exact_matches_come_first_then_prefix_kinds_then_the_rest_then_by_reference(): void
    {
        $this->make('ZZ-REST-ABC', 'Gewone naam');                              // contains in reference -> rest
        $this->make('AA-REST-ABC', 'Andere naam');                              // rest, earlier reference
        $this->make('ABC-LONG', 'Naam');                                        // reference prefix
        $this->make('X1', 'Naam', ['cafca_id' => 'ABC-1']);                     // cafca_id prefix
        $this->make('X2', 'Naam', ['barcode' => 'ABC99']);                      // barcode prefix is digits only: not a barcode match
        $this->make('X3', 'ABC naam');                                          // name prefix
        $this->make('ABC', 'Exacte referentie');                                // exact reference

        $this->assertSame(['ABC', 'ABC-LONG', 'X1', 'X3', 'AA-REST-ABC', 'ZZ-REST-ABC'], $this->references('abc'));
    }

    public function test_an_exact_cafca_id_or_barcode_beats_a_prefix_match(): void
    {
        $this->make('AAA-1', 'Naam', ['cafca_id' => '4000-1']);     // cafca_id prefix of 4000
        $this->make('BBB-2', 'Naam', ['cafca_id' => '4000']);       // exact cafca_id
        $this->make('CCC-3', 'Naam', ['barcode' => '40001']);       // barcode prefix
        $this->make('DDD-4', 'Naam', ['barcode' => '4000']);       // exact barcode

        $this->assertSame(['BBB-2', 'DDD-4', 'AAA-1', 'CCC-3'], $this->references('4000'));
    }

    public function test_it_returns_at_most_eight_products_the_first_by_reference(): void
    {
        foreach (range(1, 12) as $i) {
            $this->make(sprintf('KAB-%02d', $i));
        }

        $this->assertSame(array_map(fn (int $i) => sprintf('KAB-%02d', $i), range(1, 8)), $this->references('kab'));
    }

    public function test_inactive_products_are_never_suggested(): void
    {
        $this->make('KAB-ON');
        $this->make('KAB-OFF', 'Artikel', ['is_active' => false]);

        $this->assertSame(['KAB-ON'], $this->references('kab'));
    }

    public function test_an_empty_result_is_an_empty_list(): void
    {
        $this->make('KAB-1');

        $this->suggest('nothing')->assertOk()->assertExactJson(['products' => []]);
    }

    public function test_it_returns_the_full_product_payload_without_n_plus_one_queries(): void
    {
        $first = $this->make('PAY-1', 'Naam', ['brand' => 'Niko', 'barcode' => '2900000001015']);
        ProductSuggestion::create(['product_id' => $first->id, 'field' => 'brand', 'value' => 'Philips', 'status' => ProductSuggestion::PENDING, 'source' => 'manual', 'suggested_by' => $this->user->id, 'suggested_at' => now(), 'client_uuid' => (string) \Illuminate\Support\Str::uuid()]);

        $one = $this->suggest('pay')->assertOk();
        $one->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.id', $first->id)
            ->assertJsonPath('products.0.reference', 'PAY-1')
            ->assertJsonPath('products.0.brand', 'Niko')
            ->assertJsonPath('products.0.pending_suggestions.brand', 'Philips')
            ->assertJsonStructure(['products' => [['id', 'cafca_id', 'reference', 'barcode', 'name', 'brand', 'unit', 'warehouse', 'location', 'location_source', 'app_location', 'cafca_quantity', 'last_counted', 'last_movement_at', 'stock', 'photo_url', 'pending_suggestions']]]);

        $queries = function (string $term): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->suggest($term)->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $withOne = $queries('pay');
        foreach (range(2, 8) as $i) {
            $this->make("PAY-$i");
        }
        $this->assertSame($withOne, $queries('pay'), 'the payload relations are eager-loaded, not queried per product');
    }

    // ---- MAG-31 S3/S4: the zone I count comes first, after an exact match ----

    public function test_the_products_of_my_zone_come_before_better_ranked_products_of_other_zones(): void
    {
        $this->make('ABC-ELSEWHERE', 'Naam', ['warehouse' => 'Showroom']);          // reference prefix, other zone
        $this->make('ZZ-MINE', 'ABC naam', ['warehouse' => 'Magazijn']);            // name prefix, my zone
        $this->make('AA-MINE-ABC', 'Andere', ['warehouse' => 'Magazijn']);          // reference contains (rank 5), my zone

        $this->assertSame(['ABC-ELSEWHERE', 'ZZ-MINE', 'AA-MINE-ABC'], $this->references('abc'));
        $this->assertSame(['ZZ-MINE', 'AA-MINE-ABC', 'ABC-ELSEWHERE'], $this->referencesIn('abc', 'Magazijn'));
    }

    public function test_an_exact_match_outside_my_zone_stays_first(): void
    {
        $this->make('ABC-MINE', 'Naam', ['warehouse' => 'Magazijn']);
        $this->make('ABC', 'Exacte referentie', ['warehouse' => 'Showroom']);
        $this->make('X1', 'Naam', ['cafca_id' => 'ABC', 'warehouse' => 'Showroom']);
        $this->make('X2', 'Naam', ['barcode' => '4000', 'warehouse' => 'Showroom']);
        $this->make('X3', 'Naam', ['cafca_id' => '4000-9', 'warehouse' => 'Magazijn']);

        $this->assertSame(['ABC', 'X1', 'ABC-MINE'], $this->referencesIn('abc', 'Magazijn'));
        $this->assertSame(['X2', 'X3'], $this->referencesIn('4000', 'Magazijn'));
    }

    public function test_within_the_zone_group_and_the_rest_today_s_order_holds(): void
    {
        $this->make('ZZ-REST-ABC', 'Gewone naam', ['warehouse' => 'Magazijn']);
        $this->make('AA-REST-ABC', 'Andere naam', ['warehouse' => 'Magazijn']);
        $this->make('ABC-LONG', 'Naam', ['warehouse' => 'Magazijn']);
        $this->make('X3', 'ABC naam', ['warehouse' => 'Magazijn']);
        $this->make('ABC', 'Exact', ['warehouse' => 'Magazijn']);
        $this->make('OT-ABC', 'Naam', ['warehouse' => 'Showroom']);
        $this->make('ABC-OT', 'Naam', ['warehouse' => 'Showroom']);
        $this->make('B-OT', 'ABC naam', ['warehouse' => 'Showroom']);

        $this->assertSame(['ABC', 'ABC-LONG', 'X3', 'AA-REST-ABC', 'ZZ-REST-ABC', 'ABC-OT', 'B-OT', 'OT-ABC'], $this->referencesIn('abc', 'Magazijn'));
    }

    public function test_the_zone_is_compared_like_the_product_list_trimmed_and_ignoring_case(): void
    {
        $this->make('ABC-ELSEWHERE', 'Naam', ['warehouse' => 'Showroom']);
        $this->make('ZZ-MINE-ABC', 'Naam', ['warehouse' => 'Magazijn']);

        $this->assertSame(['ZZ-MINE-ABC', 'ABC-ELSEWHERE'], $this->referencesIn('abc', '  magazijn '));
    }

    public function test_the_app_location_zone_counts_when_cafca_has_no_position(): void
    {
        $this->make('ABC-ELSEWHERE', 'Naam', ['warehouse' => 'Showroom']);
        $this->make('ZZ-APP-ABC', 'Naam', ['warehouse' => 'Showroom', 'app_warehouse' => 'Magazijn', 'app_position' => 'B-12']);           // shown in Magazijn
        $this->make('ZZ-CAFCA-ABC', 'Naam', ['warehouse' => 'Showroom', 'cafca_position' => 'A-1', 'app_warehouse' => 'Magazijn', 'app_position' => 'B-12']); // CAFCA position wins: Showroom

        $this->assertSame(['ZZ-APP-ABC', 'ABC-ELSEWHERE', 'ZZ-CAFCA-ABC'], $this->referencesIn('abc', 'Magazijn'));
        $this->assertSame(['ABC-ELSEWHERE', 'ZZ-CAFCA-ABC', 'ZZ-APP-ABC'], $this->referencesIn('abc', 'Showroom'));
    }

    public function test_without_a_zone_an_empty_zone_or_an_unknown_zone_the_order_is_unchanged(): void
    {
        $this->make('ABC-ELSEWHERE', 'Naam', ['warehouse' => 'Showroom']);
        $this->make('ZZ-MINE', 'ABC naam', ['warehouse' => 'Magazijn']);
        $today = $this->references('abc');

        $this->assertSame(['ABC-ELSEWHERE', 'ZZ-MINE'], $today);
        $this->assertSame($today, $this->referencesIn('abc', ''));
        $this->assertSame($today, $this->referencesIn('abc', '   '));
        $this->assertSame($today, $this->referencesIn('abc', 'Bestaat niet'));
    }

    public function test_the_zone_changes_the_order_only_not_what_matches_the_cap_or_the_shape(): void
    {
        foreach (range(1, 10) as $i) {
            $this->make(sprintf('KAB-%02d', $i), 'Naam', ['warehouse' => 'Showroom']);
        }
        foreach (range(1, 10) as $i) {
            $this->make(sprintf('ZZ-KAB-%02d', $i), 'Naam', ['warehouse' => 'Magazijn']);
        }
        $this->make('ZZ-KAB-OFF', 'Naam', ['warehouse' => 'Magazijn', 'is_active' => false]);
        $this->make('NOMATCH', 'Naam', ['warehouse' => 'Magazijn']);

        $this->assertSame(array_map(fn (int $i) => sprintf('ZZ-KAB-%02d', $i), range(1, 8)), $this->referencesIn('kab', 'Magazijn'));

        $plain = $this->suggest('kab')->assertOk()->json('products');
        $zoned = $this->actingAs($this->user)->getJson(self::BASE.'/products/suggest?'.http_build_query(['term' => 'kab', 'zone' => 'Magazijn']))->assertOk()->json('products');
        $this->assertCount(8, $zoned);
        $this->assertSame(array_keys($plain[0]), array_keys($zoned[0]));
    }

    public function test_a_zone_longer_than_the_maximum_is_422_and_the_maximum_is_fine(): void
    {
        $this->make('KAB-1');
        $get = fn (string $zone) => $this->actingAs($this->user)->getJson(self::BASE.'/products/suggest?'.http_build_query(['term' => 'kab', 'zone' => $zone]));

        $get(str_repeat('z', \Modules\Magazijn\Services\Zones::MAX_NAME))->assertOk()->assertJsonCount(1, 'products');
        $get(str_repeat('z', \Modules\Magazijn\Services\Zones::MAX_NAME + 1))->assertUnprocessable()->assertJsonValidationErrors(['zone']);
        $this->actingAs($this->user)->getJson(self::BASE.'/products/suggest?term=kab&zone[]=x')->assertUnprocessable()->assertJsonValidationErrors(['zone']);
    }

    public function test_cafca_is_never_queried_with_a_zone(): void
    {
        $this->make('KAB-1', 'Kabel', ['warehouse' => 'Magazijn']);

        $seen = $this->cafcaStatements(function () {
            $this->assertSame(['KAB-1'], $this->referencesIn('kab', 'Magazijn'));
        });

        $this->assertSame([], $seen, 'the typeahead reads the mirror, never CAFCA');
    }

    // ---- S2: term rules ----

    public function test_term_boundaries(): void
    {
        $this->make('7', 'Zeven', ['cafca_id' => '7']);
        $this->make('AB-1');

        $this->suggest('7')->assertOk()->assertJsonCount(1, 'products');   // one digit is an ID
        $this->suggest('a')->assertUnprocessable()->assertJsonValidationErrors(['term']);
        $this->suggest('ab')->assertOk()->assertJsonCount(1, 'products');
        $this->suggest(str_repeat('a', 100))->assertOk()->assertExactJson(['products' => []]);
        $this->suggest(str_repeat('a', 101))->assertUnprocessable()->assertJsonValidationErrors(['term']);
    }

    public function test_a_missing_empty_or_blank_term_is_422(): void
    {
        $this->actingAs($this->user)->getJson(self::BASE.'/products/suggest')->assertUnprocessable()->assertJsonValidationErrors(['term']);
        $this->suggest('')->assertUnprocessable()->assertJsonValidationErrors(['term']);
        $this->suggest('   ')->assertUnprocessable()->assertJsonValidationErrors(['term']);
        $this->actingAs($this->user)->getJson(self::BASE.'/products/suggest?term[]=ab')->assertUnprocessable()->assertJsonValidationErrors(['term']);
    }

    public function test_the_term_is_trimmed_before_it_is_checked(): void
    {
        $this->make('AB-1');

        $this->suggest(' a ')->assertUnprocessable();
        $this->suggest('  ab  ')->assertOk()->assertJsonCount(1, 'products');
    }

    // ---- S2/S3: access ----

    public function test_a_request_without_a_session_is_401(): void
    {
        $this->getJson(self::BASE.'/products/suggest?term=ab')->assertUnauthorized();
        $this->getJson(self::BASE.'/brands')->assertUnauthorized();
    }

    public function test_a_user_outside_the_warehouse_is_403(): void
    {
        $outsider = User::factory()->create(['is_active' => true, 'organization_id' => Organization::claesenId()]);
        $outsider->assignRole(Role::findOrCreate('admin', 'web'));

        $this->suggest('ab', $outsider)->assertForbidden();
        $this->brands($outsider)->assertForbidden();
    }

    public function test_a_guest_session_is_allowed(): void
    {
        $this->mirrorCafcaUsers();
        config(['magazijn.guest.enabled' => true]);
        $this->make('GAST-1');
        $spa = fn () => $this->withHeaders(['Origin' => 'http://localhost']);

        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 1])->assertOk();
        $this->assertTrue(app(GuestMode::class)->isGuestAccount(User::where('email', GuestMode::EMAIL)->firstOrFail()));

        $spa()->getJson(self::BASE.'/products/suggest?term=gast')->assertOk()->assertJsonPath('products.0.reference', 'GAST-1');
        $spa()->getJson(self::BASE.'/brands')->assertOk();
    }

    // ---- S2/S3: the mirror only ----

    public function test_cafca_is_never_queried(): void
    {
        $this->make('KAB-1', 'Kabel', ['brand' => 'Niko']);

        $seen = $this->cafcaStatements(function () {
            $this->suggest('kab')->assertOk()->assertJsonCount(1, 'products');
            $this->suggest('zzz')->assertOk()->assertJsonCount(0, 'products');
            $this->brands()->assertOk()->assertExactJson(['brands' => ['Niko']]);
        });

        $this->assertSame([], $seen, 'the typeahead reads the mirror, never CAFCA');
    }

    // ---- S2/S3: throttles ----

    public function test_each_endpoint_has_its_own_named_throttle(): void
    {
        $this->assertContains('throttle:240,1,magazijn-product-suggest', Route::getRoutes()->getByName('api.magazijn.products.suggest')->middleware());
        $this->assertContains('throttle:60,1,magazijn-brands', Route::getRoutes()->getByName('api.magazijn.brands')->middleware());
    }

    public function test_suggest_allows_240_requests_a_minute_and_then_429(): void
    {
        $this->actingAs($this->user);
        foreach (range(1, 240) as $i) {
            $this->getJson(self::BASE.'/products/suggest?term=ab')->assertOk();
        }
        $this->getJson(self::BASE.'/products/suggest?term=ab')->assertStatus(429);
    }

    public function test_brands_allows_60_requests_a_minute_and_then_429(): void
    {
        $this->actingAs($this->user);
        foreach (range(1, 60) as $i) {
            $this->getJson(self::BASE.'/brands')->assertOk();
        }
        $this->getJson(self::BASE.'/brands')->assertStatus(429);
    }

    // ---- S3: brands ----

    public function test_brands_are_empty_when_there_are_none(): void
    {
        $this->make('NOBRAND-1');
        $this->make('NOBRAND-2', 'Artikel', ['brand' => '']);
        $this->make('NOBRAND-3', 'Artikel', ['brand' => '   ']);

        $this->brands()->assertOk()->assertExactJson(['brands' => []]);
    }

    public function test_brands_are_distinct_and_ignore_case_and_spaces_keeping_the_most_used_spelling(): void
    {
        foreach (['Niko', 'Niko', 'niko', 'NIKO', ' N i k o ', 'Philips', 'philips', 'Phi lips'] as $brand) {
            $this->make('B-'.($this->seq + 1), 'Artikel', ['brand' => $brand]);
        }

        $this->brands()->assertOk()->assertExactJson(['brands' => ['Niko', 'Philips']]);
    }

    public function test_the_kept_spelling_is_the_one_normalize_brand_would_keep(): void
    {
        // Two uses of "ABB", one of "Abb": normalizeBrand("abb") answers "ABB", so does the list
        foreach (['ABB', 'ABB', 'Abb'] as $brand) {
            $this->make('S-'.($this->seq + 1), 'Artikel', ['brand' => $brand]);
        }

        $this->assertSame('ABB', app(\Modules\Magazijn\Services\ProductSuggestions::class)->normalizeBrand('abb'));
        $this->brands()->assertOk()->assertExactJson(['brands' => ['ABB']]);
    }

    public function test_brands_are_ordered_by_product_count_then_by_name(): void
    {
        $uses = ['Zeta' => 1, 'Alfa' => 1, 'Beta' => 3, 'Gamma' => 2, 'Delta' => 2];
        foreach ($uses as $brand => $count) {
            foreach (range(1, $count) as $i) {
                $this->make("O-{$brand}-$i", 'Artikel', ['brand' => $brand]);
            }
        }

        $this->brands()->assertOk()->assertExactJson(['brands' => ['Beta', 'Delta', 'Gamma', 'Alfa', 'Zeta']]);
    }

    public function test_inactive_products_add_neither_brands_nor_counts(): void
    {
        $this->make('I-1', 'Artikel', ['brand' => 'Alfa']);
        $this->make('I-2', 'Artikel', ['brand' => 'Beta']);
        $this->make('I-3', 'Artikel', ['brand' => 'Beta']);
        $this->make('I-4', 'Artikel', ['brand' => 'Beta', 'is_active' => false]);
        $this->make('I-5', 'Artikel', ['brand' => 'Alfa', 'is_active' => false]);
        $this->make('I-6', 'Artikel', ['brand' => 'Alfa', 'is_active' => false]);
        $this->make('I-7', 'Artikel', ['brand' => 'Alfa', 'is_active' => false]);
        $this->make('I-8', 'Artikel', ['brand' => 'OnlyInactive', 'is_active' => false]);

        $this->brands()->assertOk()->assertExactJson(['brands' => ['Beta', 'Alfa']]);
    }

    public function test_brands_are_capped_at_a_thousand(): void
    {
        $rows = [];
        foreach (range(1, 1001) as $i) {
            $rows[] = ['cafca_id' => "C$i-1", 'reference' => "CAP-$i", 'name' => 'Artikel', 'brand' => sprintf('Brand %04d', $i), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            Product::insert($chunk);
        }

        $brands = $this->brands()->assertOk()->json('brands');

        $this->assertCount(1000, $brands);
        $this->assertSame('Brand 0001', $brands[0]);
        $this->assertNotContains('Brand 1001', $brands);
    }
}

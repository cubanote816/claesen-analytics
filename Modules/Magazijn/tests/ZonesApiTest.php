<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\Zone;
use Modules\Magazijn\Models\ZoneClaim;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * MAG-24 S2–S4: several people count at different moments. Zones (CAFCA warehouses + own ones), the soft claim
 * «Ik tel: <zone>» (expires after claim_minutes without activity), the zone filter of the list and «Mijn tellingen».
 */
class ZonesApiTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private const BASE = '/api/v1/magazijn';

    private User $jan;

    private User $eva;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->mirrorCafcaUsers();
        // A small, known world: the fixture products of the fake CAFCA are put aside
        Product::query()->update(['is_active' => false]);
        $this->jan = $this->officeUser(['name' => 'Jan', 'email' => 'jan@bertels.test']);
        $this->eva = $this->officeUser(['name' => 'Eva', 'email' => 'eva@bertels.test']);

        $this->make('M1-A', 'Magazijn 1');
        $this->make('M1-B', 'Magazijn 1');
        $this->make('M1-C', 'Magazijn 1');
        $this->make('VAN-A', 'Bestelwagen');
        // CAFCA says Magazijn 1 but has no position, and the app put it in the own zone Hal 3: it belongs to Hal 3
        $this->make('HAL-A', 'Magazijn 1', ['app_warehouse' => 'Hal 3', 'app_position' => 'R-1']);
        $this->make('OLD-A', 'Magazijn 1', ['is_active' => false]);
        Zone::create(['name' => 'Hal 3', 'description' => 'Achter', 'is_active' => true]);
        Zone::create(['name' => 'Hal 4', 'is_active' => true]);
        Zone::create(['name' => 'Oud', 'is_active' => false]);

        $this->at('2026-12-24 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function make(string $reference, ?string $warehouse, array $extra = []): Product
    {
        return Product::create($extra + [
            'cafca_id' => "$reference-1", 'reference' => $reference, 'name' => "Artikel $reference", 'unit' => 'st',
            'warehouse' => $warehouse, 'location' => $warehouse, 'cafca_position' => null, 'is_active' => true,
        ]);
    }

    private function zones(?User $as = null, string $query = ''): array
    {
        return $this->actingAs($as ?? $this->jan)->getJson(self::BASE.'/zones'.$query)->assertOk()->json('data');
    }

    private function zone(string $name, ?User $as = null, string $query = ''): array
    {
        return collect($this->zones($as, $query))->firstWhere('name', $name);
    }

    private function claim(string $name, ?User $as = null, array $body = [])
    {
        return $this->actingAs($as ?? $this->jan)->postJson(self::BASE.'/zones/'.rawurlencode($name).'/claim', $body);
    }

    private function release(string $name, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->jan)->deleteJson(self::BASE.'/zones/'.rawurlencode($name).'/claim');
    }

    private function countViaApi(string $reference, User $as): void
    {
        $product = $this->product($reference);
        $this->actingAs($as)->postJson(self::BASE."/products/{$product->id}/counts", [
            'quantity' => 3, 'expected_version' => $product->stock?->version ?? 0, 'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();
    }

    private function iso(string $time): string
    {
        return Carbon::parse($time, self::TZ)->setTimezone(config('app.timezone'))->toIso8601String();
    }

    // ---- access
    public function test_everything_needs_a_session_and_the_magazijn_access_rule(): void
    {
        $calls = [['GET', '/zones'], ['POST', '/zones/Hal 3/claim'], ['DELETE', '/zones/Hal 3/claim'], ['GET', '/my-counts']];
        foreach ($calls as [$method, $uri]) {
            $this->json($method, self::BASE.$uri)->assertUnauthorized();
        }

        $claesen = User::factory()->create(['is_active' => true, 'organization_id' => Organization::claesenId()]);
        $claesen->assignRole(Role::findOrCreate('admin', 'web'));
        foreach ($calls as [$method, $uri]) {
            $this->actingAs($claesen)->json($method, self::BASE.$uri)->assertForbidden();
        }
        $this->assertSame(0, ZoneClaim::count());
    }

    // ---- S4 list
    public function test_the_list_has_cafca_and_active_own_zones_with_totals_sorted_by_name(): void
    {
        $this->countViaApi('M1-A', $this->jan);

        $this->assertSame([
            ['name' => 'Bestelwagen', 'type' => 'cafca', 'total' => 1, 'counted' => 0, 'claim' => null, 'last_counted' => null],
            ['name' => 'Hal 3', 'type' => 'own', 'total' => 1, 'counted' => 0, 'claim' => null, 'last_counted' => null],
            ['name' => 'Hal 4', 'type' => 'own', 'total' => 0, 'counted' => 0, 'claim' => null, 'last_counted' => null],
            ['name' => 'Magazijn 1', 'type' => 'cafca', 'total' => 3, 'counted' => 1, 'claim' => null, 'last_counted' => ['at' => $this->iso('2026-12-24 10:00:00'), 'by' => 'Jan']],
        ], $this->zones());
    }

    public function test_a_product_belongs_to_the_zone_of_its_shown_warehouse_cafca_or_the_app_location(): void
    {
        $this->assertSame(1, $this->zone('Hal 3')['total']);
        $this->assertSame(3, $this->zone('Magazijn 1')['total'], 'the app location moved HAL-A out; the inactive product never counts');

        // CAFCA gets a position: CAFCA wins and the product is back in its CAFCA warehouse
        $this->product('HAL-A')->update(['cafca_position' => 'A-1']);
        $this->assertSame(0, $this->zone('Hal 3')['total']);
        $this->assertSame(4, $this->zone('Magazijn 1')['total']);
    }

    public function test_counted_uses_the_combined_last_count_and_counted_since(): void
    {
        $this->at('2026-12-20 09:00:00');
        $this->counted('M1-A', '1', $this->jan);
        $this->at('2026-12-24 09:00:00');
        $this->counted('M1-B', '1', $this->eva);

        $this->assertSame(2, $this->zone('Magazijn 1')['counted']);
        $this->assertSame(1, $this->zone('Magazijn 1', null, '?counted_since=2026-12-22')['counted']);
        $this->assertSame(0, $this->zone('Magazijn 1', null, '?counted_since=2026-12-25')['counted']);
        $this->assertSame(3, $this->zone('Magazijn 1', null, '?counted_since=2026-12-22')['total']);

        // the most recent count of the zone
        $this->assertSame(['at' => $this->iso('2026-12-24 09:00:00'), 'by' => 'Eva'], $this->zone('Magazijn 1')['last_counted']);

        $this->actingAs($this->jan)->getJson(self::BASE.'/zones?counted_since=24-12-2026')->assertUnprocessable()->assertJsonValidationErrors(['counted_since']);
    }

    public function test_a_zone_shows_the_claim_with_who_since_when_and_whether_it_is_mine(): void
    {
        $this->claim('Magazijn 1')->assertOk();

        $this->assertSame(['by' => 'Jan', 'since' => $this->iso('2026-12-24 10:00:00'), 'mine' => true], $this->zone('Magazijn 1')['claim']);
        $this->assertSame(['by' => 'Jan', 'since' => $this->iso('2026-12-24 10:00:00'), 'mine' => false], $this->zone('Magazijn 1', $this->eva)['claim']);
        $this->assertNull($this->zone('Hal 3')['claim']);
    }

    // ---- S2 warehouses + app location
    public function test_the_warehouses_endpoint_also_lists_the_active_own_zones_in_natural_order(): void
    {
        $this->make('W-10', 'Magazijn 10');
        $this->make('W-2', 'Magazijn 2');

        $this->actingAs($this->jan)->getJson(self::BASE.'/warehouses')->assertOk()
            ->assertExactJson(['warehouses' => ['Bestelwagen', 'Hal 3', 'Hal 4', 'Magazijn 1', 'Magazijn 2', 'Magazijn 10']]);
    }

    public function test_an_app_location_accepts_an_active_own_zone_and_refuses_an_inactive_one(): void
    {
        $free = $this->make('FREE-1', 'Magazijn 1');
        $url = self::BASE."/products/{$free->id}/location";

        $this->actingAs($this->jan)->putJson($url, ['warehouse' => 'Hal 4', 'position' => 'B-2'])
            ->assertOk()->assertJsonPath('warehouse', 'Hal 4')->assertJsonPath('location_source', 'app');
        $this->assertSame(1, $this->zone('Hal 4')['total'], 'the product is now counted in the own zone');

        $this->putJson($url, ['warehouse' => 'Oud', 'position' => 'B-2'])->assertUnprocessable()->assertJsonValidationErrors(['warehouse']);
        $this->putJson($url, ['warehouse' => 'Niet bestaand', 'position' => 'B-2'])->assertUnprocessable();
    }

    // ---- S3/S4 claims
    public function test_claiming_a_free_zone_answers_200_with_my_claim(): void
    {
        $this->claim('Magazijn 1')->assertOk()->assertExactJson(['claim' => ['by' => 'Jan', 'since' => $this->iso('2026-12-24 10:00:00'), 'mine' => true]]);
        $this->assertSame(1, ZoneClaim::count());
    }

    public function test_the_zone_is_found_whatever_the_case_and_an_own_zone_can_be_claimed(): void
    {
        $this->claim('magazijn 1')->assertOk();
        $this->claim('HAL 3')->assertOk();

        $this->assertSame(['Hal 3', 'Magazijn 1'], ZoneClaim::orderBy('zone_name')->pluck('zone_name')->all(), 'stored with the real name');
    }

    public function test_an_unknown_or_inactive_zone_is_404_and_stores_nothing(): void
    {
        $this->claim('Bestaat niet')->assertNotFound();
        $this->claim('Oud')->assertNotFound();
        $this->release('Bestaat niet')->assertNotFound();

        $this->assertSame(0, ZoneClaim::count());
    }

    public function test_a_zone_held_by_someone_else_is_409_with_who_and_since_and_the_claim_stays(): void
    {
        $this->claim('Magazijn 1')->assertOk();
        $this->at('2026-12-24 10:10:00');

        $this->claim('Magazijn 1', $this->eva)->assertStatus(409)
            ->assertExactJson(['error' => 'zone_claimed', 'claim' => ['by' => 'Jan', 'since' => $this->iso('2026-12-24 10:00:00')]]);
        $this->assertSame(['by' => 'Jan', 'since' => $this->iso('2026-12-24 10:00:00'), 'mine' => false], $this->zone('Magazijn 1', $this->eva)['claim']);
        $this->assertSame(1, ZoneClaim::count());
    }

    public function test_force_takes_the_zone_over(): void
    {
        $this->claim('Magazijn 1')->assertOk();
        $this->at('2026-12-24 10:10:00');

        $this->claim('Magazijn 1', $this->eva, ['force' => true])->assertOk()
            ->assertExactJson(['claim' => ['by' => 'Eva', 'since' => $this->iso('2026-12-24 10:10:00'), 'mine' => true]]);
        $this->assertSame(['by' => 'Eva', 'since' => $this->iso('2026-12-24 10:10:00'), 'mine' => false], $this->zone('Magazijn 1')['claim']);
        $this->assertSame(1, ZoneClaim::count());
    }

    public function test_force_must_be_a_boolean(): void
    {
        $this->claim('Magazijn 1', null, ['force' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors(['force']);
        $this->assertSame(0, ZoneClaim::count());
    }

    public function test_claiming_again_as_the_holder_keeps_the_since_and_restarts_the_expiry(): void
    {
        $this->claim('Magazijn 1')->assertOk();
        $this->at('2026-12-24 10:20:00');

        $this->claim('Magazijn 1')->assertOk()->assertJsonPath('claim.since', $this->iso('2026-12-24 10:00:00'));
        $this->at('2026-12-24 10:49:00'); // 49 min after the first claim, 29 after the second
        $this->assertNotNull($this->zone('Magazijn 1')['claim']);
    }

    public function test_a_claim_expires_claim_minutes_after_its_last_activity_and_anybody_can_then_take_the_zone(): void
    {
        $this->claim('Magazijn 1')->assertOk();

        $this->at('2026-12-24 10:29:59');
        $this->assertNotNull($this->zone('Magazijn 1', $this->eva)['claim']);
        $this->claim('Magazijn 1', $this->eva)->assertStatus(409);

        $this->at('2026-12-24 10:30:00');
        $this->assertNull($this->zone('Magazijn 1', $this->eva)['claim']);
        $this->claim('Magazijn 1', $this->eva)->assertOk()->assertJsonPath('claim.by', 'Eva')->assertJsonPath('claim.since', $this->iso('2026-12-24 10:30:00'));
        $this->assertSame(1, ZoneClaim::count());
    }

    public function test_the_expiry_follows_the_configured_minutes(): void
    {
        $this->assertSame(30, config('magazijn.zones.claim_minutes'));
        config(['magazijn.zones.claim_minutes' => 5]);
        $this->claim('Magazijn 1')->assertOk();

        $this->at('2026-12-24 10:04:59');
        $this->assertNotNull($this->zone('Magazijn 1')['claim']);
        $this->at('2026-12-24 10:05:00');
        $this->assertNull($this->zone('Magazijn 1')['claim']);
    }

    public function test_a_count_by_the_holder_in_the_zone_refreshes_the_claim(): void
    {
        $this->claim('Magazijn 1')->assertOk();

        $this->at('2026-12-24 10:20:00');
        $this->countViaApi('M1-A', $this->jan);

        $this->at('2026-12-24 10:49:00'); // 49 min after the claim, 29 after the count
        $this->assertSame(['by' => 'Jan', 'since' => $this->iso('2026-12-24 10:00:00'), 'mine' => true], $this->zone('Magazijn 1')['claim']);
        $this->at('2026-12-24 10:50:00');
        $this->assertNull($this->zone('Magazijn 1')['claim']);
    }

    public function test_a_count_by_somebody_else_or_in_another_zone_does_not_refresh_the_claim(): void
    {
        $this->claim('Magazijn 1')->assertOk();

        $this->at('2026-12-24 10:20:00');
        $this->countViaApi('M1-A', $this->eva);
        $this->countViaApi('VAN-A', $this->jan);
        $this->countViaApi('HAL-A', $this->jan);

        $this->at('2026-12-24 10:30:00');
        $this->assertNull($this->zone('Magazijn 1')['claim']);
    }

    public function test_a_count_of_a_product_in_an_own_zone_refreshes_the_claim_of_that_zone(): void
    {
        $this->claim('Hal 3')->assertOk();

        $this->at('2026-12-24 10:25:00');
        $this->countViaApi('HAL-A', $this->jan);

        $this->at('2026-12-24 10:50:00');
        $this->assertNotNull($this->zone('Hal 3')['claim']);
    }

    public function test_a_count_of_the_holder_in_a_zone_nobody_claimed_creates_no_claim(): void
    {
        $this->countViaApi('M1-A', $this->jan);

        $this->assertSame(0, ZoneClaim::count());
    }

    public function test_the_holder_releases_the_zone_with_204(): void
    {
        $this->claim('Magazijn 1')->assertOk();

        $this->release('Magazijn 1')->assertNoContent();
        $this->assertNull($this->zone('Magazijn 1')['claim']);
        $this->assertSame(0, ZoneClaim::count());
    }

    public function test_somebody_else_cannot_release_it_403_and_the_claim_stays(): void
    {
        $this->claim('Magazijn 1')->assertOk();

        $this->release('Magazijn 1', $this->eva)->assertForbidden();
        $this->assertSame(['by' => 'Jan', 'since' => $this->iso('2026-12-24 10:00:00'), 'mine' => false], $this->zone('Magazijn 1', $this->eva)['claim']);
    }

    public function test_releasing_a_zone_without_a_claim_or_with_an_expired_one_is_204(): void
    {
        $this->release('Magazijn 1', $this->eva)->assertNoContent();

        $this->claim('Magazijn 1')->assertOk();
        $this->at('2026-12-24 10:45:00');
        $this->release('Magazijn 1', $this->eva)->assertNoContent();
        $this->assertSame(0, ZoneClaim::count());
    }

    public function test_two_guests_are_different_holders(): void
    {
        config(['magazijn.guest.enabled' => true]);
        $spa = fn () => $this->withHeaders(['Origin' => 'http://localhost']);

        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 1])->assertOk();
        $spa()->postJson(self::BASE.'/zones/Magazijn%201/claim')->assertOk()
            ->assertJsonPath('claim.by', 'Guest (HG)')->assertJsonPath('claim.mine', true);
        $spa()->postJson(self::BASE.'/guest/logout')->assertNoContent();

        // another guest, same technical account
        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 6])->assertOk();
        $spa()->postJson(self::BASE.'/zones/Magazijn%201/claim')->assertStatus(409)->assertJsonPath('claim.by', 'Guest (HG)');
        $this->assertFalse($spa()->getJson(self::BASE.'/zones')->json('data.3.claim.mine'));
        $spa()->deleteJson(self::BASE.'/zones/Magazijn%201/claim')->assertForbidden();

        // a guest count refreshes the claim of THAT guest only
        $spa()->postJson(self::BASE.'/zones/Hal%203/claim')->assertOk();
        $this->at('2026-12-24 10:25:00');
        $product = $this->product('HAL-A');
        $spa()->postJson(self::BASE."/products/{$product->id}/counts", ['quantity' => 2, 'expected_version' => 0, 'client_uuid' => (string) Str::uuid()])->assertCreated();
        $this->at('2026-12-24 10:50:00');
        $this->assertTrue($spa()->getJson(self::BASE.'/zones')->json('data.1.claim.mine'));
        $this->assertSame(2, ZoneClaim::count());
    }

    // ---- products?zone
    public function test_the_product_list_filters_by_zone_with_the_other_filters_and_counted_since(): void
    {
        $this->at('2026-12-20 09:00:00');
        $this->counted('M1-A', '1', $this->jan);
        $this->at('2026-12-24 09:00:00');
        $this->counted('M1-B', '1', $this->jan);
        $refs = fn (string $query) => collect($this->actingAs($this->jan)->getJson(self::BASE.'/products'.$query)->assertOk()->json('data'))->pluck('reference')->sort()->values()->all();

        $this->assertSame(['M1-A', 'M1-B', 'M1-C'], $refs('?zone='.rawurlencode('Magazijn 1')));
        $this->assertSame(['HAL-A'], $refs('?zone='.rawurlencode('Hal 3')));
        $this->assertSame(['M1-C'], $refs('?zone='.rawurlencode('Magazijn 1').'&filter=pending'));
        $this->assertSame(['M1-A', 'M1-C'], $refs('?zone='.rawurlencode('Magazijn 1').'&filter=pending&counted_since=2026-12-22'));
        $this->assertSame(['M1-B'], $refs('?zone='.rawurlencode('Magazijn 1').'&filter=counted&counted_since=2026-12-22'));
        $this->assertSame(['M1-C'], $refs('?zone='.rawurlencode('magazijn 1').'&search=m1-c'), 'case does not matter');
        $this->assertSame([], $refs('?zone=Bestaat+niet'));
        $this->assertSame(['HAL-A', 'M1-A', 'M1-B', 'M1-C', 'VAN-A'], $refs(''), 'no zone = every active product, as before');
    }

    /** MAG-25 S7: «Bekijken» in the app reads a zone without taking it, so the list needs no claim of anybody. */
    public function test_the_product_list_of_a_zone_needs_no_claim_and_creates_none(): void
    {
        $this->assertSame(0, ZoneClaim::count());
        $this->actingAs($this->jan)->getJson(self::BASE.'/products?zone='.rawurlencode('Magazijn 1'))->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(0, ZoneClaim::count());

        // another person holds it: still readable, and the holder stays
        $this->claim('Magazijn 1', $this->eva)->assertOk();
        $this->actingAs($this->jan)->getJson(self::BASE.'/products?zone='.rawurlencode('Magazijn 1'))->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(1, ZoneClaim::count());
        $this->assertSame($this->eva->id, ZoneClaim::sole()->user_id);
    }

    // ---- my-counts
    public function test_my_counts_lists_my_counts_of_today_newest_first_with_the_product(): void
    {
        $this->at('2026-12-24 08:00:00');
        $this->counted('M1-A', '4', $this->jan);
        $this->at('2026-12-24 09:30:00');
        $this->counted('VAN-A', '2.5', $this->jan);
        $this->counted('M1-B', '9', $this->eva);
        $this->at('2026-12-23 23:00:00');
        $this->counted('M1-C', '1', $this->jan);
        $this->at('2026-12-24 11:00:00');

        $m1a = $this->product('M1-A');
        $this->actingAs($this->jan)->getJson(self::BASE.'/my-counts')->assertOk()->assertExactJson(['data' => [
            ['product' => ['id' => $this->product('VAN-A')->id, 'reference' => 'VAN-A', 'name' => 'Artikel VAN-A', 'unit' => 'st'], 'quantity' => 2.5, 'counted_at' => $this->iso('2026-12-24 09:30:00')],
            ['product' => ['id' => $m1a->id, 'reference' => 'M1-A', 'name' => 'Artikel M1-A', 'unit' => 'st'], 'quantity' => 4.0, 'counted_at' => $this->iso('2026-12-24 08:00:00')],
        ]]);
        $this->actingAs($this->eva)->getJson(self::BASE.'/my-counts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.product.reference', 'M1-B');
    }

    public function test_my_counts_takes_a_date_in_the_warehouse_day_and_validates_it(): void
    {
        $this->at('2026-12-23 23:30:00'); // 23:30 in Brussels
        $this->counted('M1-C', '1', $this->jan);
        $this->at('2026-12-24 00:10:00'); // after midnight in Brussels
        $this->counted('M1-A', '1', $this->jan);

        $this->actingAs($this->jan)->getJson(self::BASE.'/my-counts?date=2026-12-23')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.product.reference', 'M1-C');
        $this->getJson(self::BASE.'/my-counts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.product.reference', 'M1-A');
        $this->getJson(self::BASE.'/my-counts?date=2026-12-22')->assertOk()->assertExactJson(['data' => []]);
        $this->getJson(self::BASE.'/my-counts?date=23-12-2026')->assertUnprocessable()->assertJsonValidationErrors(['date']);
    }

    public function test_my_counts_of_a_guest_are_the_counts_of_the_chosen_cafca_user(): void
    {
        config(['magazijn.guest.enabled' => true]);
        $spa = fn () => $this->withHeaders(['Origin' => 'http://localhost']);
        $count = fn (string $reference) => $spa()->postJson(self::BASE."/products/{$this->product($reference)->id}/counts", ['quantity' => 1, 'expected_version' => 0, 'client_uuid' => (string) Str::uuid()])->assertCreated();

        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 1])->assertOk();
        $count('M1-A');
        $spa()->postJson(self::BASE.'/guest/logout')->assertNoContent();
        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 6])->assertOk();
        $count('M1-B');

        $spa()->getJson(self::BASE.'/my-counts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.product.reference', 'M1-B');
        $spa()->postJson(self::BASE.'/guest/logout')->assertNoContent();
        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 1])->assertOk();
        $spa()->getJson(self::BASE.'/my-counts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.product.reference', 'M1-A');
        $this->assertSame(2, StockCount::count());
    }

    // ---- nothing reaches CAFCA
    public function test_zones_and_claims_never_write_to_cafca(): void
    {
        $before = $this->snapshot();
        $this->claim('Magazijn 1')->assertOk();
        $this->countViaApi('M1-A', $this->jan);
        $this->release('Magazijn 1')->assertNoContent();
        $this->zones();

        $this->assertSame($before, $this->snapshot());
    }
}

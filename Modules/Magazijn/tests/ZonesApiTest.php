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
use Modules\Magazijn\Models\ZonePresence;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * MAG-24 S2–S4: several people count at different moments. Zones (CAFCA warehouses + own ones), the soft claim
 * «Ik tel: <zone>» (expires after presence_minutes without activity), the zone filter of the list and «Mijn tellingen».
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

    private function enter(string $name, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->jan)->postJson(self::BASE.'/zones/'.rawurlencode($name).'/presence');
    }

    private function leave(string $name, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->jan)->deleteJson(self::BASE.'/zones/'.rawurlencode($name).'/presence');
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
        $calls = [['GET', '/zones'], ['POST', '/zones/Hal 3/presence'], ['DELETE', '/zones/Hal 3/presence'], ['POST', '/zones/Hal 3/claim'], ['DELETE', '/zones/Hal 3/claim'], ['GET', '/my-counts']];
        foreach ($calls as [$method, $uri]) {
            $this->json($method, self::BASE.$uri)->assertUnauthorized();
        }

        $claesen = User::factory()->create(['is_active' => true, 'organization_id' => Organization::claesenId()]);
        $claesen->assignRole(Role::findOrCreate('admin', 'web'));
        foreach ($calls as [$method, $uri]) {
            $this->actingAs($claesen)->json($method, self::BASE.$uri)->assertForbidden();
        }
        $this->assertSame(0, ZonePresence::count());
    }

    // ---- S4 list
    public function test_the_list_has_cafca_and_active_own_zones_with_totals_sorted_by_name(): void
    {
        $this->countViaApi('M1-A', $this->jan);

        $this->assertSame([
            ['name' => 'Bestelwagen', 'type' => 'cafca', 'total' => 1, 'counted' => 0, 'present' => [], 'last_counted' => null],
            ['name' => 'Hal 3', 'type' => 'own', 'total' => 1, 'counted' => 0, 'present' => [], 'last_counted' => null],
            ['name' => 'Hal 4', 'type' => 'own', 'total' => 0, 'counted' => 0, 'present' => [], 'last_counted' => null],
            ['name' => 'Magazijn 1', 'type' => 'cafca', 'total' => 3, 'counted' => 1, 'present' => [], 'last_counted' => ['at' => $this->iso('2026-12-24 10:00:00'), 'by' => 'Jan']],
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

        // MAG-26 S5: «last counted» follows the date: only counts on/after it; null when there is none since
        $this->assertNull($this->zone('Magazijn 1', null, '?counted_since=2026-12-25')['last_counted']);
        $this->assertSame(['at' => $this->iso('2026-12-24 09:00:00'), 'by' => 'Eva'], $this->zone('Magazijn 1', null, '?counted_since=2026-12-22')['last_counted']);

        $this->actingAs($this->jan)->getJson(self::BASE.'/zones?counted_since=24-12-2026')->assertUnprocessable()->assertJsonValidationErrors(['counted_since']);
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

    // ---- MAG-26 S3/S4 presence (replaces the MAG-24 claim tests that pinned 409 / force / one holder per zone)
    public function test_entering_a_zone_answers_200_with_the_people_present_and_marks_me(): void
    {
        $this->enter('Magazijn 1')->assertOk()->assertExactJson(['present' => [
            ['by' => 'Jan', 'since' => $this->iso('2026-12-24 10:00:00'), 'last_active' => $this->iso('2026-12-24 10:00:00'), 'mine' => true],
        ]]);
        $this->assertSame(1, ZonePresence::count());
    }

    public function test_several_people_are_present_in_one_zone_at_once_and_nothing_is_refused(): void
    {
        $this->enter('Magazijn 1')->assertOk();
        $this->at('2026-12-24 10:05:00');
        $this->enter('Magazijn 1', $this->eva)->assertOk()->assertJsonCount(2, 'present');

        $this->assertSame(2, ZonePresence::count());
        // newest activity first, `mine` is relative to the viewer
        $this->assertSame([['Eva', true], ['Jan', false]], collect($this->zone('Magazijn 1', $this->eva)['present'])->map(fn ($p) => [$p['by'], $p['mine']])->all());
        $this->assertSame([['Eva', false], ['Jan', true]], collect($this->zone('Magazijn 1', $this->jan)['present'])->map(fn ($p) => [$p['by'], $p['mine']])->all());
        $this->assertSame([], $this->zone('Hal 3')['present']);
    }

    public function test_the_zone_is_found_whatever_the_case_and_an_own_zone_can_be_entered(): void
    {
        $this->enter('magazijn 1')->assertOk();
        $this->enter('HAL 3')->assertOk();

        $this->assertSame(['Hal 3', 'Magazijn 1'], ZonePresence::orderBy('zone_name')->pluck('zone_name')->all(), 'stored with the real name');
    }

    public function test_an_unknown_or_inactive_zone_is_404_and_stores_nothing(): void
    {
        $this->enter('Bestaat niet')->assertNotFound();
        $this->enter('Oud')->assertNotFound();
        $this->leave('Bestaat niet')->assertNotFound();

        $this->assertSame(0, ZonePresence::count());
    }

    public function test_entering_again_keeps_the_since_and_refreshes_the_last_activity(): void
    {
        $this->enter('Magazijn 1')->assertOk();
        $this->at('2026-12-24 10:10:00');

        $this->enter('Magazijn 1')->assertOk()->assertExactJson(['present' => [
            ['by' => 'Jan', 'since' => $this->iso('2026-12-24 10:00:00'), 'last_active' => $this->iso('2026-12-24 10:10:00'), 'mine' => true],
        ]]);
        $this->at('2026-12-24 10:24:00'); // 24 min after the first mark, 14 after the second
        $this->assertCount(1, $this->zone('Magazijn 1')['present']);
        $this->assertSame(1, ZonePresence::count());
    }

    public function test_a_presence_expires_presence_minutes_after_its_last_activity_and_coming_back_restarts_since(): void
    {
        $this->assertSame(15, config('magazijn.zones.presence_minutes'));
        $this->enter('Magazijn 1')->assertOk();

        $this->at('2026-12-24 10:14:59');
        $this->assertCount(1, $this->zone('Magazijn 1', $this->eva)['present']);
        $this->at('2026-12-24 10:15:00');
        $this->assertSame([], $this->zone('Magazijn 1', $this->eva)['present']);

        $this->enter('Magazijn 1')->assertOk()->assertJsonPath('present.0.since', $this->iso('2026-12-24 10:15:00'));
        $this->assertSame(1, ZonePresence::count());
    }

    public function test_the_expiry_follows_the_configured_minutes(): void
    {
        config(['magazijn.zones.presence_minutes' => 5]);
        $this->enter('Magazijn 1')->assertOk();

        $this->at('2026-12-24 10:04:59');
        $this->assertCount(1, $this->zone('Magazijn 1')['present']);
        $this->at('2026-12-24 10:05:00');
        $this->assertSame([], $this->zone('Magazijn 1')['present']);
    }

    public function test_a_count_by_a_person_present_in_the_zone_refreshes_only_their_presence(): void
    {
        $this->enter('Magazijn 1')->assertOk();
        $this->enter('Magazijn 1', $this->eva)->assertOk();

        $this->at('2026-12-24 10:10:00');
        $this->countViaApi('M1-A', $this->jan);

        $this->at('2026-12-24 10:20:00'); // Jan: 10 min after his count; Eva: 20 min after hers
        $this->assertSame([['Jan', true]], collect($this->zone('Magazijn 1')['present'])->map(fn ($p) => [$p['by'], $p['mine']])->all());
        $this->assertSame($this->iso('2026-12-24 10:10:00'), $this->zone('Magazijn 1')['present'][0]['last_active']);
    }

    public function test_a_count_in_another_zone_or_by_somebody_not_present_refreshes_nothing_and_creates_no_presence(): void
    {
        $this->enter('Magazijn 1')->assertOk();

        $this->at('2026-12-24 10:10:00');
        $this->countViaApi('M1-A', $this->eva);
        $this->countViaApi('VAN-A', $this->jan);
        $this->countViaApi('HAL-A', $this->jan);

        $this->at('2026-12-24 10:15:00');
        $this->assertSame([], $this->zone('Magazijn 1')['present']);
        $this->assertSame(1, ZonePresence::count(), 'a count never marks presence by itself');
    }

    public function test_a_count_of_a_product_in_an_own_zone_refreshes_the_presence_of_that_zone(): void
    {
        $this->enter('Hal 3')->assertOk();

        $this->at('2026-12-24 10:12:00');
        $this->countViaApi('HAL-A', $this->jan);

        $this->at('2026-12-24 10:25:00');
        $this->assertCount(1, $this->zone('Hal 3')['present']);
    }

    public function test_leaving_removes_only_my_presence_with_204(): void
    {
        $this->enter('Magazijn 1')->assertOk();
        $this->enter('Magazijn 1', $this->eva)->assertOk();
        $this->enter('Hal 3')->assertOk();

        $this->leave('Magazijn 1')->assertNoContent();

        $this->assertSame(['Eva'], collect($this->zone('Magazijn 1')['present'])->pluck('by')->all());
        $this->assertCount(1, $this->zone('Hal 3')['present'], 'my presence in another zone stays');
        $this->assertSame(2, ZonePresence::count());
    }

    public function test_leaving_without_a_presence_or_with_an_expired_one_is_204_and_never_403(): void
    {
        $this->leave('Magazijn 1', $this->eva)->assertNoContent();

        $this->enter('Magazijn 1')->assertOk();
        $this->leave('Magazijn 1', $this->eva)->assertNoContent();
        $this->assertSame(1, ZonePresence::count(), 'somebody else leaving does not touch mine');
    }

    public function test_two_guests_are_two_different_people(): void
    {
        config(['magazijn.guest.enabled' => true]);
        $spa = fn () => $this->withHeaders(['Origin' => 'http://localhost']);

        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 1])->assertOk();
        $spa()->postJson(self::BASE.'/zones/Magazijn%201/presence')->assertOk()
            ->assertJsonPath('present.0.by', 'Guest (HG)')->assertJsonPath('present.0.mine', true);
        $spa()->postJson(self::BASE.'/guest/logout')->assertNoContent();

        // another guest, same technical account: not refused, a second person
        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 6])->assertOk();
        $spa()->postJson(self::BASE.'/zones/Magazijn%201/presence')->assertOk()->assertJsonCount(2, 'present');
        $this->assertSame([true, false], collect($spa()->getJson(self::BASE.'/zones')->json('data.3.present'))->pluck('mine')->all());

        // a guest count refreshes the presence of THAT guest only
        $spa()->postJson(self::BASE.'/zones/Hal%203/presence')->assertOk();
        $this->at('2026-12-24 10:10:00');
        $product = $this->product('HAL-A');
        $spa()->postJson(self::BASE."/products/{$product->id}/counts", ['quantity' => 2, 'expected_version' => 0, 'client_uuid' => (string) Str::uuid()])->assertCreated();
        $this->at('2026-12-24 10:20:00');
        $this->assertTrue($spa()->getJson(self::BASE.'/zones')->json('data.1.present.0.mine'));

        // leaving removes only this guest
        $spa()->deleteJson(self::BASE.'/zones/Magazijn%201/presence')->assertNoContent();
        $this->assertSame(1, ZonePresence::where('zone_name', 'Magazijn 1')->count());
    }

    // ---- MAG-26 S4 deprecated claim routes = presence aliases
    public function test_the_old_claim_routes_behave_like_presence_and_never_answer_409(): void
    {
        $this->claim('Magazijn 1')->assertOk()->assertExactJson(['claim' => [
            'by' => 'Jan', 'since' => $this->iso('2026-12-24 10:00:00'), 'last_active' => $this->iso('2026-12-24 10:00:00'), 'mine' => true,
        ]]);
        $this->at('2026-12-24 10:05:00');
        $this->claim('Magazijn 1', $this->eva)->assertOk()->assertJsonPath('claim.by', 'Eva');
        $this->claim('Magazijn 1', $this->eva, ['force' => true])->assertOk();
        $this->claim('Magazijn 1', null, ['force' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors(['force']);

        $this->assertSame(2, ZonePresence::count());
        $this->assertSame(['Eva', 'Jan'], collect($this->zone('Magazijn 1')['present'])->pluck('by')->sort()->values()->all());
        $this->claim('Bestaat niet')->assertNotFound();

        $this->release('Magazijn 1', $this->eva)->assertNoContent();
        $this->release('Magazijn 1', $this->eva)->assertNoContent();
        $this->assertSame(['Jan'], collect($this->zone('Magazijn 1')['present'])->pluck('by')->all());
        $this->assertSame(0, ZoneClaim::count(), 'the old claim table is no longer written');
    }

    public function test_old_claim_rows_are_ignored_and_block_nothing(): void
    {
        ZoneClaim::create(['zone_name' => 'Magazijn 1', 'holder_key' => 'user:'.$this->eva->id, 'user_id' => $this->eva->id, 'claimed_at' => now(), 'last_activity_at' => now()]);

        $this->assertSame([], $this->zone('Magazijn 1')['present']);
        $this->enter('Magazijn 1')->assertOk()->assertJsonCount(1, 'present');
        $this->claim('Magazijn 1')->assertOk();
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

    /** MAG-25 S7 / MAG-26: «Bekijken» in the app reads a zone without being present, so the list marks nobody. */
    public function test_the_product_list_of_a_zone_marks_nobody_present(): void
    {
        $this->actingAs($this->jan)->getJson(self::BASE.'/products?zone='.rawurlencode('Magazijn 1'))->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(0, ZonePresence::count());

        $this->enter('Magazijn 1', $this->eva)->assertOk();
        $this->actingAs($this->jan)->getJson(self::BASE.'/products?zone='.rawurlencode('Magazijn 1'))->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(1, ZonePresence::count());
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
    public function test_zones_and_presence_never_write_to_cafca(): void
    {
        $before = $this->snapshot();
        $this->enter('Magazijn 1')->assertOk();
        $this->countViaApi('M1-A', $this->jan);
        $this->leave('Magazijn 1')->assertNoContent();
        $this->zones();

        $this->assertSame($before, $this->snapshot());
    }
}

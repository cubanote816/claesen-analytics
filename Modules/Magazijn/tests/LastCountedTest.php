<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\CafcaWrite;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\CafcaWriteBack;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Services\ProductMirror;
use Modules\Magazijn\Services\StockCounter;
use Tests\TestCase;

/**
 * MAG-23 S3, S4, S6: «laatst geteld» is the most recent of our last count (app, panel, guest) and the last CAFCA
 * stock-take (source 11), with its origin; the last movement is the last stock_history row of any type.
 * The fake CAFCA has the stock-take of ARM-LED-400 by HG on 2026-12-01 09:00 (row 100) and a movement of
 * KAB-EXVB-4X16 on 2026-12-02 10:00 (row 120, source 1).
 */
class LastCountedTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private const BASE = '/api/v1/magazijn';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['magazijn.history.enabled' => true]); // MAG-23: the history read is off by default
        $this->bootMagazijnPanel();
        $this->user = $this->officeUser(['name' => 'Jan']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** The payload of one product through the list endpoint. @return array<string, mixed> */
    private function payload(string $reference): array
    {
        $rows = $this->actingAs($this->user)->getJson(self::BASE.'/products?search='.urlencode($reference))->assertOk()->json('data');

        return collect($rows)->firstWhere('reference', $reference);
    }

    private function countAt(string $reference, string $time, ?User $by = null): void
    {
        $this->at($time);
        $this->counted($reference, '3', $by ?? $this->user);
    }

    public function test_a_cafca_count_newer_than_ours_is_the_last_count_with_the_cafca_login(): void
    {
        $this->countAt('ARM-LED-400', '2026-11-30 10:00:00');

        $this->assertSame(['at' => '2026-12-01T09:00:00+01:00', 'by' => 'HG', 'source' => 'cafca', 'mine' => false], $this->payload('ARM-LED-400')['last_counted']);
    }

    public function test_our_count_newer_than_the_cafca_one_is_the_last_count_with_the_user_name(): void
    {
        $this->countAt('ARM-LED-400', '2026-12-10 10:00:00');

        $this->assertSame(['at' => '2026-12-10T10:00:00+01:00', 'by' => 'Jan', 'source' => 'app', 'mine' => true], $this->payload('ARM-LED-400')['last_counted']);
    }

    public function test_a_product_only_in_our_base_counts_from_here_and_an_untouched_one_has_nothing(): void
    {
        $new = Product::create(['cafca_id' => 'NEW-1', 'reference' => 'NEW-1', 'name' => 'Nieuw', 'is_active' => true]);
        $this->at('2026-12-12 08:30:00');
        app(StockCounter::class)->record($new, $this->user, '4', 0, (string) Str::uuid());

        $this->assertSame(['at' => '2026-12-12T08:30:00+01:00', 'by' => 'Jan', 'source' => 'app', 'mine' => true], $this->payload('NEW-1')['last_counted']);
        $untouched = $this->payload('KAB-XVB-3G25');
        $this->assertNull($untouched['last_counted']);
        $this->assertNull($untouched['last_movement_at']);
    }

    // S3: "no double origin"
    public function test_the_cafca_row_our_own_write_back_made_is_the_app_count_and_not_a_cafca_count(): void
    {
        $this->switchOn();
        $writer = $this->writer();
        $this->at('2026-12-24 09:00:00');
        $product = $this->counted('ARM-LED-400', '8', $writer);
        $this->at('2026-12-24 10:05:00');
        $this->actingAs($writer);
        $this->assertSame('sent', app(CafcaWriteBack::class)->send($product, $writer)->status);
        $this->assertSame(121, (int) CafcaWrite::sole()->cafca_history_id);

        app(ProductMirror::class)->sync();

        $last = $this->payload('ARM-LED-400');
        $this->assertSame(['at' => '2026-12-24T09:00:00+01:00', 'by' => 'Lien Smet', 'source' => 'app', 'mine' => false], $last['last_counted']);
        $this->assertSame('2026-12-24T10:05:00+01:00', $last['last_movement_at'], 'the write is still a movement of the article');
    }

    // S3 + MAG-12: a guest count carries "Gast van X"
    public function test_a_guest_count_shows_the_guest_label(): void
    {
        $this->mirrorCafcaUsers();
        $guest = app(GuestMode::class)->account();
        $this->at('2026-12-15 11:00:00');
        $product = $this->product('KAB-XVB-3G25');
        StockLevel::create(['product_id' => $product->id, 'quantity' => 2, 'version' => 1, 'counted_by' => $guest->id, 'counted_at' => now()]);
        StockCount::create(['product_id' => $product->id, 'user_id' => $guest->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => 2, 'guest_cafca_user_id' => 6, 'guest_cafca_login' => 'JP']);

        $last = $this->payload('KAB-XVB-3G25')['last_counted'];

        $this->assertSame(['at' => '2026-12-15T11:00:00+01:00', 'by' => __('magazijn.guest.label', ['name' => 'Jan Peeters', 'login' => 'JP']), 'source' => 'app', 'mine' => false], $last);
    }

    // MAG-24 S6b: `mine` = the last count is an app count made by the current user (a guest: by the same chosen CAFCA user)
    public function test_mine_is_true_for_my_own_count_and_false_for_another_users(): void
    {
        $this->countAt('ARM-LED-400', '2026-12-10 10:00:00');
        $eva = $this->officeUser(['name' => 'Eva', 'email' => 'eva@bertels.test']);

        $this->assertTrue($this->payload('ARM-LED-400')['last_counted']['mine']);
        $this->actingAs($eva);
        $other = collect($this->getJson(self::BASE.'/products?search=ARM-LED-400')->assertOk()->json('data'))->firstWhere('reference', 'ARM-LED-400');
        $this->assertSame(['at' => '2026-12-10T10:00:00+01:00', 'by' => 'Jan', 'source' => 'app', 'mine' => false], $other['last_counted']);
    }

    public function test_mine_is_never_true_for_a_cafca_count(): void
    {
        $this->assertSame('cafca', $this->payload('ARM-LED-400')['last_counted']['source']);
        $this->assertFalse($this->payload('ARM-LED-400')['last_counted']['mine']);
    }

    public function test_mine_follows_the_chosen_cafca_user_of_a_guest_session_not_the_label_text(): void
    {
        $this->mirrorCafcaUsers();
        config(['magazijn.guest.enabled' => true]);
        $spa = fn () => $this->withHeaders(['Origin' => 'http://localhost']);
        $product = $this->product('KAB-XVB-3G25');
        $mine = fn () => collect($spa()->getJson(self::BASE.'/products?search=KAB-XVB-3G25')->assertOk()->json('data'))->firstWhere('reference', 'KAB-XVB-3G25')['last_counted']['mine'];

        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 1])->assertOk();
        $spa()->postJson(self::BASE."/products/{$product->id}/counts", ['quantity' => 2, 'expected_version' => 0, 'client_uuid' => (string) Str::uuid()])->assertCreated();
        $this->assertTrue($mine(), 'the same guest');

        $spa()->postJson(self::BASE.'/guest/logout')->assertNoContent();
        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 6])->assertOk();
        $this->assertFalse($mine(), 'another guest');

        $spa()->postJson(self::BASE.'/guest/logout')->assertNoContent();
        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 1])->assertOk();
        $this->assertTrue($mine(), 'the first guest again');
    }

    public function test_a_guest_does_not_own_the_count_of_a_user(): void
    {
        $this->mirrorCafcaUsers();
        config(['magazijn.guest.enabled' => true]);
        $this->countAt('ARM-LED-400', '2026-12-10 10:00:00');
        $spa = fn () => $this->withHeaders(['Origin' => 'http://localhost']);

        $spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 1])->assertOk();
        $row = collect($spa()->getJson(self::BASE.'/products?search=ARM-LED-400')->assertOk()->json('data'))->firstWhere('reference', 'ARM-LED-400');
        $this->assertSame('app', $row['last_counted']['source']);
        $this->assertFalse($row['last_counted']['mine']);
    }

    // S4
    public function test_the_last_movement_is_the_last_history_row_of_any_type(): void
    {
        $this->assertSame('2026-12-02T10:00:00+01:00', $this->payload('KAB-EXVB-4X16')['last_movement_at']);
        $this->assertNull($this->payload('KAB-EXVB-4X16')['last_counted'], 'a movement is not a count');
        $this->assertSame('2026-12-01T09:00:00+01:00', $this->payload('ARM-LED-400')['last_movement_at']);
    }

    // S6
    public function test_counted_since_defines_counted_by_the_combined_last_count_on_products(): void
    {
        $this->countAt('KAB-XVB-3G25', '2026-12-10 10:00:00');
        $references = fn (array $query) => collect($this->actingAs($this->user)->getJson(self::BASE.'/products?'.http_build_query($query + ['search' => 'a']))->assertOk()->json('data'))->pluck('reference')->sort()->values()->all();

        // without a date: counted = it has a last count, from the app or from CAFCA
        $this->assertSame(['ARM-LED-400', 'KAB-XVB-3G25'], $references(['filter' => 'counted']));
        $this->assertNotContains('ARM-LED-400', $references(['filter' => 'pending']));
        $this->assertNotContains('KAB-XVB-3G25', $references(['filter' => 'pending']));

        // with a date: last_counted.at >= that day (the boundary day counts)
        $this->assertSame(['ARM-LED-400', 'KAB-XVB-3G25'], $references(['filter' => 'counted', 'counted_since' => '2026-12-01']));
        $this->assertSame(['KAB-XVB-3G25'], $references(['filter' => 'counted', 'counted_since' => '2026-12-02']));
        $this->assertSame([], $references(['filter' => 'counted', 'counted_since' => '2026-12-11']));
        $this->assertContains('ARM-LED-400', $references(['filter' => 'pending', 'counted_since' => '2026-12-02']));
        $this->assertNotContains('KAB-XVB-3G25', $references(['filter' => 'pending', 'counted_since' => '2026-12-02']));
        // all stays all
        $this->assertContains('ARM-LED-400', $references(['filter' => 'all', 'counted_since' => '2026-12-11']));
    }

    public function test_counted_since_on_the_summary(): void
    {
        $this->countAt('KAB-XVB-3G25', '2026-12-10 10:00:00');
        $summary = fn (string $query = '') => $this->actingAs($this->user)->getJson(self::BASE.'/summary'.$query)->assertOk();

        $summary()->assertJsonPath('counted', 2);
        $summary('?counted_since=2026-12-01')->assertJsonPath('counted', 2);
        $summary('?counted_since=2026-12-02')->assertJsonPath('counted', 1);
        $summary('?counted_since=2026-12-11')->assertJsonPath('counted', 0)->assertJsonPath('total', Product::where('is_active', true)->count());
        $this->assertSame(['total', 'counted', 'counted_today', 'last_sync'], array_keys($summary('?counted_since=2026-12-02')->json()));
    }

    public function test_counted_since_must_be_a_date(): void
    {
        foreach (['abc', '2026-13-45', '01/12/2026', '2026-12-01 10:00'] as $bad) {
            $this->actingAs($this->user)->getJson(self::BASE.'/products?counted_since='.urlencode($bad))->assertUnprocessable()->assertJsonValidationErrors('counted_since');
            $this->getJson(self::BASE.'/summary?counted_since='.urlencode($bad))->assertUnprocessable()->assertJsonValidationErrors('counted_since');
        }
        $this->getJson(self::BASE.'/products?counted_since=')->assertOk();
    }

    public function test_the_product_screens_other_than_the_list_carry_the_same_keys(): void
    {
        $barcode = $this->product('ARM-LED-400')->barcode;
        $found = $this->actingAs($this->user)->getJson(self::BASE.'/products/lookup?barcode='.$barcode)->assertOk()->json('products.0');

        $this->assertSame('cafca', $found['last_counted']['source']);
        $this->assertSame('2026-12-01T09:00:00+01:00', $found['last_movement_at']);
        $this->assertSame(array_keys($found), array_keys($this->payload('ARM-LED-400')));
    }
}

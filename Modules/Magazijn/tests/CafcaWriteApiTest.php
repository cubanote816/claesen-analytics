<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Modules\Magazijn\Models\CafcaWrite;
use Modules\Magazijn\Models\Product;
use Tests\TestCase;

/** KNX-85 S6.8: POST /api/v1/magazijn/products/{product}/cafca. */
class CafcaWriteApiTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->switchOn();
        $this->user = $this->writer();
        $this->at('2026-12-24 09:00:00');
        $this->product = $this->counted('ARM-LED-400', '8', $this->user);
        $this->at('2026-12-24 10:05:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function cafcaPost(array $body = [], ?object $as = null)
    {
        return $this->actingAs($as ?? $this->user)->postJson("/api/v1/magazijn/products/{$this->product->id}/cafca", $body);
    }

    // KNX-85 S2: the app shows "Naar CAFCA" only to who may use it, and only with the switch on
    public function test_me_tells_the_app_whether_it_may_send_to_cafca(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/magazijn/me')->assertOk()->assertJsonPath('can_write_cafca', true);

        config(['magazijn.cafca_writeback.enabled' => false]);
        $this->actingAs($this->user)->getJson('/api/v1/magazijn/me')->assertOk()->assertJsonPath('can_write_cafca', false);

        config(['magazijn.cafca_writeback.enabled' => true]);
        $counter = $this->officeUser(['email' => 'piet@bertels.test']);
        $this->actingAs($counter)->getJson('/api/v1/magazijn/me')->assertOk()->assertJsonPath('can_write_cafca', false);
    }

    public function test_it_needs_a_session(): void
    {
        $this->postJson("/api/v1/magazijn/products/{$this->product->id}/cafca")->assertUnauthorized();
    }

    public function test_preview_returns_the_exact_values_and_writes_nothing(): void
    {
        $before = $this->snapshot();

        $this->cafcaPost(['preview' => true])->assertOk()->assertExactJson([
            'preview' => true, 'status' => 'ready', 'reason' => null, 'operation' => 'stock', 'cafca_login' => 'HG',
            'warehouse' => 'Magazijn', 'position' => 'A-01-3', 'quantity_before' => 5.0, 'quantity_after' => 8.0, 'history_id' => null, 'forced' => false,
            'message' => __('magazijn.cafca.status.ready'),
        ]);

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, CafcaWrite::count());
    }

    public function test_a_send_writes_and_returns_the_result_with_the_refreshed_product(): void
    {
        $this->cafcaPost()->assertOk()
            ->assertJsonPath('preview', false)->assertJsonPath('status', 'sent')->assertJsonPath('history_id', 121)
            ->assertJsonPath('quantity_before', 5)->assertJsonPath('quantity_after', 8)->assertJsonPath('product.id', $this->product->id)
            ->assertJsonPath('product.stock.quantity', 8);

        $this->assertCount(3, $this->snapshot()['stock_history']);
        $this->assertSame('done', CafcaWrite::sole()->status);
    }

    public function test_the_switch_off_refuses_with_403_and_reaches_nothing(): void
    {
        config(['magazijn.cafca_writeback.enabled' => false]);
        $seen = $this->cafcaStatements(function () {
            $this->cafcaPost()->assertForbidden()->assertJsonPath('error', 'cafca_writeback_disabled');
            $this->cafcaPost(['preview' => true])->assertForbidden()->assertJsonPath('error', 'cafca_writeback_disabled');
        });

        $this->assertSame([], $seen);
        $this->assertFalse($this->writeConnectionWasCreated());
    }

    public function test_without_the_permission_it_is_403(): void
    {
        $plain = $this->officeUser(['email' => 'plain@bertels.test']);
        $before = $this->snapshot();

        $this->cafcaPost([], $plain)->assertForbidden()->assertJsonPath('error', 'cafca_write_forbidden');
        $this->cafcaPost(['preview' => true], $plain)->assertForbidden()->assertJsonPath('error', 'cafca_write_forbidden');

        $this->assertSame($before, $this->snapshot());
    }

    public function test_no_cafca_login_is_422_and_writes_nothing(): void
    {
        $other = $this->writer(['email' => 'nobody@bertels.test', 'cafca_login' => null]);
        $before = $this->snapshot();

        $this->cafcaPost([], $other)->assertUnprocessable()->assertJsonPath('status', 'no_signature')->assertJsonPath('reason', 'no_match');

        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_change_in_cafca_is_409(): void
    {
        $this->cafca()->table('stock_location')->where('art_id', 10001)->update(['qty_on_stock' => 6]);

        $this->cafcaPost()->assertStatus(409)->assertJsonPath('status', 'changed');
    }

    public function test_a_movement_after_the_count_is_409_until_it_is_forced(): void
    {
        $this->at('2026-12-01 08:00:00');
        $this->product = $this->counted('KAB-EXVB-4X16', '10', $this->user);
        $this->at('2026-12-24 10:05:00');

        $this->cafcaPost()->assertStatus(409)->assertJsonPath('status', 'moved');
        $this->cafcaPost(['preview' => true])->assertOk()->assertJsonPath('status', 'moved');
        $this->cafcaPost(['force' => true])->assertOk()->assertJsonPath('status', 'sent')->assertJsonPath('forced', true);
        $this->assertTrue(CafcaWrite::where('status', 'done')->sole()->forced);
    }

    public function test_a_refused_product_is_422(): void
    {
        $this->product = $this->product('KAB-XVB-3G25');
        $this->counted('KAB-XVB-3G25', '1', $this->user);

        $this->cafcaPost()->assertUnprocessable()->assertJsonPath('status', 'refused')->assertJsonPath('reason', 'multiple_locations');
    }

    public function test_the_body_is_validated(): void
    {
        $before = $this->snapshot();

        $this->cafcaPost(['preview' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors(['preview']);
        $this->cafcaPost(['force' => []])->assertUnprocessable()->assertJsonValidationErrors(['force']);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_the_route_has_its_own_named_throttle(): void
    {
        $route = Route::getRoutes()->getByName('api.magazijn.products.cafca');

        $this->assertNotNull($route);
        $this->assertContains('throttle:20,1,magazijn-cafca', $route->middleware());
    }
}

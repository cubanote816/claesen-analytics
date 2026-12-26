<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Models\CafcaWrite;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\AppLocation;
use Modules\Magazijn\Services\CafcaSignature;
use Modules\Magazijn\Services\CafcaWriteBack;
use Modules\Magazijn\Services\ProductMirror;
use Tests\TestCase;

/** KNX-85 S5, S6.5, S6.5b, S6.6, S6.7, S6.9, S6.10: the two operations against the SQLite fake of CAFCA. */
class CafcaWriteBackTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->switchOn();
        $this->user = $this->writer();
        $this->actingAs($this->user);
        $this->at('2026-12-24 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function service(): CafcaWriteBack
    {
        return app(CafcaWriteBack::class);
    }

    /** Counted 8 at 09:00, sent at 10:05 on 24/12/2026. */
    private function countLed(): Product
    {
        $product = $this->counted('ARM-LED-400', '8', $this->user);
        $this->at('2026-12-24 10:05:00');

        return $product;
    }

    public function test_operation_a_writes_one_stock_take_row_and_updates_one_location_row(): void
    {
        $product = $this->countLed();
        $before = $this->snapshot();

        $outcome = $this->service()->send($product, $this->user);

        $this->assertSame(['sent', 'stock', 'HG', '5.000', '8.000', 121, false], [$outcome->status, $outcome->operation, $outcome->login, $outcome->quantityBefore, $outcome->quantityAfter, $outcome->historyId, $outcome->forced]);

        $after = $this->snapshot();
        $this->assertCount(3, $after['stock_history']);
        // Identical to the 10301 stock-take rows CAFCA itself wrote (read-only probe, KNX-85 L8): the
        // article's cost price, the same timestamp in date/document_date/ts_crea/ts_modif, '' in the
        // document/project columns, supplier 0, relation NULL, the login in user/user_crea/user_modif.
        $this->assertEquals([
            'id' => 121, 'art_id' => 10001, 'art_type' => 1, 'costprice' => 3.2332, 'current_quantity' => 8.0, 'date' => '2026-12-24 10:05:00',
            'document_date' => '2026-12-24 10:05:00', 'document_id' => '', 'location_id' => 1, 'position' => 'A-01-3', 'project_id_source' => '', 'project_id_target' => '',
            'quantity' => 0.0, 'relation_id' => null, 'source' => 11, 'supplier_id' => 0, 'ts_crea' => '2026-12-24 10:05:00', 'ts_modif' => '2026-12-24 10:05:00',
            'user' => 'HG', 'user_crea' => 'HG', 'user_modif' => 'HG',
        ], end($after['stock_history']));
        $this->assertSame($before['stock_history'], array_slice($after['stock_history'], 0, 2));

        $this->assertEquals([
            'art_id' => 10001, 'art_type' => 1, 'location_id' => 1, 'position' => 'A-01-3', 'fl_prefered' => 1, 'fl_default' => 0, 'qty_on_stock' => 8.0,
            'qty_on_reservation' => null, 'ts_crea' => null, 'user_crea' => null, 'ts_modif' => '2026-12-24 10:05:00', 'user_modif' => 'HG',
        ], $after['stock_location'][0]);
        $this->assertSame($before['stock_location'][1] ?? null, $after['stock_location'][1] ?? null);
        $this->assertCount(7, $after['stock_location']);
        foreach (['stock', 'vendor', 'location', 'cafca_user'] as $untouched) {
            $this->assertSame($before[$untouched], $after[$untouched], $untouched);
        }

        $audit = CafcaWrite::sole();
        $this->assertSame(['done', 'stock', 'HG', $this->user->id, 121, false, null], [$audit->status, $audit->operation, $audit->cafca_login, $audit->user_id, $audit->cafca_history_id, $audit->forced, $audit->error]);
        $this->assertSame(['5.000', '8.000'], [$audit->quantity_before, $audit->quantity_after]);
        // S6.9: Magazijn shows CAFCA's new state
        $this->assertSame('8.000', $product->fresh()->cafca_quantity);
    }

    public function test_the_audit_row_is_pending_before_the_cafca_transaction(): void
    {
        $product = $this->countLed();
        $statuses = [];
        DB::listen(function ($query) use (&$statuses) {
            if ($query->connectionName === 'magazijn_cafca_write') {
                $statuses[] = CafcaWrite::pluck('status')->all();
            }
        });

        $this->service()->send($product, $this->user);

        $this->assertSame(['pending'], $statuses[0]);
        $this->assertSame(['done'], CafcaWrite::pluck('status')->all());
    }

    public function test_preview_writes_nothing_and_returns_the_exact_values(): void
    {
        $product = $this->countLed();
        $before = $this->snapshot();

        $outcome = $this->service()->preview($product, $this->user);

        $this->assertSame(['ready', 'stock', 'HG', 1, 'A-01-3', '5.000', '8.000', null], [$outcome->status, $outcome->operation, $outcome->login, $outcome->locationId, $outcome->position, $outcome->quantityBefore, $outcome->quantityAfter, $outcome->historyId]);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, CafcaWrite::count());
        $this->assertFalse($this->writeConnectionWasCreated());
    }

    public function test_an_optimistic_mismatch_writes_nothing_and_is_audited_as_failed(): void
    {
        $product = $this->countLed();
        $this->cafca()->table('stock_location')->where('art_id', 10001)->update(['qty_on_stock' => 6]);
        $before = $this->snapshot();

        $outcome = $this->service()->send($product, $this->user);

        $this->assertSame(['changed', 'quantity_changed'], [$outcome->status, $outcome->reason]);
        $this->assertSame($before, $this->snapshot());
        $audit = CafcaWrite::sole();
        $this->assertSame(['failed', 'quantity_changed', null], [$audit->status, $audit->error, $audit->cafca_history_id]);
        // The product is refreshed, so the next preview shows what CAFCA has now
        $this->assertSame('6.000', $product->fresh()->cafca_quantity);
        $this->assertSame('ready', $this->service()->preview($product->fresh(), $this->user)->status);
    }

    public function test_a_location_row_that_disappeared_writes_nothing(): void
    {
        $product = $this->countLed();
        $this->cafca()->table('stock_location')->where('art_id', 10001)->delete();
        $before = $this->snapshot();

        $outcome = $this->service()->send($product, $this->user);

        $this->assertSame(['changed', 'row_missing'], [$outcome->status, $outcome->reason]);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_movement_after_the_count_blocks_the_send_and_a_forced_send_writes_and_audits_it(): void
    {
        $this->at('2026-12-01 08:00:00');
        $product = $this->counted('KAB-EXVB-4X16', '10', $this->user); // CAFCA moved it on 02/12
        $this->at('2026-12-24 10:05:00');
        $before = $this->snapshot();

        $blocked = $this->service()->send($product, $this->user);
        $this->assertSame(['moved', 'movement_after_count'], [$blocked->status, $blocked->reason]);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(['failed', 'movement_after_count', false], [CafcaWrite::sole()->status, CafcaWrite::sole()->error, CafcaWrite::sole()->forced]);
        $this->assertSame('moved', $this->service()->preview($product, $this->user)->status);

        $forced = $this->service()->send($product, $this->user, true);

        $this->assertSame(['sent', true, '12.500', '10.000'], [$forced->status, $forced->forced, $forced->quantityBefore, $forced->quantityAfter]);
        $this->assertCount(3, $this->snapshot()['stock_history']);
        $this->assertEquals(10.0, $this->cafca()->table('stock_location')->where('art_id', 10008)->value('qty_on_stock'));
        $audit = CafcaWrite::where('status', 'done')->sole();
        $this->assertTrue($audit->forced);
    }

    public function test_a_late_send_after_a_count_with_no_movement_since_is_written(): void
    {
        // 10001 only has the stock-take of 01/12; the count is from 24/12 (S6.5b works for old counts too)
        $this->assertSame('sent', $this->service()->send($this->countLed(), $this->user)->status);
    }

    public function test_an_id_collision_is_retried_with_a_fresh_id(): void
    {
        $this->app->bind(CafcaWriteBack::class, fn () => new class(app(CafcaSignature::class), app(ProductMirror::class)) extends CafcaWriteBack
        {
            protected function nextId(Connection $connection, int $attempt): int
            {
                $id = parent::nextId($connection, $attempt);

                return $attempt === 1 ? $id - 1 : $id; // the first attempt collides with row 120
            }
        });
        $product = $this->countLed();

        $outcome = $this->service()->send($product, $this->user);

        $this->assertSame(['sent', 121], [$outcome->status, $outcome->historyId]);
        $this->assertCount(3, $this->snapshot()['stock_history']);
        $this->assertSame('done', CafcaWrite::sole()->status);
    }

    public function test_three_collisions_give_up_and_write_nothing(): void
    {
        $this->app->bind(CafcaWriteBack::class, fn () => new class(app(CafcaSignature::class), app(ProductMirror::class)) extends CafcaWriteBack
        {
            protected function nextId(Connection $connection, int $attempt): int
            {
                return parent::nextId($connection, $attempt) - 1;
            }
        });
        $product = $this->countLed();
        $before = $this->snapshot();

        $outcome = $this->service()->send($product, $this->user);

        $this->assertSame('failed', $outcome->status);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('failed', CafcaWrite::sole()->status);
    }

    public function test_an_update_that_does_not_hit_exactly_one_row_rolls_the_history_row_back(): void
    {
        $this->cafca()->unprepared('create trigger swallow before update on stock_location begin select raise(ignore); end');
        $product = $this->countLed();
        $before = $this->snapshot();

        $outcome = $this->service()->send($product, $this->user);

        $this->assertSame(['failed', 'unexpected_row_count'], [$outcome->status, $outcome->reason]);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('failed', CafcaWrite::sole()->status);
    }

    public function test_any_other_error_rolls_back_and_is_audited_as_failed(): void
    {
        $product = $this->countLed();
        $this->cafca()->unprepared('drop table stock_history');

        $outcome = $this->service()->send($product, $this->user);

        $this->assertSame('failed', $outcome->status);
        $this->assertEquals(5.0, $this->cafca()->table('stock_location')->where('art_id', 10001)->value('qty_on_stock'));
        $this->assertSame('failed', CafcaWrite::sole()->status);
        $this->assertNotEmpty(CafcaWrite::sole()->error);
    }

    public function test_a_count_that_was_already_sent_is_not_sent_twice(): void
    {
        $product = $this->countLed();
        $this->service()->send($product, $this->user);

        $again = $this->service()->send($product->fresh(), $this->user);

        $this->assertSame('already_sent', $again->status);
        $this->assertCount(3, $this->snapshot()['stock_history']);
        $this->assertSame(1, CafcaWrite::count());
    }

    public function test_a_product_that_was_never_counted_is_refused(): void
    {
        $before = $this->snapshot();

        $outcome = $this->service()->send($this->product('ARM-LED-400'), $this->user);

        $this->assertSame(['refused', 'not_counted'], [$outcome->status, $outcome->reason]);
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse($this->writeConnectionWasCreated());
    }

    public function test_an_article_with_several_location_rows_is_refused(): void
    {
        $product = $this->counted('KAB-XVB-3G25', '7', $this->user);
        $outcome = $this->service()->send($product, $this->user);

        $this->assertSame(['refused', 'multiple_locations'], [$outcome->status, $outcome->reason]);
    }

    public function test_operation_b_inserts_the_location_row_only_for_an_article_without_one(): void
    {
        $product = $this->counted('MOF-GIET-16', '4', $this->user);
        app(AppLocation::class)->assign($product, $this->user, 'Magazijn', 'B1');
        $before = $this->snapshot();
        $this->at('2026-12-24 10:05:00');

        $outcome = $this->service()->send($product->fresh(), $this->user);

        $this->assertSame(['sent', 'location', 'HG', null, '4.000', 121], [$outcome->status, $outcome->operation, $outcome->login, $outcome->quantityBefore, $outcome->quantityAfter, $outcome->historyId]);
        $after = $this->snapshot();
        $this->assertCount(8, $after['stock_location']);
        $new = collect($after['stock_location'])->firstWhere('art_id', 10015);
        $this->assertEquals([
            'art_id' => 10015, 'art_type' => 1, 'location_id' => 1, 'position' => 'B1', 'fl_prefered' => 0, 'fl_default' => 0, 'qty_on_stock' => 4.0,
            'qty_on_reservation' => null, 'ts_crea' => null, 'user_crea' => null, 'ts_modif' => '2026-12-24 10:05:00', 'user_modif' => 'HG',
        ], $new);
        // Existing rows are never touched
        $this->assertSame($before['stock_location'], collect($after['stock_location'])->reject(fn ($row) => $row['art_id'] === 10015)->values()->all());
        $history = end($after['stock_history']);
        $this->assertEquals(['id' => 121, 'art_id' => 10015, 'current_quantity' => 4.0, 'location_id' => 1, 'position' => 'B1', 'quantity' => 0.0, 'source' => 11, 'user' => 'HG', 'user_crea' => 'HG', 'date' => '2026-12-24 10:05:00', 'ts_crea' => '2026-12-24 10:05:00'], array_intersect_key($history, array_flip(['id', 'art_id', 'current_quantity', 'location_id', 'position', 'quantity', 'source', 'user', 'user_crea', 'date', 'ts_crea'])));

        $audit = CafcaWrite::sole();
        $this->assertSame(['done', 'location', 1, 'B1', null], [$audit->status, $audit->operation, $audit->cafca_location_id, $audit->position, $audit->quantity_before]);
        // S6.9 + KNX-83: the mirror now has the CAFCA position and the app location is gone
        $fresh = $product->fresh();
        $this->assertSame(['B1', '4.000', 1, null], [$fresh->cafca_position, $fresh->cafca_quantity, $fresh->cafca_location_rows, $fresh->app_position]);
    }

    public function test_operation_b_aborts_when_the_article_got_a_location_row_meanwhile(): void
    {
        $product = $this->counted('WAR-IP68-5P', '2', $this->user);
        app(AppLocation::class)->assign($product, $this->user, 'Magazijn', 'B1');
        $this->cafca()->table('stock_location')->insert(['art_id' => 10016, 'art_type' => 1, 'location_id' => 1, 'position' => 'Z9', 'qty_on_stock' => 1]);
        $before = $this->snapshot();

        $outcome = $this->service()->send($product->fresh(), $this->user);

        $this->assertSame(['changed', 'location_exists'], [$outcome->status, $outcome->reason]);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_operation_b_refuses_a_position_longer_than_two_characters_and_a_missing_app_location(): void
    {
        $long = $this->counted('MOF-GIET-16', '4', $this->user);
        app(AppLocation::class)->assign($long, $this->user, 'Magazijn', 'ABC');
        $none = $this->counted('WAR-IP68-5P', '2', $this->user);
        $before = $this->snapshot();

        $this->assertSame(['refused', 'position_too_long'], [$this->service()->send($long->fresh(), $this->user)->status, $this->service()->preview($long->fresh(), $this->user)->reason]);
        $this->assertSame(['refused', 'no_location'], [$this->service()->send($none, $this->user)->status, $this->service()->send($none, $this->user)->reason]);
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse($this->writeConnectionWasCreated());
    }

    public function test_operation_b_refuses_a_warehouse_unknown_to_cafca(): void
    {
        $product = $this->counted('MOF-GIET-16', '4', $this->user);
        $product->forceFill(['app_warehouse' => 'Nergens', 'app_position' => 'B1'])->save();
        $before = $this->snapshot();

        $this->assertSame(['refused', 'warehouse_unknown'], [$this->service()->preview($product->fresh(), $this->user)->status, $this->service()->preview($product->fresh(), $this->user)->reason]);
        $outcome = $this->service()->send($product->fresh(), $this->user);

        $this->assertSame(['refused', 'warehouse_unknown'], [$outcome->status, $outcome->reason]);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_user_without_a_cafca_login_cannot_write(): void
    {
        $other = $this->writer(['email' => 'nobody@bertels.test', 'cafca_login' => null]);
        $product = $this->countLed();
        $before = $this->snapshot();

        $outcome = $this->service()->send($product, $other);

        $this->assertSame(['no_signature', 'no_match'], [$outcome->status, $outcome->reason]);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, CafcaWrite::count());
        $this->assertFalse($this->writeConnectionWasCreated());
    }

    public function test_with_the_switch_off_nothing_reaches_cafca_at_all(): void
    {
        config(['magazijn.cafca_writeback.enabled' => false]);
        $product = $this->countLed();
        $before = $this->snapshot();

        $seen = $this->cafcaStatements(function () use ($product, &$send, &$preview) {
            $send = $this->service()->send($product, $this->user);
            $preview = $this->service()->preview($product, $this->user);
        });

        $this->assertSame(['disabled', 'disabled'], [$send->status, $preview->status]);
        $this->assertSame([], $seen);
        $this->assertFalse($this->writeConnectionWasCreated());
        $this->assertNull(config('database.connections.magazijn_cafca_write'));
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, CafcaWrite::count());
        $this->expectException(\RuntimeException::class);
        $this->service()->connection();
    }

    public function test_the_switch_is_off_by_default(): void
    {
        $this->assertSame(false, (include base_path('Modules/Magazijn/config/config.php'))['cafca_writeback']['enabled']);
    }

    public function test_without_the_permission_nothing_is_sent_or_previewed(): void
    {
        $plain = $this->officeUser(['email' => 'plain@bertels.test', 'name' => 'Zonder recht']);
        $product = $this->countLed();
        $before = $this->snapshot();

        foreach (['send', 'preview'] as $method) {
            try {
                $this->service()->$method($product, $plain);
                $this->fail("$method must refuse");
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse($this->writeConnectionWasCreated());
    }
}

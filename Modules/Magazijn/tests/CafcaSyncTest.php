<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Magazijn\Cafca\CafcaProduct;
use Modules\Magazijn\Cafca\CafcaProductSource;
use Modules\Magazijn\Models\LocationChange;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\SyncRun;
use Modules\Magazijn\Services\AppLocation;
use Modules\Magazijn\Services\ProductMirror;
use Modules\Magazijn\Services\StockCounter;
use Tests\TestCase;

class CafcaSyncTest extends TestCase
{
    use RefreshDatabase;

    /** @param list<array<string, ?string>> $rows */
    private function cafcaHas(array $rows): void
    {
        $products = array_map(fn (array $row) => CafcaProduct::fromRow($row, [['warehouse' => 'Magazijn', 'position' => $row['position']]]), $rows);
        $this->app->instance(CafcaProductSource::class, new class($products) implements CafcaProductSource
        {
            public function __construct(private array $products) {}

            public function all(): iterable
            {
                return $this->products;
            }

            public function findByBarcodes(array $barcodes): array
            {
                return array_values(array_filter($this->products, fn ($p) => in_array($p->barcode, $barcodes, true)));
            }

            public function search(string $term, int $limit): array
            {
                return [];
            }
        });
        $this->app->forgetInstance(ProductMirror::class);
    }

    private function row(string $id, array $with = []): array
    {
        return $with + ['art_id' => $id, 'art_type' => 1, 'call_id' => "REF-$id", 'barcode' => "290000000$id", 'name' => "Product $id", 'position' => 'A-1'];
    }

    public function test_it_copies_and_updates_products_without_touching_stock(): void
    {
        $this->cafcaHas([$this->row('1')]);
        app(ProductMirror::class)->sync();
        $product = Product::sole();
        app(StockCounter::class)->record($product, User::factory()->create(), '7', 0, (string) Str::uuid());

        $this->cafcaHas([$this->row('1', ['name' => ' Nieuw ', 'position' => 'B-2'])]);
        app(ProductMirror::class)->sync();

        $product = Product::with('stock')->sole();
        $this->assertSame(['Nieuw', 'B-2'], [$product->name, $product->location]);
        $this->assertSame('7.000', $product->stock->quantity);
    }

    public function test_products_gone_from_cafca_are_deactivated_not_deleted(): void
    {
        $this->cafcaHas([$this->row('1'), $this->row('2'), $this->row('3')]);
        app(ProductMirror::class)->sync();
        $this->cafcaHas([$this->row('1'), $this->row('2')]);
        $run = app(ProductMirror::class)->sync();

        $this->assertSame(['ok', 1], [$run->status, $run->products_deactivated]);
        $this->assertFalse(Product::firstWhere('cafca_id', '3-1')->is_active);
    }

    public function test_a_suspiciously_short_read_deactivates_nothing(): void
    {
        $this->cafcaHas(array_map(fn ($i) => $this->row((string) $i), range(1, 10)));
        app(ProductMirror::class)->sync();
        $this->cafcaHas([$this->row('1')]);

        $this->assertSame('partial', app(ProductMirror::class)->sync()->status);
        $this->assertSame(10, Product::where('is_active', true)->count());
    }

    public function test_a_failed_sync_is_recorded_and_the_next_one_can_run(): void
    {
        $this->mock(CafcaProductSource::class)->shouldReceive('all')->andThrow(new \RuntimeException('down'));
        try {
            app(ProductMirror::class)->sync();
            $this->fail();
        } catch (\RuntimeException) {
        }
        $this->assertSame('failed', SyncRun::sole()->status);

        $this->cafcaHas([$this->row('1')]);
        $this->assertSame('ok', app(ProductMirror::class)->sync()->status);
    }

    // KNX-83 S7
    public function test_the_sync_stores_the_raw_cafca_position_separately_from_the_shown_location(): void
    {
        $this->cafcaHas([$this->row('1'), $this->row('2', ['position' => ''])]);
        app(ProductMirror::class)->sync();

        $this->assertSame(['A-1', 'A-1'], [Product::firstWhere('cafca_id', '1-1')->cafca_position, Product::firstWhere('cafca_id', '1-1')->location]);
        $without = Product::firstWhere('cafca_id', '2-1');
        $this->assertNull($without->cafca_position);
        $this->assertSame('Magazijn', $without->location, 'the warehouse name is still the fallback');
    }

    // KNX-83 S7
    public function test_an_app_location_survives_the_sync_while_cafca_has_no_position(): void
    {
        $this->cafcaHas([$this->row('1', ['position' => ''])]);
        app(ProductMirror::class)->sync();
        $user = User::factory()->create();
        app(AppLocation::class)->assign(Product::sole(), $user, 'Magazijn', 'B-12');

        $this->cafcaHas([$this->row('1', ['position' => '', 'name' => 'Nieuwe naam'])]);
        app(ProductMirror::class)->sync();

        $product = Product::sole();
        $this->assertSame('Nieuwe naam', $product->name);
        $this->assertSame(['Magazijn', 'B-12', $user->id], [$product->app_warehouse, $product->app_position, $product->app_location_by]);
        $this->assertNotNull($product->app_location_at);
        $this->assertSame(['set'], LocationChange::pluck('action')->all());
    }

    // KNX-83 S7: CAFCA manda
    public function test_cafca_wins_when_it_gets_a_position_for_a_product_with_an_app_location(): void
    {
        $this->cafcaHas([$this->row('1', ['position' => '']), $this->row('2', ['position' => ''])]);
        app(ProductMirror::class)->sync();
        $user = User::factory()->create();
        app(AppLocation::class)->assign(Product::firstWhere('cafca_id', '1-1'), $user, 'Magazijn', 'B-12');
        app(AppLocation::class)->assign(Product::firstWhere('cafca_id', '2-1'), $user, 'Magazijn', 'B-13');

        $this->cafcaHas([$this->row('1', ['position' => 'Z-9']), $this->row('2', ['position' => ''])]);
        app(ProductMirror::class)->sync();

        $won = Product::firstWhere('cafca_id', '1-1');
        $this->assertSame(['Z-9', 'Z-9', null, null, null, null], [$won->cafca_position, $won->location, $won->app_warehouse, $won->app_position, $won->app_location_by, $won->app_location_at]);
        $override = LocationChange::where('product_id', $won->id)->where('action', 'cafca_override')->sole();
        $this->assertSame([null, 'Magazijn', null, 'B-12', null], [$override->user_id, $override->warehouse_before, $override->warehouse_after, $override->position_before, $override->position_after]);
        $this->assertSame(['set', 'cafca_override'], LocationChange::where('product_id', $won->id)->orderBy('id')->pluck('action')->all());

        $kept = Product::firstWhere('cafca_id', '2-1');
        $this->assertSame('B-13', $kept->app_position);
        $this->assertSame(['set'], LocationChange::where('product_id', $kept->id)->pluck('action')->all());
    }

    // KNX-83 S7
    public function test_a_second_sync_does_not_repeat_the_override(): void
    {
        $this->cafcaHas([$this->row('1', ['position' => ''])]);
        app(ProductMirror::class)->sync();
        app(AppLocation::class)->assign(Product::sole(), User::factory()->create(), 'Magazijn', 'B-12');
        $this->cafcaHas([$this->row('1', ['position' => 'Z-9'])]);
        app(ProductMirror::class)->sync();
        app(ProductMirror::class)->sync();

        $this->assertSame(1, LocationChange::where('action', 'cafca_override')->count());
    }
}

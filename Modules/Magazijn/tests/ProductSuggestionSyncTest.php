<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Magazijn\Cafca\CafcaProduct;
use Modules\Magazijn\Cafca\CafcaProductSource;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\ProductSuggestion;
use Modules\Magazijn\Services\ProductMirror;
use Tests\TestCase;

/** MAG-21 S8: when CAFCA itself brings the barcode or the brand, the pending suggestion for it closes by itself. */
class ProductSuggestionSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    /** @param list<array<string, ?string>> $rows */
    private function cafcaHas(array $rows): void
    {
        $products = array_map(fn (array $row) => CafcaProduct::fromRow($row, [['warehouse' => 'Magazijn', 'position' => 'A-1']]), $rows);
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
                return array_values(array_filter($this->products, fn ($p) => str_contains($p->name, $term) || $p->cafcaId === $term));
            }
        });
        $this->app->forgetInstance(ProductMirror::class);
    }

    private function row(array $with = []): array
    {
        return $with + ['art_id' => '1', 'art_type' => 1, 'call_id' => 'REF-1', 'barcode' => null, 'brand' => null, 'name' => 'Product 1'];
    }

    private function suggestion(Product $product, string $field, string $status = 'pending', string $value = 'x'): ProductSuggestion
    {
        return ProductSuggestion::create(['product_id' => $product->id, 'field' => $field, 'value' => $value, 'source' => 'scan', 'status' => $status, 'suggested_by' => $this->user->id, 'client_uuid' => (string) Str::uuid()]);
    }

    public function test_a_synced_barcode_closes_the_pending_barcode_suggestion_whatever_its_value(): void
    {
        $this->cafcaHas([$this->row()]);
        app(ProductMirror::class)->sync();
        $product = Product::sole();
        $barcode = $this->suggestion($product, 'barcode', 'pending', '4006381333931');
        $brand = $this->suggestion($product, 'brand', 'pending', 'Philips');

        $this->travelTo(now()->addHour());
        $this->cafcaHas([$this->row(['barcode' => '5901234123457'])]);
        app(ProductMirror::class)->sync();

        $barcode->refresh();
        $this->assertSame(['filled_by_sync', null], [$barcode->status, $barcode->resolved_by]);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $barcode->resolved_at->format('Y-m-d H:i:s'));
        $this->assertSame('4006381333931', $barcode->value, 'the suggested value stays as it was');
        $this->assertSame('pending', $brand->fresh()->status, 'the brand did not arrive');
    }

    public function test_a_synced_brand_closes_the_pending_brand_suggestion(): void
    {
        $this->cafcaHas([$this->row()]);
        app(ProductMirror::class)->sync();
        $brand = $this->suggestion(Product::sole(), 'brand');
        $barcode = $this->suggestion(Product::sole(), 'barcode');

        $this->cafcaHas([$this->row(['brand' => 'Lumtec'])]);
        app(ProductMirror::class)->sync();

        $this->assertSame('filled_by_sync', $brand->fresh()->status);
        $this->assertSame('pending', $barcode->fresh()->status);
    }

    public function test_a_sync_that_brings_nothing_or_handled_suggestions_change_nothing(): void
    {
        $this->cafcaHas([$this->row(), $this->row(['art_id' => '2', 'call_id' => 'REF-2', 'barcode' => '5901234123457'])]);
        app(ProductMirror::class)->sync();
        $empty = $this->suggestion(Product::firstWhere('reference', 'REF-1'), 'barcode');
        $entered = $this->suggestion(Product::firstWhere('reference', 'REF-2'), 'barcode', 'entered');
        $rejected = $this->suggestion(Product::firstWhere('reference', 'REF-2'), 'brand', 'rejected');

        app(ProductMirror::class)->sync();

        $this->assertSame('pending', $empty->fresh()->status);
        $this->assertSame('entered', $entered->fresh()->status);
        $this->assertSame('rejected', $rejected->fresh()->status);
        $this->assertNull($entered->fresh()->resolved_at);
    }

    public function test_it_also_happens_when_a_live_search_copies_the_product(): void
    {
        $this->cafcaHas([$this->row()]);
        app(ProductMirror::class)->sync();
        $barcode = $this->suggestion(Product::sole(), 'barcode');

        $this->cafcaHas([$this->row(['barcode' => '5901234123457'])]);
        app(ProductMirror::class)->search('Product 1');

        $this->assertSame('filled_by_sync', $barcode->fresh()->status);
    }
}

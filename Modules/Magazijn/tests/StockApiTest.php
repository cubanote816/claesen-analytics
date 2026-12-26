<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Magazijn\Cafca\CafcaProductSource;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\ProductMirror;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class StockApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        FakeCafca::use();
        $this->user = User::factory()->create(['name' => 'Jan', 'is_active' => true, 'organization_id' => BertelsAccess::organization()->id]);
        app(ProductMirror::class)->sync();
        $this->product = Product::firstWhere('reference', 'ARM-LED-400');
    }

    private function saveCount(array $data = [])
    {
        return $this->actingAs($this->user)->postJson("/api/v1/magazijn/products/{$this->product->id}/counts", $data + [
            'quantity' => 12, 'expected_version' => 0, 'client_uuid' => (string) Str::uuid(),
        ]);
    }

    public function test_everything_except_login_needs_a_session(): void
    {
        $this->getJson('/api/v1/magazijn/products')->assertUnauthorized();
        $this->getJson('/api/v1/magazijn/products/lookup?barcode=1')->assertUnauthorized();
        $this->postJson("/api/v1/magazijn/products/{$this->product->id}/counts")->assertUnauthorized();
        $this->getJson('/api/v1/magazijn/products/search?term=led')->assertUnauthorized();
        $this->getJson('/api/v1/magazijn/export')->assertUnauthorized();
    }

    public function test_lookup_returns_product_with_location(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/magazijn/products/lookup?barcode='.$this->product->barcode)
            ->assertOk()->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.location', 'A-01-3')->assertJsonPath('products.0.stock', null);
    }

    // MAG-14: "en lugar de decir Nog nooit geteld mostrar ... la cantidad que exite en cafca ... ya sea 0 o el valor que corresponda"
    public function test_products_carry_the_cafca_quantity_of_the_mirror_including_zero_and_unknown(): void
    {
        $url = '/api/v1/magazijn/products/lookup?barcode='.$this->product->barcode;

        $this->product->update(['cafca_quantity' => '12.500']);
        $this->actingAs($this->user)->getJson($url)->assertOk()->assertJsonPath('products.0.cafca_quantity', 12.5);

        $this->product->update(['cafca_quantity' => '0.000']);
        $this->getJson($url)->assertJsonPath('products.0.cafca_quantity', 0);

        $this->product->update(['cafca_quantity' => null]);
        $this->getJson($url)->assertJsonPath('products.0.cafca_quantity', null);
    }

    public function test_lookup_copies_a_product_missing_from_the_mirror(): void
    {
        $barcode = $this->product->barcode;
        $this->product->delete();

        $this->actingAs($this->user)->getJson("/api/v1/magazijn/products/lookup?barcode=$barcode")->assertJsonCount(1, 'products');
        $this->assertDatabaseHas('magazijn_products', ['barcode' => $barcode]);
    }

    public function test_lookup_reports_when_cafca_is_down(): void
    {
        $this->mock(CafcaProductSource::class)->shouldReceive('findByBarcodes')->andThrow(new \RuntimeException('down'));
        $this->actingAs($this->user)->getJson('/api/v1/magazijn/products/lookup?barcode=999')
            ->assertOk()->assertExactJson(['products' => [], 'cafca_available' => false]);
    }

    public function test_search_finds_products_without_barcode_and_lets_you_count_them(): void
    {
        Product::firstWhere('cafca_id', '10100-1')->delete(); // aún no está en el espejo
        foreach (['schoen', 'KAB-SCH', '16 mm² M8'] as $term) {
            $found = $this->actingAs($this->user)->getJson('/api/v1/magazijn/products/search?term='.urlencode($term))->assertOk()
                ->assertJsonCount(1, 'products')->assertJsonPath('products.0.barcode', null)->json('products.0');
        }

        $this->postJson("/api/v1/magazijn/products/{$found['id']}/counts", ['quantity' => 3, 'expected_version' => 0, 'client_uuid' => (string) Str::uuid()])->assertCreated();
        $this->getJson('/api/v1/magazijn/products/search?term=10100-1')->assertJsonPath('products.0.stock.quantity', 3);
    }

    public function test_search_uses_the_mirror_when_cafca_is_down(): void
    {
        $this->mock(CafcaProductSource::class)->shouldReceive('search')->andThrow(new \RuntimeException('down'));
        $this->actingAs($this->user)->getJson('/api/v1/magazijn/products/search?term=16 kabel')->assertOk()
            ->assertJsonPath('cafca_available', false)->assertJsonCount(2, 'products')->assertJsonPath('products.0.reference', 'KAB-SCH-16');
        $this->getJson('/api/v1/magazijn/products/search?term=10100-1')->assertJsonCount(1, 'products');
    }

    public function test_search_needs_two_letters_or_a_digit(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/magazijn/products/search?term=k')->assertUnprocessable();
        $this->getJson('/api/v1/magazijn/products/search?term=1')->assertOk();
    }

    public function test_shared_barcode_returns_every_product(): void
    {
        $shared = Product::firstWhere('reference', 'MOF-GIET-16')->barcode;
        $this->actingAs($this->user)->getJson("/api/v1/magazijn/products/lookup?barcode=$shared")->assertJsonCount(2, 'products');
    }

    public function test_upc_a_and_ean_13_match(): void
    {
        $this->product->update(['barcode' => '0036000291452']);
        $this->actingAs($this->user)->getJson('/api/v1/magazijn/products/lookup?barcode=036000291452')->assertJsonCount(1, 'products');
    }

    public function test_count_saves_stock_and_history(): void
    {
        $this->saveCount()->assertCreated()->assertJsonPath('stock.quantity', 12)->assertJsonPath('stock.counted_by', 'Jan');
        $this->saveCount(['quantity' => 9.5, 'expected_version' => 1])->assertCreated();

        $this->assertSame('9.500', StockLevel::sole()->quantity);
        $this->assertSame(['12.000', '9.500'], StockCount::orderBy('id')->pluck('quantity')->all());
        $this->assertSame('12.000', StockCount::latest('id')->first()->previous_quantity);
    }

    public function test_retry_with_same_uuid_does_not_count_twice(): void
    {
        $uuid = (string) Str::uuid();
        $this->saveCount(['client_uuid' => $uuid])->assertCreated();
        $this->saveCount(['client_uuid' => $uuid])->assertOk();
        $this->assertSame(1, StockCount::count());
    }

    public function test_stale_version_is_rejected_and_returns_current_stock(): void
    {
        $this->saveCount();
        $this->saveCount(['quantity' => 99])->assertConflict()->assertJsonPath('product.stock.quantity', 12);
        $this->assertSame('12.000', StockLevel::sole()->quantity);
    }

    public function test_counting_fast_does_not_block_the_export(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->actingAs($this->user)->getJson('/api/v1/magazijn/products/lookup?barcode='.$this->product->barcode)->assertOk();
        }
        $this->get('/api/v1/magazijn/export')->assertOk();
    }

    public function test_invalid_quantities_are_rejected(): void
    {
        foreach ([-1, 'x', null, 1.2345, 1000000] as $quantity) {
            $this->saveCount(['quantity' => $quantity])->assertUnprocessable();
        }
    }

    public function test_search_filters_and_treats_wildcards_as_text(): void
    {
        $this->saveCount();
        $get = fn (string $q) => $this->actingAs($this->user)->getJson("/api/v1/magazijn/products?$q")->assertOk()->json('data');

        $this->assertCount(1, $get('filter=counted'));
        $this->assertCount(6, $get('filter=pending'));
        $this->assertCount(3, $get('search=KAB-'));
        $this->assertSame('C-09-1', $get('search=C-01-1')[0]['location'], 'también por la segunda ubicación');
    }

    public function test_excel_keeps_leading_zeros_and_never_writes_formulas(): void
    {
        $this->saveCount();
        $this->product->update(['barcode' => '0012345678905', 'name' => '=1+1']);
        $response = $this->actingAs($this->user)->get('/api/v1/magazijn/export?scope=counted')->assertOk();

        $path = $response->baseResponse->getFile()->getPathname();
        $this->assertStringNotContainsString('<f>', file_get_contents("zip://$path#xl/worksheets/sheet1.xml"));

        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        $this->assertSame(['Inventaris '.now()->format('Y'), 'Tellingen'], array_keys($sheets));
        $rows = array_values(array_filter($sheets['Inventaris '.now()->format('Y')], fn (array $row) => ($row[2] ?? null) === 'ARM-LED-400'));
        $this->assertCount(1, $rows);
        $this->assertSame(['0012345678905', '=1+1'], [$rows[0][3], $rows[0][4]]);
        $this->assertEquals(12, $rows[0][6]);
    }
}

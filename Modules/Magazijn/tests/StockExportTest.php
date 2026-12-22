<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\ProductMirror;
use Modules\Magazijn\Services\StockCounter;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

/** KNX-78 S8: the layout of the Excel the office gets (app API and panel share it). */
class StockExportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = ['Magazijn', 'Positie', 'Artikelnummer', 'Barcode', 'Omschrijving', 'EP', 'Aantal', 'Totaal', 'Eenheid', 'Geteld door', 'Geteld op'];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Jan', 'is_active' => true, 'organization_id' => BertelsAccess::organization()->id]);
        $this->travelTo(now()->setDate(2026, 12, 22)->setTime(14, 5));
    }

    private function product(string $reference, ?string $warehouse, ?string $position, ?string $price, ?string $quantity, array $extra = []): Product
    {
        $product = Product::create($extra + [
            'cafca_id' => $reference.'-1', 'reference' => $reference, 'name' => "Artikel $reference", 'unit' => 'st',
            'warehouse' => $warehouse, 'location' => $position, 'unit_price' => $price, 'is_active' => true,
        ]);
        if ($quantity !== null) {
            StockLevel::create(['product_id' => $product->id, 'quantity' => $quantity, 'version' => 1, 'counted_by' => $this->user->id, 'counted_at' => now()]);
        }

        return $product;
    }

    private function layout(): void
    {
        $this->product('B-100', 'Magazijn', '10', '2.5000', '4');
        $this->product('B-500', 'Magazijn', '10', '1.0000', null);
        $this->product('B-200', 'Magazijn', '2', '3.2332', '10', ['barcode' => '0012345678905']);
        $this->product('B-300', 'Magazijn', '06', null, '5.125');
        $this->product('W-1', 'Bestelwagen 1', null, '9.0000', null);
        $this->product('Z-1', null, null, '1.0000', '2', ['name' => '=1+1']);
    }

    /** @return array{path: string, sheets: array<string, list<array>>} */
    private function export(string $scope): array
    {
        $path = $this->actingAs($this->user)->get("/api/v1/magazijn/export?scope=$scope")->assertOk()->baseResponse->getFile()->getPathname();
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return ['path' => $path, 'sheets' => $sheets];
    }

    private function blank(mixed $value): bool
    {
        return $value === null || $value === '';
    }

    private function label(array $row): ?string
    {
        return ! $this->blank($row[2] ?? null) ? $row[2] : ($row[0] ?? null);
    }

    /** @param list<array> $rows */
    private function labels(array $rows): array
    {
        return array_map(fn (array $r) => $this->label($r), array_slice($rows, 4));
    }

    public function test_the_first_sheet_has_title_subtitle_and_exact_header(): void
    {
        $this->layout();
        $sheets = $this->export('all')['sheets'];

        $this->assertSame(['Inventaris 2026', 'Tellingen'], array_keys($sheets));
        $rows = $sheets['Inventaris 2026'];
        $this->assertSame('Electro Bertels · Inventaris 2026', $rows[0][0]);
        $this->assertSame('Geëxporteerd 22-12-2026 14:05 · 6 artikelen', $rows[1][0]);
        $this->assertSame([], array_filter($rows[2], fn ($v) => ! $this->blank($v)));
        $this->assertSame(self::HEADER, $rows[3]);
    }

    public function test_subtitle_says_when_only_counted_articles_are_exported(): void
    {
        $this->layout();
        $rows = $this->export('counted')['sheets']['Inventaris 2026'];

        $this->assertSame('Geëxporteerd 22-12-2026 14:05 · 4 artikelen · alleen getelde artikelen', $rows[1][0]);
    }

    public function test_rows_are_grouped_by_warehouse_in_natural_position_order_with_subtotals_and_a_grand_total(): void
    {
        $this->layout();
        $rows = $this->export('all')['sheets']['Inventaris 2026'];

        $this->assertSame([
            'W-1', 'Subtotaal Bestelwagen 1',
            'B-200', 'B-300', 'B-100', 'B-500', 'Subtotaal Magazijn',
            'Z-1', 'Subtotaal Zonder magazijn',
            'TOTAAL',
        ], $this->labels($rows));

        $byLabel = collect(array_slice($rows, 4))->keyBy(fn ($r) => $this->label($r));
        $this->assertSame('Bestelwagen 1', $byLabel['W-1'][0]);
        $this->assertSame('Zonder magazijn', $byLabel['Z-1'][0]);
        $this->assertEqualsWithDelta(0, $byLabel['Subtotaal Bestelwagen 1'][7], 0.00001);
        $this->assertEqualsWithDelta(42.332, $byLabel['Subtotaal Magazijn'][7], 0.00001);
        $this->assertEqualsWithDelta(2, $byLabel['Subtotaal Zonder magazijn'][7], 0.00001);
        $this->assertEqualsWithDelta(44.332, $byLabel['TOTAAL'][7], 0.00001);
    }

    public function test_a_row_carries_price_quantity_total_unit_and_who_counted(): void
    {
        $this->layout();
        $rows = collect($this->export('all')['sheets']['Inventaris 2026'])->keyBy(fn ($r) => $r[2] ?? null);

        $row = $rows['B-200'];
        $this->assertSame(['Magazijn', '2', 'B-200', '0012345678905', 'Artikel B-200'], array_slice($row, 0, 5));
        $this->assertEqualsWithDelta(3.2332, $row[5], 0.000001);
        $this->assertEqualsWithDelta(10, $row[6], 0.000001);
        $this->assertEqualsWithDelta(32.332, $row[7], 0.000001);
        $this->assertSame(['st', 'Jan'], [$row[8], $row[9]]);
        $this->assertSame('2026-12-22 14:05', $row[10]->format('Y-m-d H:i'));
        $this->assertEqualsWithDelta(5.125, $rows['B-300'][6], 0.000001, 'up to three decimals');
    }

    public function test_an_article_without_position_in_cafca_leaves_positie_empty(): void
    {
        // Without a CAFCA position the mirror keeps the warehouse name in `location` (the app shows it).
        $product = $this->product('G-1', 'Garage & oud magazijn', 'Garage & oud magazijn', '4.6280', null);
        app(StockCounter::class)->record($product, $this->user, '3', 0, (string) Str::uuid());

        $sheets = $this->export('all')['sheets'];
        $row = collect($sheets['Inventaris 2026'])->firstWhere(2, 'G-1');
        $this->assertSame('Garage & oud magazijn', $row[0]);
        $this->assertTrue($this->blank($row[1]), 'Positie stays empty');
        $count = collect($sheets['Tellingen'])->firstWhere(3, 'G-1');
        $this->assertSame('Garage & oud magazijn', $count[1]);
        $this->assertTrue($this->blank($count[2]), 'Positie stays empty in Tellingen too');
    }

    public function test_uncounted_and_unpriced_rows_leave_quantity_and_total_empty(): void
    {
        $this->layout();
        $rows = collect($this->export('all')['sheets']['Inventaris 2026'])->keyBy(fn ($r) => $r[2] ?? null);

        $this->assertEqualsWithDelta(1, $rows['B-500'][5], 0.000001);
        foreach ([6, 7, 9, 10] as $i) {
            $this->assertTrue($this->blank($rows['B-500'][$i] ?? null), "B-500 column $i must be empty");
        }
        $this->assertTrue($this->blank($rows['B-300'][5] ?? null));
        $this->assertTrue($this->blank($rows['B-300'][7] ?? null), 'no price, no total');
    }

    public function test_scope_counted_leaves_out_uncounted_products_and_empty_groups(): void
    {
        $this->layout();
        $labels = $this->labels($this->export('counted')['sheets']['Inventaris 2026']);

        $this->assertSame(['B-200', 'B-300', 'B-100', 'Subtotaal Magazijn', 'Z-1', 'Subtotaal Zonder magazijn', 'TOTAAL'], $labels);
    }

    public function test_the_price_comes_from_the_sync_costprice_and_the_app_does_not_get_it(): void
    {
        FakeCafca::use();
        app(ProductMirror::class)->sync();

        $this->assertSame('3.2332', Product::firstWhere('reference', 'ARM-LED-400')->unit_price);
        $this->assertSame('1.5000', Product::firstWhere('reference', 'KAB-XVB-3G25')->unit_price);
        $this->assertNull(Product::firstWhere('reference', 'WAR-IP68-5P')->unit_price, 'no costprice');
        $this->assertNull(Product::firstWhere('reference', 'GEREED-100')->unit_price, 'empty costprice');

        $json = $this->actingAs($this->user)->getJson('/api/v1/magazijn/products?search=ARM-LED')->assertOk()->json('data.0');
        $this->assertArrayNotHasKey('unit_price', $json);
        $this->assertStringNotContainsString('3.2332', json_encode($json));
    }

    public function test_a_price_change_in_cafca_reaches_the_mirror(): void
    {
        FakeCafca::use();
        app(ProductMirror::class)->sync();
        (new \PDO('sqlite:'.config('database.connections.fake_cafca.database')))->exec("update stock set costprice = 4.5 where call_id like 'ARM-LED%'");
        app(ProductMirror::class)->sync();

        $this->assertSame('4.5000', Product::firstWhere('reference', 'ARM-LED-400')->unit_price);
    }

    public function test_the_file_never_contains_formulas_and_keeps_numbers_as_values(): void
    {
        $this->layout();
        $path = $this->export('all')['path'];
        $zip = new ZipArchive;
        $zip->open($path);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_starts_with($zip->getNameIndex($i), 'xl/worksheets/')) {
                $this->assertStringNotContainsString('<f>', $zip->getFromIndex($i));
                $this->assertStringNotContainsString('<f ', $zip->getFromIndex($i));
            }
        }
        $zip->close();

        $rows = collect($this->export('all')['sheets']['Inventaris 2026'])->keyBy(fn ($r) => $r[2] ?? null);
        $this->assertSame('=1+1', $rows['Z-1'][4]);
    }

    public function test_the_header_is_styled_frozen_and_filtered_with_a_euro_format(): void
    {
        $this->layout();
        $zip = new ZipArchive;
        $zip->open($this->export('all')['path']);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $styles = $zip->getFromName('xl/styles.xml');
        $workbook = $zip->getFromName('xl/workbook.xml');
        $zip->close();

        $this->assertMatchesRegularExpression('/<pane [^>]*ySplit="4"[^>]*state="frozen"|<pane [^>]*state="frozen"[^>]*ySplit="4"/', $sheet);
        $this->assertStringContainsString('<autoFilter ref="A4:K', $sheet);
        $this->assertStringContainsString('<b/>', $styles);
        $this->assertStringContainsString('<patternFill patternType="solid">', $styles);
        $this->assertStringContainsString('€', $styles);
        $this->assertStringContainsString('#,##0.00', $styles);
        $this->assertStringContainsString('_xlnm._FilterDatabase', $workbook);
    }

    public function test_the_tellingen_sheet_lists_every_count_newest_first(): void
    {
        $product = $this->product('B-200', 'Magazijn', '2', '3.2332', '10', ['barcode' => '0012345678905']);
        $other = User::factory()->create(['name' => 'Lien', 'is_active' => true, 'organization_id' => $this->user->organization_id]);
        foreach ([[$this->user, null, '4', '2026-12-20 09:00:00'], [$other, '4', '10', '2026-12-21 10:30:00']] as [$by, $previous, $quantity, $at]) {
            $count = new StockCount(['product_id' => $product->id, 'user_id' => $by->id, 'client_uuid' => (string) Str::uuid(), 'previous_quantity' => $previous, 'quantity' => $quantity]);
            $count->created_at = $at;
            $count->save();
        }

        $rows = $this->export('all')['sheets']['Tellingen'];

        $this->assertSame(['Datum', 'Magazijn', 'Positie', 'Artikelnummer', 'Barcode', 'Omschrijving', 'Vorige', 'Nieuw', 'Verschil', 'Gebruiker'], $rows[0]);
        $this->assertCount(3, $rows);
        $this->assertSame('2026-12-21 10:30', $rows[1][0]->format('Y-m-d H:i'));
        $this->assertSame(['Magazijn', '2', 'B-200', '0012345678905', 'Artikel B-200'], array_slice($rows[1], 1, 5));
        $this->assertEquals([4, 10, 6, 'Lien'], array_slice($rows[1], 6));
        $this->assertSame('2026-12-20 09:00', $rows[2][0]->format('Y-m-d H:i'));
        $this->assertTrue($this->blank($rows[2][6] ?? null), 'first count has no previous quantity');
        $this->assertEquals([4, 4, 'Jan'], [$rows[2][7], $rows[2][8], $rows[2][9]]);
    }

    public function test_the_tellingen_sheet_is_frozen_and_filtered(): void
    {
        $this->layout();
        $zip = new ZipArchive;
        $zip->open($this->export('all')['path']);
        $sheet = $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();

        $this->assertMatchesRegularExpression('/<pane [^>]*ySplit="1"/', $sheet);
        $this->assertStringContainsString('<autoFilter ref="A1:J', $sheet);
    }

    public function test_the_unit_price_migration_is_additive_and_reversible(): void
    {
        $this->assertTrue(Schema::hasColumn('magazijn_products', 'unit_price'));
        $migration = require base_path('Modules/Magazijn/database/migrations/2026_12_22_200000_add_unit_price_to_magazijn_products.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('magazijn_products', 'unit_price'));
        $this->assertTrue(Schema::hasColumn('magazijn_products', 'reference'), 'the rest of the table stays');

        $migration->up();
        $this->assertTrue(Schema::hasColumn('magazijn_products', 'unit_price'));
    }
}

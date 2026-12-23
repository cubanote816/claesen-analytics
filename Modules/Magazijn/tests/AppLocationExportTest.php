<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

/** KNX-83 S6: the Excel shows the effective location and marks the app-assigned cells. */
class AppLocationExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['is_active' => true, 'organization_id' => BertelsAccess::organization()->id]);
        $this->travelTo(now()->setDate(2026, 12, 23)->setTime(10, 0));
        $this->make('CAF-1', 'Magazijn', 'B-01', 'B-01');
        $this->make('APP-1', 'Magazijn', null, 'Magazijn', ['app_warehouse' => 'Bestelwagen 1', 'app_position' => 'Rek 7', 'app_location_by' => $this->user->id, 'app_location_at' => now()]);
        $this->make('NONE-1', 'Magazijn', null, 'Magazijn');
    }

    private function make(string $reference, string $warehouse, ?string $cafcaPosition, string $location, array $extra = []): Product
    {
        return Product::create($extra + [
            'cafca_id' => "$reference-1", 'reference' => $reference, 'name' => "Artikel $reference", 'unit' => 'st',
            'warehouse' => $warehouse, 'location' => $location, 'cafca_position' => $cafcaPosition, 'is_active' => true,
        ]);
    }

    /** @return array{path: string, rows: list<array>} */
    private function export(): array
    {
        $path = $this->actingAs($this->user)->get('/api/v1/magazijn/export?scope=all')->assertOk()->baseResponse->getFile()->getPathname();
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            if ($sheet->getName() === 'Inventaris 2026') {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }
        }
        $reader->close();

        return ['path' => $path, 'rows' => $rows];
    }

    /** The background colour (rgb) of a cell of sheet 1, or null when it has none (or is not written). */
    private function fill(string $path, string $cell): ?string
    {
        $zip = new ZipArchive;
        $zip->open($path);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $styles = simplexml_load_string($zip->getFromName('xl/styles.xml'));
        $zip->close();

        if (preg_match('/<c r="'.$cell.'"[^>]*?\bs="(\d+)"/', $sheet, $m) !== 1) {
            return null; // an empty cell without any style is not written
        }
        $xf = $styles->cellXfs->xf[(int) $m[1]];
        $fill = $styles->fills->fill[(int) $xf['fillId']];

        return isset($fill->patternFill->fgColor) ? (string) $fill->patternFill->fgColor['rgb'] : null;
    }

    private function rowOf(array $rows, string $reference): int
    {
        foreach ($rows as $i => $row) {
            if (($row[2] ?? null) === $reference) {
                return $i + 1;
            }
        }
        $this->fail("row $reference not found");
    }

    public function test_an_app_location_shows_as_the_magazijn_and_positie_of_the_row(): void
    {
        $all = $this->export()['rows'];
        $rows = collect($all)->keyBy(fn ($r) => $r[2] ?? null);

        $this->assertSame(['Bestelwagen 1', 'Rek 7'], [$rows['APP-1'][0], $rows['APP-1'][1]]);
        $this->assertSame(['Magazijn', 'B-01'], [$rows['CAF-1'][0], $rows['CAF-1'][1]]);
        $this->assertSame('Magazijn', $rows['NONE-1'][0]);
        $this->assertTrue(($rows['NONE-1'][1] ?? '') === '', 'no position, as before');
        $this->assertContains('Subtotaal Bestelwagen 1', array_column($all, 0));
    }

    public function test_only_the_app_assigned_cells_get_the_amber_fill(): void
    {
        $export = $this->export();
        $app = $this->rowOf($export['rows'], 'APP-1');

        $amber = $this->fill($export['path'], "A$app");
        $this->assertNotNull($amber);
        $this->assertSame($amber, $this->fill($export['path'], "B$app"));
        $this->assertMatchesRegularExpression('/^(FF)?[EF][0-9A-F]{5}$/i', $amber, 'a light colour');
        $this->assertNotSame($amber, $this->fill($export['path'], "C$app"), 'only Magazijn and Positie');

        foreach (['CAF-1', 'NONE-1'] as $reference) {
            $row = $this->rowOf($export['rows'], $reference);
            $this->assertNotSame($amber, $this->fill($export['path'], "A$row"));
            $this->assertNotSame($amber, $this->fill($export['path'], "B$row"));
        }
    }

    public function test_a_legend_line_sits_under_the_subtitle_and_the_header_stays_on_row_4(): void
    {
        $rows = $this->export()['rows'];

        $this->assertSame('Oranje = locatie toegewezen in de app, nog niet in CAFCA', $rows[2][0]);
        $this->assertSame('Magazijn', $rows[3][0]);
        $this->assertSame('Positie', $rows[3][1]);
    }

    public function test_without_app_locations_there_is_no_legend_and_no_amber(): void
    {
        Product::where('reference', 'APP-1')->update(['app_warehouse' => null, 'app_position' => null]);

        $export = $this->export();
        $this->assertSame([], array_filter($export['rows'][2], fn ($v) => $v !== null && $v !== ''));
    }

    public function test_the_export_stays_free_of_formulas(): void
    {
        $zip = new ZipArchive;
        $zip->open($this->export()['path']);
        $this->assertStringNotContainsString('<f>', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
    }
}

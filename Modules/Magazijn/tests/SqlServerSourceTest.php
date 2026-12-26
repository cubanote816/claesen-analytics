<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Cafca\CafcaProductSource;
use Modules\Magazijn\Cafca\SqlServerCafcaProductSource;
use Tests\TestCase;

/** SQLite en lugar de SQL Server: comprueba consultas, mapeo y bloqueo de escritura, no el driver. */
class SqlServerSourceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeCafca::use();
    }

    private function source(int $chunk = 500): SqlServerCafcaProductSource
    {
        app(CafcaProductSource::class); // registra la conexión magazijn_cafca

        return new SqlServerCafcaProductSource(DB::connection('magazijn_cafca'), config('magazijn.barcode_column'), $chunk);
    }

    public function test_reads_every_active_product_once_across_pages(): void
    {
        foreach ([2, 7, 500] as $chunk) {
            $ids = array_column(iterator_to_array($this->source($chunk)->all(), false), 'cafcaId');
            $this->assertSame(['10001-1', '10006-1', '10008-1', '10015-1', '10016-1', '10100-1', '10100-2'], $ids);
        }
    }

    public function test_maps_locations_with_the_preferred_one_first(): void
    {
        $cable = $this->source()->findByBarcodes(['2900000001060'])[0];
        $this->assertSame(['Magazijn', 'C-09-1', 'Bestelwagen 1, C-01-1'], [$cable->warehouse, $cable->location, collect(explode(', ', $cable->otherLocations))->sort()->implode(', ')]);

        $lamp = $this->source()->search('ARM-LED', 5)[0];
        $this->assertSame(['2900000001015', 'Lumtec', 'A-01-3', null], [$lamp->barcode, $lamp->brand, $lamp->location, $lamp->otherLocations]);
        $this->assertNull($this->source()->search('gietmof', 5)[0]->location);
    }

    public function test_search_by_name_words_id_and_reference(): void
    {
        $ids = fn (string $term, int $limit = 30) => array_column($this->source()->search($term, $limit), 'cafcaId');

        $this->assertSame(['10100-1', '10008-1'], $ids('16 kabel'), 'todas las palabras, sin código primero');
        $this->assertSame(['10001-1'], $ids('10001'));
        $this->assertSame(['10100-2', '10100-1'], $ids('10100'));
        $this->assertSame(['10100-1'], $ids('10100-1'));
        $this->assertSame(['10008-1'], $ids('exvb-4'));
        $this->assertSame([], $ids('oud artikel'), 'inactivo');
        $this->assertSame([], $ids('%%'));
        $this->assertSame([], $ids('[a-z]'));
        $this->assertCount(1, $ids('kabel', 1));
    }

    /** KNX-77 S12: the EAN-13 lives in `stock.ref`; `call_id2` holds something else, so a wrong column is noticed. */
    public function test_the_default_barcode_column_is_ref_and_not_call_id2(): void
    {
        $this->assertSame('ref', config('magazijn.barcode_column'));
        $this->assertSame('10006-1', $this->source()->findByBarcodes(['2900000001060'])[0]->cafcaId);
        $this->assertSame([], (new SqlServerCafcaProductSource(DB::connection('magazijn_cafca'), 'call_id2'))->findByBarcodes(['2900000001060']));
    }

    public function test_writes_are_blocked(): void
    {
        $this->source();
        $this->expectException(\LogicException::class);
        DB::connection('magazijn_cafca')->table('stock')->where('art_id', 10001)->update(['call_id' => 'X']);
    }
}

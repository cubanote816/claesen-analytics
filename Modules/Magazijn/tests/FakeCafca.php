<?php

namespace Modules\Magazijn\Tests;

use PDO;

/**
 * Un CAFCA de mentira en SQLite con los mismos nombres de tablas y columnas. Datos inventados.
 * Como en el CAFCA real (KNX-77 S12), el EAN-13 está en `stock.ref`; `call_id2` guarda otra cosa.
 */
final class FakeCafca
{
    public static function create(string $path): void
    {
        @unlink($path);
        $db = new PDO("sqlite:$path");
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('create table stock (art_id integer, art_type integer, call_id text, call_id2 text, ref text, descr_l1 text, unit text, vendor_id integer, fl_active integer, costprice real)');
        $db->exec('create table vendor (id integer, vendor text)');
        $db->exec('create table location (id integer, location text)');
        $db->exec('create table stock_location (art_id integer, art_type integer, location_id integer, position text, fl_prefered integer, fl_default integer)');
        $db->exec("insert into vendor values (1, 'Lumtec'), (2, 'Kabelpro')");
        $db->exec("insert into location values (1, 'Magazijn'), (2, 'Bestelwagen 1')");

        $stock = [
            [10001, 1, 'ARM-LED-400   ', 'INT-10001-1', '2900000001015', 'Led-armatuur sportveld 400 W', 'st', 1, 1, 3.2332],
            [10006, 1, 'KAB-XVB-3G25', 'INT-10006-1', '2900000001060', 'Kabel XVB 3G2,5 mm²', 'm', 2, null, 1.5],
            [10008, 1, 'KAB-EXVB-4X16', 'INT-10008-1', '2900000001084', 'Grondkabel EXVB 4x16 mm²', 'm', 2, 1, 12.75],
            [10015, 1, 'MOF-GIET-16', 'INT-10015-1', '2900000001152', 'Gietmof tot 16 mm²', 'st', 2, 1, 0.5],
            [10016, 1, 'WAR-IP68-5P', 'INT-10016-1', '2900000001152', 'Connector IP68, 5-polig', 'st', 2, 1, null],
            [10100, 1, 'KAB-SCH-16', 'INT-10100-1', null, 'Kabelschoen 16 mm², M8', 'st', 2, 1, 0],
            // mismo número, otro tipo de artículo
            [10100, 2, 'GEREED-100', 'INT-10100-2', '', 'Kabelschaar', 'st', null, 1, ''],
            [10200, 1, 'OUD-1', 'INT-10200-1', '111', 'Oud artikel', 'st', null, 0, 9.99],
        ];
        $insert = $db->prepare('insert into stock values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($stock as $row) {
            $insert->execute($row);
        }

        $places = [
            [10001, 1, 1, 'A-01-3', 1, 0],
            [10006, 1, 1, 'C-01-1', 0, 0], [10006, 1, 1, 'C-09-1', 1, 0], [10006, 1, 2, '', 0, 0],
            [10008, 1, 1, 'C-02-1', 0, 1], [10100, 1, 1, 'C-04-2', 0, 0], [10100, 2, 1, 'G-01-1', 0, 0],
        ];
        $insert = $db->prepare('insert into stock_location values (?, ?, ?, ?, ?, ?)');
        foreach ($places as $row) {
            $insert->execute($row);
        }
    }

    /** Deja la configuración del módulo apuntando a este CAFCA. */
    public static function use(): void
    {
        $path = sys_get_temp_dir().'/magazijn-fake-cafca-'.getmypid().'.sqlite';
        self::create($path);
        config([
            'database.connections.fake_cafca' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => ''],
            'magazijn.cafca_connection' => 'fake_cafca',
        ]);
    }
}

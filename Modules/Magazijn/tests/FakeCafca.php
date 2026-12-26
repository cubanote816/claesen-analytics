<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Support\Facades\DB;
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
        $db->exec('create table stock (art_id integer, art_type integer, call_id text, call_id2 text, ref text, descr_l1 text, unit text, vendor_id integer, fl_active integer, costprice real, supp_ref text)');
        $db->exec('create table vendor (id integer, vendor text)');
        $db->exec('create table location (id integer, location text)');
        // KNX-85: the columns of the real tables a stock-take touches (docs/vint schema + read-only probe L2/L5)
        $db->exec('create table stock_location (art_id integer not null, art_type integer not null, location_id integer not null, position text not null, fl_prefered integer, fl_default integer, qty_on_stock real, qty_on_reservation real, ts_crea text, user_crea text, ts_modif text, user_modif text, primary key (art_id, art_type, location_id, position))');
        $db->exec('create table stock_history (id integer not null primary key, art_id integer, art_type integer, costprice real, current_quantity real, [date] text, document_date text, document_id text, location_id integer, position text, project_id_source text, project_id_target text, quantity real, relation_id integer, source integer, supplier_id integer, ts_crea text, ts_modif text, [user] text, user_crea text, user_modif text)');
        // Stands for CAFCASYSTEM.CAFCA.[user]; `password` is here so a test can prove it is never selected
        $db->exec('create table cafca_user (login text, email text, fl_active integer, password text)');
        $db->exec("insert into vendor values (1, 'Lumtec'), (2, 'Kabelpro')");
        $db->exec("insert into location values (1, 'Magazijn'), (2, 'Bestelwagen 1')");

        $stock = [
            [10001, 1, 'ARM-LED-400   ', 'INT-10001-1', '2900000001015', 'Led-armatuur sportveld 400 W', 'st', 1, 1, 3.2332, 'LT-400W-S'],
            [10006, 1, 'KAB-XVB-3G25', 'INT-10006-1', '2900000001060', 'Kabel XVB 3G2,5 mm²', 'm', 2, null, 1.5, null],
            [10008, 1, 'KAB-EXVB-4X16', 'INT-10008-1', '2900000001084', 'Grondkabel EXVB 4x16 mm²', 'm', 2, 1, 12.75, null],
            [10015, 1, 'MOF-GIET-16', 'INT-10015-1', '2900000001152', 'Gietmof tot 16 mm²', 'st', 2, 1, 0.5, null],
            [10016, 1, 'WAR-IP68-5P', 'INT-10016-1', '2900000001152', 'Connector IP68, 5-polig', 'st', 2, 1, null, null],
            [10100, 1, 'KAB-SCH-16', 'INT-10100-1', null, 'Kabelschoen 16 mm², M8', 'st', 2, 1, 0, null],
            // mismo número, otro tipo de artículo
            [10100, 2, 'GEREED-100', 'INT-10100-2', '', 'Kabelschaar', 'st', null, 1, '', null],
            [10200, 1, 'OUD-1', 'INT-10200-1', '111', 'Oud artikel', 'st', null, 0, 9.99, null],
        ];
        $insert = $db->prepare('insert into stock values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($stock as $row) {
            $insert->execute($row);
        }

        $places = [
            [10001, 1, 1, 'A-01-3', 1, 0, 5],
            [10006, 1, 1, 'C-01-1', 0, 0, 1], [10006, 1, 1, 'C-09-1', 1, 0, 2], [10006, 1, 2, '', 0, 0, 3],
            [10008, 1, 1, 'C-02-1', 0, 1, 12.5], [10100, 1, 1, 'C-04-2', 0, 0, 3], [10100, 2, 1, 'G-01-1', 0, 0, 0],
        ];
        $insert = $db->prepare('insert into stock_location (art_id, art_type, location_id, position, fl_prefered, fl_default, qty_on_stock) values (?, ?, ?, ?, ?, ?, ?)');
        foreach ($places as $row) {
            $insert->execute($row);
        }

        // An old stock-take of CAFCA (source 11, signed HG) and a later movement of 10008 (source 1)
        $db->exec("insert into stock_history (id, art_id, art_type, current_quantity, [date], location_id, position, quantity, source, ts_crea, [user], user_crea) values
            (100, 10001, 1, 5, '2026-12-01 09:00:00', 1, 'A-01-3', 0, 11, '2026-12-01 09:00:00', 'HG', 'HG'),
            (120, 10008, 1, 12.5, '2026-12-02 10:00:00', 1, 'C-02-1', -2, 1, '2026-12-02 10:00:00', 'HG', 'HG')");

        $users = [
            ['HG', 'lien@bertels.test', 1], ['OLD', 'old@bertels.test', 0], ['AA', 'dup@bertels.test', 1], ['BB', 'DUP@bertels.test', 1],
            ['WAYTOOLONGLOGIN1', 'long@bertels.test', 1], ['  ', 'blank@bertels.test', 1], ['JP', 'Jan.Peeters@Bertels.test', 1],
        ];
        $insert = $db->prepare("insert into cafca_user values (?, ?, ?, 'SECRET-HASH')");
        foreach ($users as $row) {
            $insert->execute($row);
        }
    }

    /**
     * MAG-23: adds one row to the fake `stock_history` (a test of the incremental read; the base rows 100 and 120 stay
     * as they are because the write-back tests count on the next id being 121).
     *
     * @param  array<string, mixed>  $row  at least `id`, `art_id`, `source`, `date`; `user` is the login
     */
    public static function history(array $row): void
    {
        $row += ['art_type' => 1, 'quantity' => 0, 'current_quantity' => 0, 'location_id' => 1, 'position' => 'A-01-3'];
        DB::connection('fake_cafca')->table('stock_history')->insert($row);
    }

    /** Deja la configuración del módulo apuntando a este CAFCA. */
    public static function use(): void
    {
        $path = sys_get_temp_dir().'/magazijn-fake-cafca-'.getmypid().'.sqlite';
        self::create($path);
        config([
            'database.connections.fake_cafca' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => ''],
            'magazijn.cafca_connection' => 'fake_cafca',
            // KNX-85: the CAFCASYSTEM user table of the fake lives in the same file
            'magazijn.cafca_writeback.user_table' => 'cafca_user',
        ]);
    }
}

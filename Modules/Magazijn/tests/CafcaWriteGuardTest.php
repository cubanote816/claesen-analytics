<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Magazijn\Services\CafcaWriteBack;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** KNX-85 S6.4: the statement allowlist of the write connection. Anything else never reaches the server. */
class CafcaWriteGuardTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    /** The exact templates of S6.4 + 5b for SQL Server, spelled out here on purpose. */
    private const SQLSRV = [
        'SELECT qty_on_stock FROM stock_location WITH (UPDLOCK, ROWLOCK) WHERE art_id = ? AND art_type = ? AND location_id = ? AND position = ?',
        'SELECT COUNT(*) FROM stock_location WITH (UPDLOCK, HOLDLOCK) WHERE art_id = ? AND art_type = ?',
        'SELECT COUNT(*) FROM stock_history WITH (UPDLOCK, HOLDLOCK) WHERE art_id = ? AND art_type = ? AND ts_crea > ?',
        'SELECT ISNULL(MAX(id), 0) + 1 FROM stock_history WITH (UPDLOCK, HOLDLOCK)',
        'SELECT costprice FROM stock WHERE art_id = ? AND art_type = ?',
        "INSERT INTO stock_history (id, art_id, art_type, source, quantity, current_quantity, costprice, location_id, position, [date], document_date, document_id, project_id_source, project_id_target, supplier_id, ts_crea, ts_modif, [user], user_crea, user_modif) VALUES (?, ?, ?, 11, 0, ?, ?, ?, ?, ?, ?, '', '', '', 0, ?, ?, ?, ?, ?)",
        'UPDATE stock_location SET qty_on_stock = ?, user_modif = ?, ts_modif = ? WHERE art_id = ? AND art_type = ? AND location_id = ? AND position = ?',
        'INSERT INTO stock_location (art_id, art_type, location_id, position, qty_on_stock, fl_default, fl_prefered, user_modif, ts_modif) VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?)',
        'SELECT id FROM location WHERE location = ?',
        'SET XACT_ABORT ON',
        'SET LOCK_TIMEOUT 5000',
        'BEGIN TRANSACTION', 'COMMIT TRANSACTION', 'ROLLBACK TRANSACTION',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
    }

    public function test_the_sql_server_allowlist_is_exactly_the_approved_templates(): void
    {
        $this->assertSame(self::SQLSRV, CafcaWriteBack::allowedStatements('sqlsrv'));
        foreach (self::SQLSRV as $sql) {
            $this->assertTrue(CafcaWriteBack::isAllowed($sql, 'sqlsrv'), $sql);
            $this->assertTrue(CafcaWriteBack::isAllowed('  '.str_replace(' ', "\n\t  ", $sql)."\n", 'sqlsrv'), 'whitespace is normalised: '.$sql);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function forbidden(): iterable
    {
        yield 'delete' => ['DELETE FROM stock_history'];
        yield 'delete a location' => ['DELETE FROM stock_location WHERE art_id = ?'];
        yield 'update another column' => ['UPDATE stock_location SET fl_default = ? WHERE art_id = ? AND art_type = ? AND location_id = ? AND position = ?'];
        yield 'update without where' => ['UPDATE stock_location SET qty_on_stock = ?, user_modif = ?, ts_modif = ?'];
        yield 'update another table' => ['UPDATE stock SET costprice = ?'];
        yield 'select another table' => ['SELECT login, password FROM CAFCASYSTEM.CAFCA.[user]'];
        yield 'select star' => ['SELECT * FROM stock_location'];
        yield 'select with an extra condition' => ['SELECT qty_on_stock FROM stock_location WITH (UPDLOCK, ROWLOCK) WHERE art_id = ? OR 1 = 1'];
        yield 'two statements' => ['SELECT id FROM location WHERE location = ?; DELETE FROM stock_history'];
        yield 'insert another source' => ["INSERT INTO stock_history (id, art_id, art_type, source, quantity, current_quantity, costprice, location_id, position, [date], document_date, document_id, project_id_source, project_id_target, supplier_id, ts_crea, ts_modif, [user], user_crea, user_modif) VALUES (?, ?, ?, 1, 0, ?, ?, ?, ?, ?, ?, '', '', '', 0, ?, ?, ?, ?, ?)"];
        yield 'insert the old short stock-take shape' => ['INSERT INTO stock_history (id, art_id, art_type, source, quantity, current_quantity, location_id, position, [date], ts_crea, [user], user_crea) VALUES (?, ?, ?, 11, 0, ?, ?, ?, ?, ?, ?, ?)'];
        yield 'select costprice with another condition' => ['SELECT costprice FROM stock WHERE art_id = ? OR 1 = 1'];
        yield 'insert another table' => ['INSERT INTO stock (art_id) VALUES (?)'];
        yield 'insert a flagged location' => ['INSERT INTO stock_location (art_id, art_type, location_id, position, qty_on_stock, fl_default, fl_prefered, user_modif, ts_modif) VALUES (?, ?, ?, ?, ?, 1, 1, ?, ?)'];
        yield 'drop' => ['DROP TABLE stock_history'];
        yield 'truncate' => ['TRUNCATE TABLE stock_history'];
        yield 'exec' => ['EXEC xp_cmdshell \'dir\''];
        yield 'another lock timeout' => ['SET LOCK_TIMEOUT 0'];
        yield 'empty' => [''];
    }

    #[DataProvider('forbidden')]
    public function test_everything_else_is_forbidden(string $sql): void
    {
        $this->assertFalse(CafcaWriteBack::isAllowed($sql, 'sqlsrv'), $sql);
        $this->assertFalse(CafcaWriteBack::isAllowed($sql, 'sqlite'), $sql);
    }

    public function test_the_set_statements_exist_only_on_sql_server(): void
    {
        $this->assertFalse(CafcaWriteBack::isAllowed('SET XACT_ABORT ON', 'sqlite'));
        $this->assertNotContains('SET LOCK_TIMEOUT 5000', CafcaWriteBack::allowedStatements('sqlite'));
    }

    public function test_the_live_connection_blocks_other_sql_before_it_reaches_the_server(): void
    {
        $this->switchOn();
        $connection = app(CafcaWriteBack::class)->connection();
        $before = $this->snapshot();

        foreach ([
            fn () => $connection->delete('delete from stock_history'),
            fn () => $connection->update('update stock_location set fl_default = 1'),
            fn () => $connection->select('select * from stock'),
            fn () => $connection->select('select password from cafca_user'),
            fn () => $connection->table('stock_location')->where('art_id', 10001)->delete(),
            fn () => $connection->unprepared('drop table stock_history'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('A statement outside the allowlist ran.');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('CAFCA', $e->getMessage());
            }
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_the_write_connection_is_a_copy_of_the_configured_cafca_connection_created_only_with_the_switch_on(): void
    {
        $this->assertFalse($this->writeConnectionWasCreated());
        $this->assertNull(config('database.connections.magazijn_cafca_write'));

        $this->switchOn();
        app(CafcaWriteBack::class)->connection();

        $this->assertSame(config('database.connections.fake_cafca'), config('database.connections.magazijn_cafca_write'));
        $this->assertTrue($this->writeConnectionWasCreated());
    }
}

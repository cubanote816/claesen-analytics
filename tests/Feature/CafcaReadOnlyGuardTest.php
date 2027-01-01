<?php

namespace Tests\Feature;

use App\Database\CafcaWriteAttemptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class CafcaReadOnlyGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Unreachable host: the guard must throw before any PDO connection.
        config(['database.connections.cafca_probe' => [
            'driver' => 'sqlsrv',
            'host' => '127.0.0.1',
            'port' => '1',
            'database' => 'probe',
            'username' => 'x',
            'password' => 'x',
            'login_timeout' => 1,
            'prefix' => '',
        ]]);
        DB::purge('cafca_probe');
    }

    private function probe()
    {
        return DB::connection('cafca_probe');
    }

    private function assertBlocked(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected CafcaWriteAttemptException');
        } catch (CafcaWriteAttemptException $e) {
            $this->assertStringContainsString('cafca_probe', $e->getMessage());
        }
    }

    public function test_query_builder_insert_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->table('t')->insert(['a' => 1]));
    }

    public function test_query_builder_update_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->table('t')->where('id', 1)->update(['a' => 1]));
    }

    public function test_query_builder_delete_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->table('t')->where('id', 1)->delete());
    }

    public function test_eloquent_static_insert_is_blocked(): void
    {
        $model = new class extends Model
        {
            protected $connection = 'cafca_probe';

            protected $table = 't';
        };

        $this->assertBlocked(fn () => $model::insert(['a' => 1]));
    }

    public function test_statement_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->statement('update t set a = 1'));
    }

    public function test_affecting_statement_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->affectingStatement('delete from t'));
    }

    public function test_unprepared_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->unprepared('drop table t'));
    }

    public function test_raw_select_with_delete_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->select('DELETE FROM x'));
    }

    public function test_select_into_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->select('select * into [t2] from [t]'));
    }

    public function test_cte_delete_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->select('WITH c AS (select 1 a) DELETE FROM t'));
    }

    public function test_multi_statement_without_semicolon_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->select('SELECT 1 DELETE FROM t'));
    }

    public function test_semicolon_drop_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->select('SELECT 1; DROP TABLE t'));
    }

    public function test_comment_hidden_delete_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->select('/* select */ delete from t'));
    }

    public function test_empty_sql_is_blocked(): void
    {
        $this->assertBlocked(fn () => $this->probe()->select(''));
    }

    public function test_block_is_logged_as_critical_without_bindings(): void
    {
        Log::shouldReceive('critical')->once()->withArgs(function ($message, $context = []) {
            return str_contains($message, 'cafca_probe') && ! str_contains(json_encode($context), 'secret-binding');
        });

        $this->assertBlocked(fn () => $this->probe()->statement('delete from t where a = ?', ['secret-binding']));
    }

    public function test_message_never_contains_bindings(): void
    {
        try {
            $this->probe()->statement('delete from t where a = ?', ['secret-binding']);
            $this->fail('Expected exception');
        } catch (CafcaWriteAttemptException $e) {
            $this->assertStringNotContainsString('secret-binding', $e->getMessage());
        }
    }

    public function test_read_query_is_not_blocked_by_the_guard(): void
    {
        // The guard passes; the failure must come from the unreachable host, not the guard.
        try {
            $this->probe()->select('select 1');
            $this->fail('Expected a connection failure');
        } catch (CafcaWriteAttemptException $e) {
            $this->fail('Guard blocked a read query');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(CafcaWriteAttemptException::class, $e);
        }
    }

    public function test_sqlite_connection_named_sqlsrv_is_not_guarded(): void
    {
        config(['database.connections.sqlsrv' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        DB::purge('sqlsrv');

        $conn = DB::connection('sqlsrv');
        $conn->statement('create table t (a integer)');
        $this->assertTrue($conn->table('t')->insert(['a' => 1]));
        $this->assertSame(1, $conn->table('t')->count());

        DB::purge('sqlsrv');
    }
}

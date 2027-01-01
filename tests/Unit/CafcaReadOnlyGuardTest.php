<?php

namespace Tests\Unit;

use App\Database\CafcaReadOnlyGuard;
use App\Database\CafcaWriteAttemptException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CafcaReadOnlyGuardTest extends TestCase
{
    public static function readQueries(): array
    {
        return [
            'paginate' => ['select * from [project] order by [id] asc offset 0 rows fetch next 1000 rows only'],
            'top' => ['select top 1 * from [employee] where [id] = ?'],
            'exists' => ['select (case when exists(select * from [project] where [id] = ?) then 1 else 0 end) as [exists]'],
            'count' => ['select count(*) as aggregate from [project]'],
            'lock hints' => ['select * from [project] with(rowlock,updlock,holdlock) where [id] = ?'],
            'cast' => ['select [txt_id], CAST(txt AS NVARCHAR(MAX)) AS txt_content from [txt]'],
            'len trim' => ['select * from [workdoc] where LEN(TRIM(project_id)) > 0'],
            'cte' => ['WITH x AS (select 1 as a) select a from x'],
            'coalesce' => ['select ei.seq_nr as sequence, CAST(ei.art_type AS VARCHAR(10)) as line_type, COALESCE(ei.title, ei.descr, NULL) as description from [x] as ei'],
            'sum' => ['select project_id, SUM(cost_price * quantity) AS total from [x] group by [project_id]'],
            'raw where' => ['select * from [x] where (total_price - total_paid) > ?'],
            'max date' => ['select project_id, MAX(date) AS last_date from [x] group by [project_id]'],
            'write words in literals' => ["select * from [x] where [note] = 'delete from t; -- drop' and [n] = N'it''s insert'"],
            'write words in comments' => ["select 1 -- delete\n /* drop table x */"],
            'write words in nested comments' => ['select 1 /* a /* delete */ drop */ from [x]'],
            'underscored columns' => ['select update_date, created_at, delete_flag from [x]'],
            'double quoted' => ['select "delete" from [x]'],
        ];
    }

    #[DataProvider('readQueries')]
    public function test_read_queries_pass(string $sql): void
    {
        CafcaReadOnlyGuard::assertReadOnly('cafca', $sql);
        $this->assertTrue(CafcaReadOnlyGuard::isReadOnly($sql));
    }

    public static function writeQueries(): array
    {
        return [
            'insert' => ['insert into [t] ([a]) values (?)'],
            'update' => ['update [t] set [a] = ?'],
            'delete' => ['delete from [t]'],
            'merge' => ['merge t using s on 1=1 when matched then delete;'],
            'truncate' => ['truncate table t'],
            'select into' => ['select * into [t2] from [t]'],
            'cte delete' => ['WITH c AS (select 1 a) DELETE FROM t'],
            'no semicolon' => ['SELECT 1 DELETE FROM t'],
            'semicolon drop' => ['SELECT 1; DROP TABLE t'],
            'comment hidden' => ['/* select */ delete from t'],
            'exec' => ['exec sp_who'],
            'empty' => [''],
            'whitespace' => ["  \n "],
            'comment only' => ['-- select 1'],
            'openrowset' => ["select * from openrowset('x','y','z')"],
            'use' => ['use master'],
            // T-SQL block comments nest: the comment ends at the SECOND */, so the
            // quote is not a string and the delete runs.
            'nested comment hides write' => ["select 1 /* /* */ ' */ delete from t --'"],
            'unterminated nested comment' => ['select 1 /* /* */ delete from t'],
        ];
    }

    #[DataProvider('writeQueries')]
    public function test_write_queries_are_blocked(string $sql): void
    {
        $this->assertFalse(CafcaReadOnlyGuard::isReadOnly($sql));
        $this->expectException(CafcaWriteAttemptException::class);
        CafcaReadOnlyGuard::assertReadOnly('cafca', $sql);
    }

    public function test_message_names_connection_and_truncates_sql(): void
    {
        try {
            CafcaReadOnlyGuard::assertReadOnly('cafca', 'delete from t where x = '.str_repeat('y', 500));
            $this->fail('Expected exception');
        } catch (CafcaWriteAttemptException $e) {
            $this->assertStringContainsString('cafca', $e->getMessage());
            $this->assertStringContainsString('delete from t', $e->getMessage());
            $this->assertLessThan(400, strlen($e->getMessage()));
        }
    }
}

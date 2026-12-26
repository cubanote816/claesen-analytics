<?php

declare(strict_types=1);

namespace Modules\BertelsCafca\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\BertelsCafca\Models\BertelsMirrorSyncRun;
use Tests\TestCase;

/**
 * KNX-86 S5 — the daily sync also mirrors CAFCASYSTEM.CAFCA.[user] (id, name, login, email, fl_active),
 * against a fake SQL Server (sqlite). Never touches the real server.
 */
class BertelsCafcaUsersMirrorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.sqlsrv_bertels' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'magazijn.cafca_writeback.user_table' => 'cafca_user']);
        DB::purge('sqlsrv_bertels');
        $cafca = Schema::connection('sqlsrv_bertels');
        $cafca->create('project', function ($t): void {
            $t->string('id')->primary();
            $t->string('name')->nullable();
            $t->string('descr')->nullable();
            $t->integer('relation_id')->nullable();
            $t->integer('type')->nullable();
            $t->integer('state')->nullable();
            $t->date('date_start')->nullable();
            $t->date('date_end')->nullable();
            $t->integer('fl_active')->default(1);
            $t->dateTime('ts_modif')->nullable();
            $t->dateTime('ts_crea')->nullable();
        });
        $cafca->create('relation', function ($t): void {
            $t->integer('id')->primary();
            foreach (['name', 'zipcode', 'city', 'street', 'country', 'vat', 'email', 'tel1'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('language')->nullable();
            $t->integer('tp_customer')->nullable();
        });
        $cafca->create('employee', function ($t): void {
            $t->integer('id')->primary();
            foreach (['name', 'functie', 'email'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('fl_active')->default(1);
        });
        $cafca->create('cafca_user', function ($t): void {
            $t->integer('id')->primary();
            $t->string('name')->nullable();
            $t->string('login')->nullable();
            $t->string('email')->nullable();
            $t->integer('fl_active')->default(1);
            $t->string('password')->nullable();
            $t->string('other_secret')->nullable();
        });
        DB::connection('sqlsrv_bertels')->table('project')->insert(['id' => 'P-1', 'name' => 'A', 'fl_active' => 1]);
        DB::connection('sqlsrv_bertels')->table('cafca_user')->insert([
            ['id' => 1, 'name' => ' Hanne Gys ', 'login' => 'HG ', 'email' => ' H.Gys@electrobertels.be ', 'fl_active' => 1, 'password' => 'SECRET-HASH', 'other_secret' => 'x'],
            ['id' => 2, 'name' => 'Old User', 'login' => 'OLD', 'email' => null, 'fl_active' => 0, 'password' => 'SECRET-HASH', 'other_secret' => 'x'],
        ]);
    }

    public function test_the_sync_mirrors_the_cafcasystem_users_with_only_the_allowed_columns(): void
    {
        $queries = [];
        DB::connection('sqlsrv_bertels')->listen(function ($q) use (&$queries): void {
            if ($q->connectionName === 'sqlsrv_bertels') {
                $queries[] = $q->sql;
            }
        });

        $this->assertSame(0, Artisan::call('bertels:sync-cafca-mirror'));

        $this->assertSame(2, BertelsMirrorCafcaUser::count());
        $hg = BertelsMirrorCafcaUser::findOrFail(1);
        $this->assertSame(['Hanne Gys', 'HG', 'h.gys@electrobertels.be', true], [$hg->name, $hg->login, $hg->email, $hg->fl_active]);
        $this->assertNotNull($hg->synced_at);
        $this->assertFalse(BertelsMirrorCafcaUser::findOrFail(2)->fl_active);
        $this->assertSame(['id', 'name', 'login', 'email', 'fl_active', 'synced_at', 'created_at', 'updated_at'], Schema::getColumnListing('bertels_mirror_cafca_users'));

        $userQueries = array_values(array_filter($queries, fn (string $sql) => str_contains($sql, 'cafca_user')));
        $this->assertNotEmpty($userQueries);
        foreach ($userQueries as $sql) {
            $this->assertMatchesRegularExpression('/^\s*select\s/i', $sql);
            $this->assertStringNotContainsStringIgnoringCase('password', $sql);
            $this->assertStringNotContainsStringIgnoringCase('other_secret', $sql);
            $this->assertDoesNotMatchRegularExpression('/select\s+\*/i', $sql);
        }
        $this->assertSame([], array_filter(BertelsMirrorCafcaUser::all()->map(fn ($u) => json_encode($u))->all(), fn ($j) => str_contains($j, 'SECRET-HASH')));
    }

    public function test_a_user_gone_from_cafcasystem_is_marked_inactive_and_never_deleted(): void
    {
        Artisan::call('bertels:sync-cafca-mirror');
        DB::connection('sqlsrv_bertels')->table('cafca_user')->where('id', 1)->delete();
        DB::connection('sqlsrv_bertels')->table('cafca_user')->where('id', 2)->update(['fl_active' => 1, 'name' => 'Back']);

        $this->assertSame(0, Artisan::call('bertels:sync-cafca-mirror'));

        $this->assertSame(2, BertelsMirrorCafcaUser::count());
        $this->assertFalse(BertelsMirrorCafcaUser::findOrFail(1)->fl_active);
        $this->assertTrue(BertelsMirrorCafcaUser::findOrFail(2)->fl_active);
        $this->assertSame('Back', BertelsMirrorCafcaUser::findOrFail(2)->name);
    }

    public function test_dry_run_reports_the_user_count_and_writes_nothing(): void
    {
        $this->assertSame(0, Artisan::call('bertels:sync-cafca-mirror', ['--dry-run' => true]));

        $this->assertStringContainsString('cafca_users: 2', Artisan::output());
        $this->assertSame(0, BertelsMirrorCafcaUser::count());
        $this->assertSame(0, BertelsMirrorSyncRun::count());
    }

    public function test_an_invalid_user_table_name_is_refused_and_nothing_is_read(): void
    {
        config(['magazijn.cafca_writeback.user_table' => 'x; drop table project']);

        $this->assertNotSame(0, Artisan::call('bertels:sync-cafca-mirror', ['--dry-run' => true]));
        $this->assertSame(1, DB::connection('sqlsrv_bertels')->table('project')->count());
    }
}

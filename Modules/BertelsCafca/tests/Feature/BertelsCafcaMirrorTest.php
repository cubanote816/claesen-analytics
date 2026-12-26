<?php

declare(strict_types=1);

namespace Modules\BertelsCafca\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\BertelsCafca\Models\BertelsMirrorProject;
use Modules\BertelsCafca\Models\BertelsMirrorRelation;
use Modules\BertelsCafca\Models\BertelsMirrorSyncRun;
use Modules\BertelsCafca\Services\BertelsCafcaMirrorService;
use Modules\Intelligence\Models\MirrorSyncRun;
use Modules\Performance\Models\Mirror\MirrorEmployee;
use Modules\Performance\Models\Mirror\MirrorProject;
use Modules\Performance\Models\Mirror\MirrorRelation;
use Tests\TestCase;

/**
 * CLA-838 — S2–S9 and S11 of the Bertels CAFCA mirror, against a fake SQL Server
 * (sqlite in memory registered as `sqlsrv_bertels`). Never touches the real server.
 */
class BertelsCafcaMirrorTest extends TestCase
{
    use RefreshDatabase;

    private const SENSITIVE = ['rijksregisternr', 'rekeningnr', 'costprice', 'birthday', 'password'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.sqlsrv_bertels' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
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
            $t->decimal('contract_price', 12, 2)->nullable();
            $t->dateTime('ts_modif')->nullable();
            $t->dateTime('ts_crea')->nullable();
        });
        $cafca->create('relation', function ($t): void {
            $t->integer('id')->primary();
            $t->string('name')->nullable();
            $t->string('zipcode')->nullable();
            $t->string('city')->nullable();
            $t->string('street')->nullable();
            $t->string('country')->nullable();
            $t->integer('language')->nullable();
            $t->string('vat')->nullable();
            $t->string('email')->nullable();
            $t->string('tel1')->nullable();
            $t->integer('tp_customer')->nullable();
        });
        $cafca->create('employee', function ($t): void {
            $t->integer('id')->primary();
            $t->string('name')->nullable();
            $t->string('functie')->nullable();
            $t->string('email')->nullable();
            $t->integer('fl_active')->default(1);
            foreach (self::SENSITIVE as $column) {
                $t->string($column)->nullable();
            }
        });

        // Stands for CAFCASYSTEM.CAFCA.[user] (KNX-86); `password` proves it is never read.
        config(['magazijn.cafca_writeback.user_table' => 'cafca_user']);
        $cafca->create('cafca_user', function ($t): void {
            $t->integer('id')->primary();
            $t->string('name')->nullable();
            $t->string('login')->nullable();
            $t->string('email')->nullable();
            $t->integer('fl_active')->default(1);
            $t->string('password')->nullable();
        });

        $this->cafcaProject('P-1 ', ['name' => 'Client A  ', 'descr' => ' Hall 1', 'relation_id' => 10, 'type' => 4, 'state' => 11,
            'date_start' => '2026-01-05', 'date_end' => '2026-06-30', 'ts_modif' => '2026-12-01 10:00:00']);
        $this->cafcaProject('P-2', ['name' => 'Client B', 'relation_id' => 11, 'ts_crea' => '2026-03-01 09:00:00']);
        $this->cafcaProject('P-OLD', ['name' => 'Closed', 'fl_active' => 0]);

        DB::connection('sqlsrv_bertels')->table('relation')->insert([
            ['id' => 10, 'name' => 'Club A ', 'zipcode' => '2000', 'city' => 'Antwerpen', 'street' => 'Straat 1', 'country' => 'BE',
                'language' => 2, 'vat' => 'BE0123', 'email' => 'a@club.be', 'tel1' => '03 123', 'tp_customer' => 1],
            ['id' => 11, 'name' => 'Club B', 'zipcode' => '3000', 'city' => 'Leuven', 'street' => null, 'country' => 'BE',
                'language' => 1, 'vat' => null, 'email' => null, 'tel1' => null, 'tp_customer' => 0],
        ]);
        DB::connection('sqlsrv_bertels')->table('employee')->insert([
            ['id' => 1, 'name' => 'Tom Tech', 'functie' => 'Technieker', 'email' => 'tom@electrobertels.be', 'fl_active' => 1,
                'rijksregisternr' => '85.01.01-123.45', 'rekeningnr' => 'BE68539007547034', 'costprice' => '55', 'birthday' => '1985-01-01', 'password' => 'secret-hash'],
            ['id' => 2, 'name' => 'Ex Employee', 'functie' => 'Monteur', 'email' => 'ex@electrobertels.be', 'fl_active' => 0,
                'rijksregisternr' => '70.02.02-222.22', 'rekeningnr' => 'BE00', 'costprice' => '40', 'birthday' => '1970-02-02', 'password' => 'x'],
        ]);
    }

    private function cafcaProject(string $id, array $attributes = []): void
    {
        DB::connection('sqlsrv_bertels')->table('project')->insert(array_merge(['id' => $id, 'fl_active' => 1, 'contract_price' => 999.5], $attributes));
    }

    private function sync(): int
    {
        return Artisan::call('bertels:sync-cafca-mirror');
    }

    public function test_only_active_projects_are_mirrored_with_the_mapped_columns(): void
    {
        $this->assertSame(0, $this->sync());

        $this->assertSame(['P-1', 'P-2'], BertelsMirrorProject::orderBy('id')->pluck('id')->all());
        $project = BertelsMirrorProject::findOrFail('P-1');
        $this->assertSame('Client A', $project->name);
        $this->assertSame('Hall 1', $project->descr);
        $this->assertSame(10, (int) $project->relation_id);
        $this->assertSame(4, (int) $project->type);
        $this->assertSame(11, (int) $project->state);
        $this->assertSame('2000', $project->zipcode);
        $this->assertSame('Antwerpen', $project->city);
        $this->assertSame('2026-01-05', $project->date_start->toDateString());
        $this->assertSame('2026-06-30', $project->date_end->toDateString());
        $this->assertTrue($project->fl_active);
        $this->assertSame('2026-12-01 10:00:00', $project->last_modified_at->toDateTimeString());
        $this->assertNotNull($project->synced_at);
        // ts_crea is the fallback of last_modified_at
        $this->assertSame('2026-03-01 09:00:00', BertelsMirrorProject::findOrFail('P-2')->last_modified_at->toDateTimeString());
        // No category, address text or contract price in the Bertels mirror
        foreach (['category', 'project_address_text', 'contract_price'] as $column) {
            $this->assertFalse(Schema::hasColumn('bertels_mirror_projects', $column));
        }
    }

    public function test_a_project_closed_in_cafca_is_deactivated_after_a_successful_run_and_never_deleted(): void
    {
        $this->sync();
        DB::connection('sqlsrv_bertels')->table('project')->where('id', 'P-2')->update(['fl_active' => 0]);

        $this->assertSame(0, $this->sync());

        $this->assertFalse(BertelsMirrorProject::findOrFail('P-2')->fl_active);
        $this->assertTrue(BertelsMirrorProject::findOrFail('P-1')->fl_active);
        $this->assertSame(2, BertelsMirrorProject::count());
    }

    public function test_a_failed_run_deactivates_nothing(): void
    {
        $this->sync();
        DB::connection('sqlsrv_bertels')->table('project')->where('id', 'P-2')->update(['fl_active' => 0]);
        Schema::connection('sqlsrv_bertels')->drop('employee'); // the run fails after the projects were read

        $this->assertNotSame(0, $this->sync());

        $this->assertTrue(BertelsMirrorProject::findOrFail('P-2')->fl_active);
        $this->assertSame(BertelsMirrorSyncRun::STATUS_FAILED, BertelsMirrorSyncRun::latest('id')->first()->status);
    }

    public function test_zero_active_projects_fails_the_run_and_deactivates_nothing(): void
    {
        $this->sync();
        DB::connection('sqlsrv_bertels')->table('project')->update(['fl_active' => 0]);

        $this->assertNotSame(0, $this->sync());

        $this->assertSame(2, BertelsMirrorProject::where('fl_active', true)->count());
        $this->assertSame(2, BertelsMirrorProject::count());
        $last = BertelsMirrorSyncRun::latest('id')->first();
        $this->assertSame(BertelsMirrorSyncRun::STATUS_FAILED, $last->status);
        $this->assertStringContainsString('0 active projects', $last->error_message);
    }

    public function test_full_mirrors_closed_projects_too_with_their_cafca_state(): void
    {
        $this->assertSame(0, Artisan::call('bertels:sync-cafca-mirror', ['--full' => true]));

        $this->assertSame(['P-1', 'P-2', 'P-OLD'], BertelsMirrorProject::orderBy('id')->pluck('id')->all());
        $old = BertelsMirrorProject::findOrFail('P-OLD');
        $this->assertSame('Closed', $old->name);
        $this->assertFalse((bool) $old->fl_active);
        $this->assertNotNull($old->synced_at);
        $this->assertTrue((bool) BertelsMirrorProject::findOrFail('P-1')->fl_active);
        $this->assertSame(BertelsMirrorSyncRun::STATUS_COMPLETED, BertelsMirrorSyncRun::latest('id')->first()->status);
    }

    public function test_a_daily_run_after_the_full_load_keeps_the_history(): void
    {
        Artisan::call('bertels:sync-cafca-mirror', ['--full' => true]);

        $this->assertSame(0, $this->sync());

        $this->assertSame(3, BertelsMirrorProject::count());
        $this->assertFalse((bool) BertelsMirrorProject::findOrFail('P-OLD')->fl_active);
        $this->assertSame(2, BertelsMirrorProject::where('fl_active', true)->count());
    }

    public function test_full_with_no_projects_in_cafca_fails_and_changes_nothing(): void
    {
        $this->sync();
        DB::connection('sqlsrv_bertels')->table('project')->delete();

        $this->assertNotSame(0, Artisan::call('bertels:sync-cafca-mirror', ['--full' => true]));

        $this->assertSame(['P-1', 'P-2'], BertelsMirrorProject::orderBy('id')->pluck('id')->all());
        $this->assertSame(2, BertelsMirrorProject::where('fl_active', true)->count());
        $this->assertSame(BertelsMirrorSyncRun::STATUS_FAILED, BertelsMirrorSyncRun::latest('id')->first()->status);
    }

    public function test_full_dry_run_counts_every_project_and_writes_nothing(): void
    {
        $this->assertSame(0, Artisan::call('bertels:sync-cafca-mirror', ['--dry-run' => true, '--full' => true]));

        $output = Artisan::output();
        $this->assertStringContainsString('projects: 3', $output);
        $this->assertStringContainsString('relations: 2', $output);
        $this->assertStringContainsString('employees: 2', $output);
        $this->assertSame(0, BertelsMirrorProject::count() + BertelsMirrorRelation::count() + BertelsMirrorEmployee::count());
        $this->assertSame(0, BertelsMirrorSyncRun::count());
    }

    public function test_relations_are_fully_mirrored_with_the_whitelisted_columns(): void
    {
        $this->sync();

        $this->assertSame(2, BertelsMirrorRelation::count());
        $a = BertelsMirrorRelation::findOrFail(10);
        $this->assertSame(
            ['Club A', '2000', 'Antwerpen', 'Straat 1', 'BE', 'fr', 'BE0123', 'a@club.be', '03 123', true],
            [$a->name, $a->zipcode, $a->city, $a->street, $a->country, $a->language, $a->vat_number, $a->email, $a->phone, $a->tp_customer],
        );
        // Electro Bertels' CAFCA `relation` has no contact column (checked 2026-12-16).
        $this->assertNotContains('contact_name', Schema::getColumnListing('bertels_mirror_relations'));
        $this->assertSame('nl', BertelsMirrorRelation::findOrFail(11)->language);
        $this->assertFalse(BertelsMirrorRelation::findOrFail(11)->tp_customer);
        $this->assertNotNull($a->synced_at);
    }

    public function test_employees_are_fully_mirrored_and_no_sensitive_column_is_stored_or_queried(): void
    {
        $queries = [];
        // listen() hooks the shared dispatcher, so keep only this connection's statements.
        DB::connection('sqlsrv_bertels')->listen(function ($query) use (&$queries): void {
            if ($query->connectionName === 'sqlsrv_bertels') {
                $queries[] = $query->sql;
            }
        });

        $this->sync();

        $this->assertSame(2, BertelsMirrorEmployee::count());
        $tom = BertelsMirrorEmployee::findOrFail(1);
        $this->assertSame(['Tom Tech', 'Technieker', 'tom@electrobertels.be', true], [$tom->name, $tom->specialty, $tom->email, $tom->fl_active]);
        $this->assertFalse(BertelsMirrorEmployee::findOrFail(2)->fl_active);
        $this->assertNotNull($tom->synced_at);

        $columns = Schema::getColumnListing('bertels_mirror_employees');
        foreach ([...self::SENSITIVE, 'hourly_cost', 'zipcode', 'address'] as $forbidden) {
            $this->assertNotContains($forbidden, $columns);
        }
        $this->assertEquals([], array_values(array_diff(array_keys($tom->getAttributes()), $columns)));
        foreach ($queries as $sql) {
            foreach (self::SENSITIVE as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $sql);
            }
        }
        $this->assertSame([], array_filter(BertelsMirrorEmployee::all()->map(fn ($e) => json_encode($e))->all(),
            fn ($json) => str_contains($json, 'secret-hash') || str_contains($json, '85.01.01')));
    }

    public function test_every_statement_on_the_cafca_connection_is_a_select_and_never_select_star(): void
    {
        $queries = [];
        // listen() hooks the shared dispatcher, so keep only this connection's statements.
        DB::connection('sqlsrv_bertels')->listen(function ($query) use (&$queries): void {
            if ($query->connectionName === 'sqlsrv_bertels') {
                $queries[] = $query->sql;
            }
        });

        $this->sync();
        Artisan::call('bertels:sync-cafca-mirror', ['--dry-run' => true]);
        Artisan::call('bertels:sync-cafca-mirror', ['--full' => true]);
        Artisan::call('bertels:sync-cafca-mirror', ['--dry-run' => true, '--full' => true]);

        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertMatchesRegularExpression('/^\s*select\s/i', $sql, "Not a SELECT: {$sql}");
            $this->assertDoesNotMatchRegularExpression('/^\s*select\s+(\*|"?\w+"?\.\*)/i', $sql, "select * is forbidden: {$sql}");
        }
    }

    public function test_every_selected_column_exists_in_the_cafca_tables(): void
    {
        // SQLite turns an unknown double-quoted identifier into a string literal, so a
        // misspelled CAFCA column would silently select its own name instead of failing.
        // The fixture tables use Electro Bertels' real CAFCA column names (2026-12-16).
        $queries = [];
        DB::connection('sqlsrv_bertels')->listen(function ($query) use (&$queries): void {
            if ($query->connectionName === 'sqlsrv_bertels') {
                $queries[] = $query->sql;
            }
        });

        $this->sync();
        Artisan::call('bertels:sync-cafca-mirror', ['--dry-run' => true]);
        Artisan::call('bertels:sync-cafca-mirror', ['--full' => true]);
        Artisan::call('bertels:sync-cafca-mirror', ['--dry-run' => true, '--full' => true]);

        $checked = 0;
        foreach ($queries as $sql) {
            if (! preg_match('/^\s*select\s+(.+?)\s+from\s+"(\w+)"/i', $sql, $match)) {
                continue;
            }
            $columns = Schema::connection('sqlsrv_bertels')->getColumnListing($match[2]);
            foreach (explode(',', $match[1]) as $expression) {
                if (str_contains($expression, '(')) {
                    continue; // aggregates such as count(*)
                }
                preg_match('/"?(\w+)"?\s*$/', trim($expression), $column);
                $this->assertContains($column[1], $columns, "CAFCA {$match[2]} has no column {$column[1]}: {$sql}");
                $checked++;
            }
        }

        $this->assertGreaterThan(20, $checked);
    }

    public function test_a_concurrent_run_is_skipped(): void
    {
        BertelsMirrorSyncRun::create(['status' => 'running', 'trigger_source' => 'scheduled', 'started_at' => now()->subMinutes(10)]);

        $this->assertSame(0, $this->sync());

        $this->assertSame(1, BertelsMirrorSyncRun::count());
        $this->assertSame(0, BertelsMirrorProject::count());
        $this->assertStringContainsString('Skipped', Artisan::output());
    }

    public function test_a_stale_running_run_is_marked_failed_and_the_new_run_proceeds(): void
    {
        $stale = BertelsMirrorSyncRun::create(['status' => 'running', 'trigger_source' => 'scheduled', 'started_at' => now()->subHours(3)]);

        $this->assertSame(0, $this->sync());

        $stale->refresh();
        $this->assertSame(BertelsMirrorSyncRun::STATUS_FAILED, $stale->status);
        $this->assertStringContainsString('stale', $stale->error_message);
        $this->assertNotNull($stale->finished_at);
        $this->assertSame(2, BertelsMirrorSyncRun::count());
        $this->assertSame(BertelsMirrorSyncRun::STATUS_COMPLETED, BertelsMirrorSyncRun::latest('id')->first()->status);
        $this->assertSame(2, BertelsMirrorProject::count());
    }

    public function test_a_missing_database_config_exits_non_zero_naming_the_variable_and_writes_nothing(): void
    {
        config(['database.connections.sqlsrv_bertels.database' => '']);

        foreach ([[], ['--dry-run' => true]] as $options) {
            $this->assertNotSame(0, Artisan::call('bertels:sync-cafca-mirror', $options));
            $this->assertStringContainsString('DB_DATABASE_SQLSRV_BERTELS', Artisan::output());
        }

        $this->assertSame(0, BertelsMirrorSyncRun::count());
        $this->assertSame(0, BertelsMirrorProject::count() + BertelsMirrorRelation::count() + BertelsMirrorEmployee::count());
    }

    public function test_the_default_sqlsrv_bertels_config_has_no_database_and_falls_back_to_the_sqlsrv_server(): void
    {
        $this->assertSame(BertelsCafcaMirrorService::CONNECTION, 'sqlsrv_bertels');
        $source = file_get_contents(base_path('config/database.php'));
        $this->assertStringContainsString("env('DB_DATABASE_SQLSRV_BERTELS')", $source);
        $this->assertStringContainsString("env('DB_HOST_SQLSRV_BERTELS', env('DB_HOST_SQLSRV', 'localhost'))", $source);
    }

    public function test_a_shared_database_url_can_never_redirect_the_bertels_connection(): void
    {
        // A 'url' key would let a shared DATABASE_URL override the database and
        // silently point the Bertels mirror at Claesen's CAFCA data.
        $connection = (require base_path('config/database.php'))['connections']['sqlsrv_bertels'];

        $this->assertArrayNotHasKey('url', $connection);
        $this->assertSame('sqlsrv', $connection['driver']);
    }

    public function test_dry_run_reports_counts_per_table_and_writes_nothing(): void
    {
        $this->assertSame(0, Artisan::call('bertels:sync-cafca-mirror', ['--dry-run' => true]));

        $output = Artisan::output();
        $this->assertStringContainsString('projects: 2', $output);
        $this->assertStringContainsString('relations: 2', $output);
        $this->assertStringContainsString('employees: 2', $output);
        $this->assertSame(0, BertelsMirrorProject::count() + BertelsMirrorRelation::count() + BertelsMirrorEmployee::count());
        $this->assertSame(0, BertelsMirrorSyncRun::count());
    }

    public function test_the_claesen_mirror_tables_are_untouched_by_the_bertels_sync(): void
    {
        MirrorProject::create(['id' => 'C-1', 'name' => 'Claesen', 'fl_active' => true]);
        MirrorRelation::create(['id' => 1, 'name' => 'Claesen client']);
        MirrorEmployee::create(['id' => 1, 'name' => 'Claesen tech', 'fl_active' => true]);
        MirrorSyncRun::create(['status' => 'completed', 'trigger_source' => 'scheduled', 'started_at' => now()->subDay()]);
        $before = [
            MirrorProject::count(), MirrorRelation::count(), MirrorEmployee::count(), MirrorSyncRun::count(),
            MirrorProject::first()->updated_at->toDateTimeString(),
        ];

        $this->assertSame(0, $this->sync());

        $this->assertSame($before, [
            MirrorProject::count(), MirrorRelation::count(), MirrorEmployee::count(), MirrorSyncRun::count(),
            MirrorProject::first()->updated_at->toDateTimeString(),
        ]);
        $this->assertSame(1, MirrorSyncRun::count());
        $this->assertSame(1, BertelsMirrorSyncRun::count());
    }
}

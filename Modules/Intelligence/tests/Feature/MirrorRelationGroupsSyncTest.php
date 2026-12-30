<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Intelligence\Models\MirrorRelationGroup;
use Modules\Intelligence\Models\MirrorRelationGroupMember;
use Modules\Intelligence\Services\SyncMirrorDataService;
use Modules\Performance\Models\Mirror\MirrorProject;
use Tests\TestCase;

/**
 * CLA-910 — the mirror keeps project.project_address_seq_nr and
 * project.customer_type, and mirrors the ERP client groups. The ERP (sqlsrv)
 * is faked with in-memory sqlite: the real ERP is never contacted, and the
 * ERP is read-only — every statement sent to it must be a SELECT.
 */
class MirrorRelationGroupsSyncTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $erpStatements = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');

        $erp = Schema::connection('sqlsrv');
        $erp->create('project', function ($table): void {
            $table->string('id')->primary();
            $table->string('name')->nullable();
            $table->string('descr')->nullable();
            $table->unsignedInteger('relation_id')->nullable();
            $table->integer('project_address')->nullable();
            $table->integer('project_address_seq_nr')->nullable();
            $table->integer('customer_type')->nullable();
            $table->integer('fl_active')->default(1);
            $table->decimal('contract_price', 12, 2)->nullable();
            $table->integer('type')->default(4);
            $table->integer('state')->default(0);
            $table->date('date_start')->nullable();
            $table->date('date_end')->nullable();
            $table->dateTime('ts_crea')->nullable();
            $table->dateTime('ts_modif')->nullable();
        });
        $erp->create('relation', function ($table): void {
            $table->unsignedInteger('id')->primary();
            $table->string('zipcode')->nullable();
            $table->string('city')->nullable();
        });
        $erp->create('relation_groups', function ($table): void {
            $table->unsignedInteger('id')->primary();
            $table->string('descr_l1')->nullable();
            $table->string('descr_l2')->nullable();
        });
        $erp->create('relation_group', function ($table): void {
            $table->unsignedInteger('relation_id');
            $table->unsignedInteger('group_id');
        });

        $this->erpStatements = [];
        // Query events are global: keep only what is sent to the ERP connection.
        DB::listen(function (QueryExecuted $query): void {
            if ($query->connectionName === 'sqlsrv') {
                $this->erpStatements[] = $query->sql;
            }
        });
    }

    private function erp()
    {
        return DB::connection('sqlsrv');
    }

    private function syncProjects(): void
    {
        $method = new \ReflectionMethod(SyncMirrorDataService::class, 'syncProjects');
        $method->setAccessible(true);
        $method->invoke(app(SyncMirrorDataService::class), false);
    }

    private function erpProject(string $id, array $extra = []): void
    {
        $this->erp()->table('project')->insert(array_merge([
            'id' => $id,
            'name' => 'Club',
            'descr' => 'Pitch',
            'relation_id' => 7,
            'ts_crea' => '2026-01-01 10:00:00',
        ], $extra));
    }

    public function test_the_address_seq_nr_and_customer_type_are_mirrored(): void
    {
        $this->erpProject('P1', ['project_address_seq_nr' => 3, 'customer_type' => 2]);

        $this->syncProjects();

        $project = MirrorProject::find('P1');
        $this->assertSame(3, (int) $project->project_address_seq_nr);
        $this->assertSame(2, (int) $project->customer_type);
    }

    public function test_null_values_stay_null_and_an_existing_row_is_updated(): void
    {
        $this->erpProject('P1', ['project_address_seq_nr' => 3, 'customer_type' => 2]);
        $this->erpProject('P2');
        $this->syncProjects();

        $this->assertNull(MirrorProject::find('P2')->project_address_seq_nr);
        $this->assertNull(MirrorProject::find('P2')->customer_type);

        $this->erp()->table('project')->where('id', 'P1')->update(['project_address_seq_nr' => null, 'customer_type' => 0]);
        $this->syncProjects();

        $this->assertNull(MirrorProject::find('P1')->project_address_seq_nr);
        $this->assertSame(0, (int) MirrorProject::find('P1')->customer_type);
        $this->assertSame(2, MirrorProject::count());
    }

    public function test_the_existing_project_fields_are_still_mirrored(): void
    {
        $this->erpProject('P1', ['type' => 5, 'state' => 11, 'relation_id' => 9, 'contract_price' => 1500]);
        $this->erp()->table('relation')->insert(['id' => 9, 'zipcode' => '3500', 'city' => 'Hasselt']);

        $this->syncProjects();

        $project = MirrorProject::find('P1');
        $this->assertSame('Club', $project->name);
        $this->assertSame('Pitch', $project->descr);
        $this->assertSame('Sportverlichting', $project->category);
        $this->assertSame('3500', $project->zipcode);
        $this->assertSame('Hasselt', $project->city);
        $this->assertSame(11, (int) $project->state);
        $this->assertSame('1500.00', $project->contract_price);
    }

    public function test_relation_groups_and_members_are_mirrored(): void
    {
        $this->erp()->table('relation_groups')->insert([
            ['id' => 1, 'descr_l1' => 'Voetbalclub', 'descr_l2' => 'Club de fútbol'],
            ['id' => 2, 'descr_l1' => 'Gemeente', 'descr_l2' => null],
        ]);
        $this->erp()->table('relation_group')->insert([
            ['relation_id' => 10, 'group_id' => 1],
            ['relation_id' => 11, 'group_id' => 1],
            ['relation_id' => 10, 'group_id' => 2],
        ]);

        app(SyncMirrorDataService::class)->syncRelationGroups();

        $this->assertSame(2, MirrorRelationGroup::count());
        $this->assertSame('Voetbalclub', MirrorRelationGroup::find(1)->descr_l1);
        $this->assertSame('Club de fútbol', MirrorRelationGroup::find(1)->descr_l2);
        $this->assertNull(MirrorRelationGroup::find(2)->descr_l2);
        $this->assertSame(3, MirrorRelationGroupMember::count());
        $this->assertSame([1, 2], MirrorRelationGroupMember::where('relation_id', 10)->orderBy('group_id')->pluck('group_id')->all());
    }

    public function test_a_second_sync_replaces_the_content_and_removed_rows_disappear(): void
    {
        $this->erp()->table('relation_groups')->insert([
            ['id' => 1, 'descr_l1' => 'Voetbalclub', 'descr_l2' => null],
            ['id' => 2, 'descr_l1' => 'Gemeente', 'descr_l2' => null],
        ]);
        $this->erp()->table('relation_group')->insert([
            ['relation_id' => 10, 'group_id' => 1],
            ['relation_id' => 11, 'group_id' => 2],
        ]);
        app(SyncMirrorDataService::class)->syncRelationGroups();

        $this->erp()->table('relation_groups')->where('id', 2)->delete();
        $this->erp()->table('relation_groups')->where('id', 1)->update(['descr_l1' => 'Club']);
        $this->erp()->table('relation_group')->where('relation_id', 11)->delete();
        $this->erp()->table('relation_group')->insert(['relation_id' => 12, 'group_id' => 1]);
        app(SyncMirrorDataService::class)->syncRelationGroups();

        $this->assertSame([1], MirrorRelationGroup::pluck('id')->all());
        $this->assertSame('Club', MirrorRelationGroup::find(1)->descr_l1);
        $this->assertSame([10, 12], MirrorRelationGroupMember::orderBy('relation_id')->pluck('relation_id')->all());
        $this->assertSame(2, MirrorRelationGroupMember::count());
    }

    public function test_a_repeated_pair_in_the_erp_is_stored_once(): void
    {
        $this->erp()->table('relation_groups')->insert(['id' => 1, 'descr_l1' => 'Club', 'descr_l2' => null]);
        $this->erp()->table('relation_group')->insert([
            ['relation_id' => 10, 'group_id' => 1],
            ['relation_id' => 10, 'group_id' => 1],
        ]);

        app(SyncMirrorDataService::class)->syncRelationGroups();

        $this->assertSame(1, MirrorRelationGroupMember::count());
    }

    public function test_a_failed_read_leaves_the_mirror_as_it_was(): void
    {
        MirrorRelationGroup::create(['id' => 5, 'descr_l1' => 'Old']);
        MirrorRelationGroupMember::create(['relation_id' => 1, 'group_id' => 5]);
        Schema::connection('sqlsrv')->drop('relation_group');

        try {
            app(SyncMirrorDataService::class)->syncRelationGroups();
            $this->fail('The sync should have failed reading relation_group.');
        } catch (\Throwable) {
            // expected
        }

        $this->assertSame([5], MirrorRelationGroup::pluck('id')->all());
        $this->assertSame(1, MirrorRelationGroupMember::count());
    }

    public function test_only_select_statements_reach_the_erp(): void
    {
        $this->erpProject('P1', ['project_address_seq_nr' => 3, 'customer_type' => 2]);
        $this->erp()->table('relation_groups')->insert(['id' => 1, 'descr_l1' => 'Club', 'descr_l2' => null]);
        $this->erp()->table('relation_group')->insert(['relation_id' => 10, 'group_id' => 1]);
        $this->erpStatements = []; // ignore the test's own seeding

        $this->syncProjects();
        app(SyncMirrorDataService::class)->syncRelationGroups();
        app(SyncMirrorDataService::class)->syncRelationGroups();

        $this->assertNotEmpty($this->erpStatements);
        foreach ($this->erpStatements as $sql) {
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql, "Non-SELECT sent to the ERP: {$sql}");
        }
        $this->assertSame(1, $this->erp()->table('relation_groups')->count());
        $this->assertSame(1, $this->erp()->table('relation_group')->count());
    }

    /**
     * Runs on the sqlite stand-in as the default connection: DDL on the real
     * test database would commit RefreshDatabase's transaction.
     */
    public function test_the_projects_option_mirrors_every_project_and_the_groups_and_nothing_else(): void
    {
        $this->erpProject('P-ACTIVE', ['fl_active' => 1, 'customer_type' => 2]);
        $this->erpProject('P-INACTIVE', ['fl_active' => 0, 'customer_type' => 3, 'project_address_seq_nr' => 4]);
        $this->erp()->table('relation_groups')->insert(['id' => 103, 'descr_l1' => 'Voetbalclub', 'descr_l2' => null]);
        $this->erp()->table('relation_group')->insert(['relation_id' => 7, 'group_id' => 103]);
        $this->erpStatements = []; // only what the command sends counts, not the fixture inserts

        $this->artisan('intelligence:sync-mirror', ['--projects' => true])->assertSuccessful();

        // Inactive projects included (the nightly run only takes active ones).
        $this->assertSame(['P-ACTIVE', 'P-INACTIVE'], MirrorProject::orderBy('id')->pluck('id')->all());
        $this->assertSame(3, (int) MirrorProject::find('P-INACTIVE')->customer_type);
        $this->assertSame(4, (int) MirrorProject::find('P-INACTIVE')->project_address_seq_nr);
        $this->assertSame(1, MirrorRelationGroup::count());
        $this->assertSame(1, MirrorRelationGroupMember::count());

        // Read-only, and only the project and client-group tables (plus relation
        // for the project location): no labor, invoices, costs, materials or estimates.
        $this->assertNotEmpty($this->erpStatements);
        foreach ($this->erpStatements as $sql) {
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql, $sql);
            preg_match_all('/\bfrom\s+["`\[]?(\w+)/i', $sql, $tables);
            foreach ($tables[1] as $table) {
                $this->assertContains(strtolower($table), ['project', 'relation', 'txt', 'relation_groups', 'relation_group'], $sql);
            }
        }
    }

    public function test_the_migrations_are_reversible(): void
    {
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('sqlsrv');

        try {
            Schema::create('intelligence_mirror_projects', function ($table): void {
                $table->string('id')->primary();
                $table->unsignedInteger('relation_id')->nullable();
            });
            $columns = require base_path('Modules/Intelligence/database/migrations/2026_12_30_100000_add_address_seq_and_customer_type_to_mirror_projects.php');
            $groups = require base_path('Modules/Intelligence/database/migrations/2026_12_30_100100_create_intelligence_mirror_relation_groups_tables.php');

            $columns->up();
            $groups->up();
            $this->assertTrue(Schema::hasColumns('intelligence_mirror_projects', ['project_address_seq_nr', 'customer_type']));
            $this->assertTrue(Schema::hasTable('intelligence_mirror_relation_groups'));
            $this->assertTrue(Schema::hasTable('intelligence_mirror_relation_group_members'));

            $groups->down();
            $columns->down();
            $this->assertFalse(Schema::hasColumn('intelligence_mirror_projects', 'project_address_seq_nr'));
            $this->assertFalse(Schema::hasColumn('intelligence_mirror_projects', 'customer_type'));
            $this->assertFalse(Schema::hasTable('intelligence_mirror_relation_groups'));
            $this->assertFalse(Schema::hasTable('intelligence_mirror_relation_group_members'));
            $this->assertTrue(Schema::hasColumn('intelligence_mirror_projects', 'relation_id'));
        } finally {
            DB::setDefaultConnection($previous);
        }
    }
}

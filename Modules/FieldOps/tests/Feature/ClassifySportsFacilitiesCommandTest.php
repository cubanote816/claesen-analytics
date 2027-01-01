<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\Intelligence\Models\MirrorRelationGroupMember;
use Modules\Performance\Models\Mirror\MirrorProject;
use Tests\TestCase;

/**
 * CLA-911 — `fieldops:classify-sports-facilities` is a DRY RUN by default: it prints the
 * groups A–G and writes nothing (`--apply`, CLA-912, is tested in ComplexSportsReviewTest).
 */
class ClassifySportsFacilitiesCommandTest extends TestCase
{
    use RefreshDatabase;

    private int $projectSeq = 0;

    private function client(int $relationId, string $name): FoClient
    {
        return FoClient::factory()->create(['relation_id' => $relationId, 'name' => $name]);
    }

    private function complex(FoClient $client, int $seq, string $name): Complex
    {
        return Complex::factory()->create([
            'client_id' => $client->id,
            'relation_id' => $client->relation_id,
            'delivery_seq_nr' => $seq,
            'name' => $name,
            'street' => "Teststraat {$seq}{$client->relation_id}",
        ]);
    }

    private function project(FoClient $client, int $type, ?int $seq = null): void
    {
        $this->projectSeq++;
        MirrorProject::create([
            'id' => sprintf('P%05d', $this->projectSeq),
            'name' => 'Project',
            'relation_id' => $client->relation_id,
            'project_address_seq_nr' => $seq,
            'type' => $type,
        ]);
    }

    /** One complex per group A–G, plus a second C. */
    private function seedAllGroups(): array
    {
        $ids = [];

        $a = $this->client(1, 'Client A');
        $ids['A'] = $this->complex($a, 1, 'Complex Alpha')->id;
        $this->project($a, 4, 1);

        $b = $this->client(2, 'Club B');
        $ids['B'] = $this->complex($b, 1, 'Complex Bravo')->id;
        MirrorRelationGroupMember::create(['relation_id' => 2, 'group_id' => 103]);

        $c = $this->client(3, 'Client C');
        $ids['C'] = $this->complex($c, 1, 'Bosuilstadion')->id;
        $ids['C2'] = $this->complex($c, 2, 'Complex Charlie Two')->id;
        $this->project($c, 1, 1);
        $this->project($c, 1, 2);

        $d = $this->client(4, 'Client D');
        $this->complex($d, 1, 'Complex Delta One');
        $ids['D'] = $this->complex($d, 2, 'Complex Delta')->id;
        $this->project($d, 4, 1);

        $e = $this->client(5, 'Client E');
        $this->complex($e, 1, 'Complex Echo One');
        $ids['E'] = $this->complex($e, 2, 'Complex Echo')->id;
        $this->project($e, 1, 1);

        $f = $this->client(6, 'Client F');
        $this->complex($f, 1, 'Complex Foxtrot One');
        $ids['F'] = $this->complex($f, 2, 'Complex Foxtrot')->id;
        $this->project($f, 1, 1);
        $this->project($f, 4, 99);

        $g = $this->client(7, 'Client G');
        $ids['G'] = $this->complex($g, 1, 'Complex Golf')->id;

        return $ids;
    }

    private function runCommand(array $options = []): array
    {
        $code = Artisan::call('fieldops:classify-sports-facilities', $options);

        return [$code, Artisan::output()];
    }

    public function test_dry_run_prints_counts_per_group_link_methods_and_projects(): void
    {
        $this->seedAllGroups();

        [$code, $output] = $this->runCommand();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('DRY RUN', $output);
        $this->assertStringContainsString('nothing is written', $output);
        foreach (['Complexes per group', 'Link method', 'address_seq', 'address_text', 'single_complex', 'Projects without data'] as $needle) {
            $this->assertStringContainsString($needle, $output);
        }
        // Counts per group (the second complex of clients D and E and F is in its own group,
        // the first one is linked by seq): A 2, B 1, C 4, D 1, E 1, F 1, G 1.
        foreach (['A' => 2, 'B' => 1, 'C' => 4, 'D' => 1, 'E' => 1, 'F' => 1, 'G' => 1] as $group => $count) {
            $this->assertMatchesRegularExpression("/\\|\\s*{$group}\\s*\\|[^|]*\\|\\s*{$count}\\s*\\|/", $output, "count of group {$group}");
        }
    }

    public function test_dry_run_prints_a_table_per_group_with_id_name_client_and_reason(): void
    {
        $ids = $this->seedAllGroups();

        [, $output] = $this->runCommand();

        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $group) {
            $this->assertStringContainsString("Group {$group} ·", $output);
        }
        $this->assertStringContainsString('Bosuilstadion', $output);
        $this->assertStringContainsString('Client C', $output);
        $this->assertStringContainsString('only_non_sports_projects_at_complex', $output);
        $this->assertStringContainsString('client_in_club_group', $output);
        $this->assertStringContainsString('no_erp_data', $output);
        $this->assertStringContainsString((string) $ids['G'], $output);
        // Groups are listed in A → G order.
        $this->assertLessThan(strpos($output, 'Group G ·'), strpos($output, 'Group A ·'));
        $this->assertLessThan(strpos($output, 'Group C ·'), strpos($output, 'Group B ·'));
    }

    public function test_a_c_complex_named_bosuilstadion_is_listed_under_c(): void
    {
        $this->seedAllGroups();

        [, $output] = $this->runCommand(['--group' => ['C']]);

        $this->assertStringContainsString('Group C ·', $output);
        $this->assertStringContainsString('Bosuilstadion', $output);
    }

    public function test_group_option_limits_the_tables_but_not_the_counts(): void
    {
        $this->seedAllGroups();

        [$code, $output] = $this->runCommand(['--group' => ['C', 'E']]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Group C ·', $output);
        $this->assertStringContainsString('Group E ·', $output);
        foreach (['A', 'B', 'D', 'F', 'G'] as $group) {
            $this->assertStringNotContainsString("Group {$group} ·", $output);
        }
        $this->assertStringNotContainsString('Complex Golf', $output);
        $this->assertStringContainsString('Complexes per group', $output);
    }

    public function test_group_option_accepts_comma_lists_and_lowercase(): void
    {
        $this->seedAllGroups();

        [$code, $output] = $this->runCommand(['--group' => ['c,e', 'g']]);

        $this->assertSame(0, $code);
        foreach (['C', 'E', 'G'] as $group) {
            $this->assertStringContainsString("Group {$group} ·", $output);
        }
        $this->assertStringNotContainsString('Group A ·', $output);
    }

    public function test_an_unknown_group_fails_without_output_tables(): void
    {
        $this->seedAllGroups();

        [$code, $output] = $this->runCommand(['--group' => ['H']]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Unknown group "H"', $output);
        $this->assertStringNotContainsString('Group A ·', $output);
    }

    public function test_limit_option_truncates_each_table(): void
    {
        $this->seedAllGroups();

        [$code, $output] = $this->runCommand(['--group' => ['C'], '--limit' => 1]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Group C · ', $output);
        $this->assertStringContainsString('(4)', $output); // the group heading keeps the real total
        $this->assertStringContainsString('3 more not shown', $output);
        $this->assertStringContainsString('Bosuilstadion', $output);
        $this->assertStringNotContainsString('Complex Charlie Two', $output);
    }

    public function test_an_invalid_limit_fails(): void
    {
        foreach (['0', '-3', 'abc'] as $limit) {
            [$code, $output] = $this->runCommand(['--limit' => $limit]);

            $this->assertSame(1, $code, "limit {$limit}");
            $this->assertStringContainsString('--limit must be a positive integer', $output);
        }
    }

    public function test_without_apply_it_stays_a_dry_run_that_writes_nothing_in_fo_complexes(): void
    {
        // CLA-912 added `--apply`; the default is still the dry run of CLA-911 (the storing itself is tested in
        // ComplexSportsReviewTest).
        $this->seedAllGroups();
        $before = $this->rows('fo_complexes');

        [$code, $output] = $this->runCommand();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('DRY RUN', $output);
        $this->assertSame($before, $this->rows('fo_complexes'));
    }

    /** Rows as plain arrays, so they compare by value. */
    private function rows(string $table): array
    {
        return json_decode(json_encode(DB::table($table)->orderBy('id')->get()), true);
    }

    public function test_the_dry_run_writes_nothing_and_never_queries_the_erp(): void
    {
        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');
        Schema::connection('sqlsrv')->create('project', fn ($t) => $t->string('id'));

        $this->seedAllGroups();

        $tables = ['fo_complexes', 'fo_clients', 'intelligence_mirror_projects', 'intelligence_mirror_relation_group_members'];
        $before = array_map(fn ($t) => $this->rows($t), $tables);

        $statements = [];
        DB::listen(function (QueryExecuted $query) use (&$statements): void {
            $statements[] = [$query->connectionName, $query->sql];
        });

        [$code] = $this->runCommand();

        $this->assertSame(0, $code);
        $this->assertNotEmpty($statements);
        foreach ($statements as [$connection, $sql]) {
            $this->assertNotSame('sqlsrv', $connection, "ERP query: {$sql}");
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql, 'only SELECTs are allowed');
        }
        $after = array_map(fn ($t) => $this->rows($t), $tables);
        $this->assertSame($before, $after);
    }

    public function test_it_runs_on_an_empty_database(): void
    {
        [$code, $output] = $this->runCommand();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('DRY RUN', $output);
    }
}

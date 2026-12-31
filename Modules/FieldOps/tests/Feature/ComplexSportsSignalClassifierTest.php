<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Services\ComplexSportsSignalClassifier;
use Modules\FieldOps\Support\SportsSignalGroup;
use Modules\FieldOps\Support\SportsSignalReport;
use Modules\Intelligence\Models\MirrorRelationGroupMember;
use Modules\Performance\Models\Mirror\MirrorProject;
use Tests\TestCase;

/**
 * CLA-911 (019 phase 2, PR4) — groups A–G from the local mirror only.
 *
 * Group order, applied top-down (first match wins): A sports project at the
 * complex · B the client is a club · C only non-sports projects at the complex
 * · D the client only has sports projects · E the client only has non-sports
 * projects · F mixed client, no link · G no data.
 */
class ComplexSportsSignalClassifierTest extends TestCase
{
    use RefreshDatabase;

    private int $projectSeq = 0;

    /** Client with a unique ERP relation id. */
    private function client(int $relationId, string $name = 'Client'): FoClient
    {
        return FoClient::factory()->create(['relation_id' => $relationId, 'name' => $name]);
    }

    private function complex(FoClient $client, int $seq, array $overrides = []): Complex
    {
        return Complex::factory()->create(array_merge([
            'client_id' => $client->id,
            'relation_id' => $client->relation_id,
            'delivery_seq_nr' => $seq,
            'name' => "Complex {$client->relation_id}-{$seq}",
            'street' => "Teststraat {$seq}{$client->relation_id}",
            'city' => 'Alken',
            'zipcode' => '3570',
        ], $overrides));
    }

    private function project(FoClient $client, int $type, array $overrides = []): MirrorProject
    {
        $this->projectSeq++;

        return MirrorProject::create(array_merge([
            'id' => sprintf('P%05d', $this->projectSeq),
            'name' => 'Project',
            'relation_id' => $client->relation_id,
            'project_address_seq_nr' => null,
            'customer_type' => null,
            'project_address_text' => null,
            'type' => $type,
            'fl_active' => true,
        ], $overrides));
    }

    private function classify(): SportsSignalReport
    {
        return app(ComplexSportsSignalClassifier::class)->classify();
    }

    private function assertSignal(SportsSignalReport $report, Complex $complex, SportsSignalGroup $group, string $reason, ?string $link = null): void
    {
        $signal = $report->signalFor($complex->id);
        $this->assertNotNull($signal, "complex {$complex->id} was not classified");
        $this->assertSame($group, $signal->group, "group of complex {$complex->id} (reason {$signal->reason})");
        $this->assertSame($reason, $signal->reason);
        if ($link !== null) {
            $this->assertSame($link, $signal->link);
        }
    }

    // ── One fixture per group ───────────────────────────────────────────

    public function test_group_a_sports_project_at_the_complex(): void
    {
        $client = $this->client(100);
        $complex = $this->complex($client, 1);
        $this->complex($client, 2);
        $this->project($client, 4, ['project_address_seq_nr' => 1]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::A, 'sports_project_at_complex', 'address_seq');
    }

    public function test_group_a_also_accepts_project_type_5(): void
    {
        $client = $this->client(101);
        $complex = $this->complex($client, 1);
        $this->complex($client, 2);
        $this->project($client, 5, ['project_address_seq_nr' => 1]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::A, 'sports_project_at_complex');
    }

    public function test_group_b_client_in_a_club_relation_group(): void
    {
        $client = $this->client(110);
        $complex = $this->complex($client, 1);
        MirrorRelationGroupMember::create(['relation_id' => 110, 'group_id' => 103]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::B, 'client_in_club_group', 'none');
    }

    public function test_every_club_relation_group_102_to_106_makes_a_club(): void
    {
        foreach ([102, 103, 104, 105, 106] as $i => $groupId) {
            $client = $this->client(120 + $i);
            $complex = $this->complex($client, 1);
            MirrorRelationGroupMember::create(['relation_id' => $client->relation_id, 'group_id' => $groupId]);

            $this->assertSignal($this->classify(), $complex, SportsSignalGroup::B, 'client_in_club_group');
        }
    }

    public function test_a_non_club_relation_group_does_not_make_a_club(): void
    {
        $client = $this->client(130);
        $complex = $this->complex($client, 1);
        MirrorRelationGroupMember::create(['relation_id' => 130, 'group_id' => 101]);
        MirrorRelationGroupMember::create(['relation_id' => 130, 'group_id' => 107]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::G, 'no_erp_data');
    }

    public function test_group_b_client_whose_majority_of_projects_is_customer_type_2(): void
    {
        $client = $this->client(140);
        $complex = $this->complex($client, 1);
        $this->project($client, 1, ['customer_type' => 2]);
        $this->project($client, 1, ['customer_type' => 2]);
        $this->project($client, 1, ['customer_type' => 3]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::B, 'client_club_customer_type_majority');
    }

    public function test_group_c_only_non_sports_projects_at_the_complex(): void
    {
        $client = $this->client(150);
        $complex = $this->complex($client, 1);
        $this->complex($client, 2);
        $this->project($client, 1, ['project_address_seq_nr' => 1]);
        $this->project($client, 4, ['project_address_seq_nr' => 2]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::C, 'only_non_sports_projects_at_complex', 'address_seq');
    }

    public function test_group_d_client_only_has_sports_projects(): void
    {
        $client = $this->client(160);
        $this->complex($client, 1);
        $unlinked = $this->complex($client, 2);
        $this->project($client, 4, ['project_address_seq_nr' => 1]);

        $this->assertSignal($this->classify(), $unlinked, SportsSignalGroup::D, 'client_only_sports_projects', 'none');
    }

    public function test_group_e_client_only_has_non_sports_projects(): void
    {
        $client = $this->client(170);
        $this->complex($client, 1);
        $unlinked = $this->complex($client, 2);
        $this->project($client, 2, ['project_address_seq_nr' => 1]);

        $this->assertSignal($this->classify(), $unlinked, SportsSignalGroup::E, 'client_only_non_sports_projects', 'none');
    }

    public function test_group_f_mixed_client_without_a_link(): void
    {
        $client = $this->client(180);
        $this->complex($client, 1);
        $unlinked = $this->complex($client, 2);
        $this->project($client, 1, ['project_address_seq_nr' => 1]);
        // Sports project with a seq that matches no complex of the client: unlinked.
        $this->project($client, 4, ['project_address_seq_nr' => 99]);

        $this->assertSignal($this->classify(), $unlinked, SportsSignalGroup::F, 'client_mixed_projects_no_link', 'none');
    }

    public function test_group_g_no_data(): void
    {
        $client = $this->client(190);
        $complex = $this->complex($client, 1);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::G, 'no_erp_data', 'none');
    }

    public function test_a_complex_without_client_is_group_g(): void
    {
        $complex = Complex::factory()->create(['client_id' => null, 'relation_id' => null, 'delivery_seq_nr' => null]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::G, 'no_erp_data', 'none');
    }

    // ── Order A → G ─────────────────────────────────────────────────────

    public function test_a_complex_matching_several_groups_gets_the_first(): void
    {
        // A + B + D: sports project at the complex, club group, only sports projects.
        $client = $this->client(200);
        $complex = $this->complex($client, 1);
        $this->project($client, 4, ['project_address_seq_nr' => 1, 'customer_type' => 2]);
        MirrorRelationGroupMember::create(['relation_id' => 200, 'group_id' => 102]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::A, 'sports_project_at_complex');
    }

    public function test_b_comes_before_c_for_a_club_with_only_non_sports_projects_at_the_complex(): void
    {
        $client = $this->client(210);
        $complex = $this->complex($client, 1);
        $this->project($client, 1, ['project_address_seq_nr' => 1]);
        MirrorRelationGroupMember::create(['relation_id' => 210, 'group_id' => 103]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::B, 'client_in_club_group');
    }

    public function test_c_comes_before_e_when_both_hold(): void
    {
        $client = $this->client(220);
        $complex = $this->complex($client, 1);
        $this->project($client, 3, ['project_address_seq_nr' => 1]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::C, 'only_non_sports_projects_at_complex');
    }

    public function test_d_comes_before_f_and_e_before_f(): void
    {
        $sports = $this->client(230);
        $this->complex($sports, 1);
        $sportsOther = $this->complex($sports, 2);
        $this->project($sports, 5, ['project_address_seq_nr' => 1]);

        $other = $this->client(231);
        $this->complex($other, 1);
        $otherUnlinked = $this->complex($other, 2);
        $this->project($other, 6, ['project_address_seq_nr' => 1]);

        $report = $this->classify();
        $this->assertSame(SportsSignalGroup::D, $report->signalFor($sportsOther->id)->group);
        $this->assertSame(SportsSignalGroup::E, $report->signalFor($otherUnlinked->id)->group);
    }

    // ── Majority rule (the Derriks case) ────────────────────────────────

    public function test_one_customer_type_2_project_among_non_club_ones_is_not_a_club(): void
    {
        $client = $this->client(240, 'Derriks');
        $complex = $this->complex($client, 1);
        $this->complex($client, 2);
        $this->project($client, 1, ['customer_type' => 2]);
        $this->project($client, 1, ['customer_type' => 3]);
        $this->project($client, 1, ['customer_type' => 5]);
        $this->project($client, 1, ['customer_type' => 3]);

        $signal = $this->classify()->signalFor($complex->id);
        $this->assertNotSame(SportsSignalGroup::B, $signal->group);
        $this->assertSame(SportsSignalGroup::E, $signal->group);
    }

    public function test_an_exact_half_is_not_a_majority(): void
    {
        $client = $this->client(250);
        $complex = $this->complex($client, 1);
        $this->project($client, 1, ['customer_type' => 2]);
        $this->project($client, 1, ['customer_type' => 3]);

        $this->assertNotSame(SportsSignalGroup::B, $this->classify()->signalFor($complex->id)->group);
    }

    public function test_customer_type_0_and_null_are_unclassified_and_do_not_count_against_a_club(): void
    {
        $client = $this->client(260);
        $complex = $this->complex($client, 1);
        $this->project($client, 0, ['customer_type' => 2]);
        $this->project($client, 0, ['customer_type' => 2]);
        $this->project($client, 0, ['customer_type' => 0]);
        $this->project($client, 0, ['customer_type' => null]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::B, 'client_club_customer_type_majority');
    }

    // ── Type 0 = unclassified (not «Industrie») ─────────────────────────

    public function test_project_type_0_is_unclassified_not_non_sports(): void
    {
        $client = $this->client(270);
        $complex = $this->complex($client, 1);
        $this->complex($client, 2);
        $this->project($client, 0, ['project_address_seq_nr' => 1]);

        $signal = $this->classify()->signalFor($complex->id);
        $this->assertNotSame(SportsSignalGroup::C, $signal->group);
        $this->assertNotSame(SportsSignalGroup::E, $signal->group);
        // Only type-0 projects: no signal from them (CLA-922).
        $this->assertSame(SportsSignalGroup::F, $signal->group);
        $this->assertSame('client_only_unclassified_projects', $signal->reason);
    }

    // CLA-922 (owner, 2026-12-31): «Ignore type 0, treat it as no data».
    public function test_a_type_0_project_next_to_a_non_sports_one_does_not_block_c(): void
    {
        $client = $this->client(271);
        $complex = $this->complex($client, 1);
        $this->complex($client, 2);
        $this->project($client, 1, ['project_address_seq_nr' => 1]);
        $this->project($client, 0, ['project_address_seq_nr' => 1]);

        $this->assertSame(SportsSignalGroup::C, $this->classify()->signalFor($complex->id)->group);
    }

    public function test_type_0_projects_of_the_client_do_not_block_d(): void
    {
        $client = $this->client(272);
        $complex = $this->complex($client, 1);
        $this->complex($client, 2);
        $this->project($client, 4, ['project_address_seq_nr' => 99, 'customer_type' => 1]);
        $this->project($client, 0, ['project_address_seq_nr' => 98, 'customer_type' => 1]);

        $signal = $this->classify()->signalFor($complex->id);
        $this->assertSame(SportsSignalGroup::D, $signal->group);
        $this->assertSame('client_only_sports_projects', $signal->reason);
    }

    public function test_type_0_projects_of_the_client_do_not_block_e(): void
    {
        $client = $this->client(273);
        $complex = $this->complex($client, 1);
        $this->complex($client, 2);
        $this->project($client, 1, ['project_address_seq_nr' => 99, 'customer_type' => 1]);
        $this->project($client, 0, ['project_address_seq_nr' => 98, 'customer_type' => 1]);

        $signal = $this->classify()->signalFor($complex->id);
        $this->assertSame(SportsSignalGroup::E, $signal->group);
        $this->assertSame('client_only_non_sports_projects', $signal->reason);
    }

    public function test_a_client_with_classified_sports_and_non_sports_projects_and_no_link_is_still_f(): void
    {
        $client = $this->client(274);
        $complex = $this->complex($client, 1);
        $this->complex($client, 2);
        $this->project($client, 4, ['project_address_seq_nr' => 99, 'customer_type' => 1]);
        $this->project($client, 1, ['project_address_seq_nr' => 98, 'customer_type' => 1]);
        $this->project($client, 0, ['project_address_seq_nr' => 97, 'customer_type' => 1]);

        $signal = $this->classify()->signalFor($complex->id);
        $this->assertSame(SportsSignalGroup::F, $signal->group);
        $this->assertSame('client_mixed_projects_no_link', $signal->reason);
    }

    // ── The name is never a signal ──────────────────────────────────────

    public function test_a_group_c_complex_named_bosuilstadion_stays_c(): void
    {
        $client = $this->client(280);
        $complex = $this->complex($client, 1, ['name' => 'Bosuilstadion']);
        $this->complex($client, 2);
        $this->project($client, 1, ['project_address_seq_nr' => 1]);
        $this->project($client, 4, ['project_address_seq_nr' => 2]);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::C, 'only_non_sports_projects_at_complex');
    }

    public function test_sports_and_non_sports_names_change_nothing(): void
    {
        $client = $this->client(281);
        $sporty = $this->complex($client, 1, ['name' => 'Hockey Club Zwembad Sporthal Stadion']);
        $airport = $this->complex($client, 2, ['name' => 'Brussels Airport']);

        $report = $this->classify();
        $this->assertSame(SportsSignalGroup::G, $report->signalFor($sporty->id)->group);
        $this->assertSame(SportsSignalGroup::G, $report->signalFor($airport->id)->group);
    }

    // ── Links ───────────────────────────────────────────────────────────

    public function test_link_by_address_text_when_the_seq_nr_is_missing(): void
    {
        $client = $this->client(300);
        $first = $this->complex($client, 1, ['street' => 'Sportlaan 12', 'city' => 'Alken']);
        $second = $this->complex($client, 2, ['street' => 'Industrieweg 5', 'city' => 'Hasselt']);
        $this->project($client, 4, ['project_address_text' => "KV Alken\nSportlaan 12\n3570 Alken"]);

        $report = $this->classify();
        $this->assertSignal($report, $first, SportsSignalGroup::A, 'sports_project_at_complex', 'address_text');
        $this->assertSame('none', $report->signalFor($second->id)->link);
    }

    public function test_address_text_matching_ignores_case_accents_and_punctuation(): void
    {
        $client = $this->client(301);
        $this->complex($client, 1, ['street' => 'Bosuil-straat 7']);
        $second = $this->complex($client, 2, ['street' => 'Kerkstraat 3']);
        $this->project($client, 4, ['project_address_text' => 'KÉRKSTRAAT, 3 - BE3570']);

        $this->assertSame(SportsSignalGroup::A, $this->classify()->signalFor($second->id)->group);
    }

    public function test_address_text_needs_the_whole_house_number(): void
    {
        $client = $this->client(302);
        $short = $this->complex($client, 1, ['street' => 'Sportlaan 1']);
        $this->complex($client, 2, ['street' => 'Andere straat 9']);
        $this->project($client, 4, ['project_address_text' => 'Sportlaan 12']);

        $this->assertSame('none', $this->classify()->signalFor($short->id)->link);
    }

    public function test_the_seq_nr_link_wins_over_the_address_text(): void
    {
        $client = $this->client(303);
        $bySeq = $this->complex($client, 1, ['street' => 'Eerstestraat 1']);
        $byText = $this->complex($client, 2, ['street' => 'Tweedestraat 2']);
        $this->project($client, 4, ['project_address_seq_nr' => 1, 'project_address_text' => 'Tweedestraat 2']);

        $report = $this->classify();
        $this->assertSame('address_seq', $report->signalFor($bySeq->id)->link);
        $this->assertSame('none', $report->signalFor($byText->id)->link);
    }

    public function test_link_to_the_only_complex_of_the_client(): void
    {
        $client = $this->client(310);
        $complex = $this->complex($client, 1);
        $this->project($client, 4);

        $this->assertSignal($this->classify(), $complex, SportsSignalGroup::A, 'sports_project_at_complex', 'single_complex');
    }

    public function test_a_client_with_several_complexes_does_not_get_the_single_complex_link(): void
    {
        $client = $this->client(311);
        $first = $this->complex($client, 1);
        $second = $this->complex($client, 2);
        $this->project($client, 4);

        $report = $this->classify();
        $this->assertSame('none', $report->signalFor($first->id)->link);
        $this->assertSame('none', $report->signalFor($second->id)->link);
    }

    public function test_soft_deleted_complexes_are_not_classified_nor_counted_as_links(): void
    {
        $client = $this->client(312);
        $kept = $this->complex($client, 1);
        $gone = $this->complex($client, 2);
        $gone->delete();
        $this->project($client, 4);

        $report = $this->classify();
        $this->assertNull($report->signalFor($gone->id));
        $this->assertSame('single_complex', $report->signalFor($kept->id)->link);
    }

    public function test_link_method_counts(): void
    {
        $seq = $this->client(320);
        $this->complex($seq, 1);
        $this->project($seq, 4, ['project_address_seq_nr' => 1]);

        $text = $this->client(321);
        $this->complex($text, 1, ['street' => 'Textstraat 1']);
        $this->complex($text, 2, ['street' => 'Textstraat 2']);
        $this->project($text, 4, ['project_address_text' => 'Textstraat 2']);

        $single = $this->client(322);
        $this->complex($single, 1);
        $this->project($single, 4);

        $none = $this->client(323);
        $this->complex($none, 1);

        $report = $this->classify();
        $this->assertSame(
            ['address_seq' => 1, 'address_text' => 1, 'single_complex' => 1, 'none' => 2],
            $report->linkCounts(),
        );
        $this->assertSame(
            ['address_seq' => 1, 'address_text' => 1, 'single_complex' => 1],
            $report->projectStats['linked'],
        );
    }

    public function test_group_counts_include_every_group_even_when_empty(): void
    {
        $client = $this->client(330);
        $this->complex($client, 1);

        $counts = $this->classify()->groupCounts();

        $this->assertSame(['A', 'B', 'C', 'D', 'E', 'F', 'G'], array_keys($counts));
        $this->assertSame(['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'E' => 0, 'F' => 0, 'G' => 1], $counts);
    }

    public function test_project_stats_report_projects_without_data(): void
    {
        $client = $this->client(340);
        $this->complex($client, 1);
        $this->complex($client, 2);
        $this->project($client, 4, ['project_address_seq_nr' => 1, 'customer_type' => 2]); // linked, sports
        $this->project($client, 0, ['project_address_seq_nr' => 99, 'customer_type' => 0]); // unlinked, unclassified
        $this->project($client, 1, ['project_address_seq_nr' => 99, 'customer_type' => null]); // unlinked, customer type unknown
        // A project whose client is not a FieldOps client.
        MirrorProject::create(['id' => 'PX1', 'name' => 'x', 'relation_id' => 99999, 'type' => 4]);

        $stats = $this->classify()->projectStats;

        $this->assertSame(4, $stats['total']);
        $this->assertSame(1, $stats['linked']['address_seq']);
        $this->assertSame(2, $stats['unlinked']);
        $this->assertSame(1, $stats['no_client']);
        $this->assertSame(1, $stats['type_unclassified']);
        $this->assertSame(3, $stats['customer_type_unclassified']);
    }

    // ── Read-only: local tables only ────────────────────────────────────

    public function test_it_writes_nothing_and_never_queries_the_erp(): void
    {
        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');
        Schema::connection('sqlsrv')->create('project', fn ($t) => $t->string('id'));

        $client = $this->client(350);
        $this->complex($client, 1);
        $this->project($client, 4, ['project_address_seq_nr' => 1]);

        $statements = [];
        DB::listen(function (QueryExecuted $query) use (&$statements): void {
            $statements[] = [$query->connectionName, $query->sql];
        });
        $before = $this->rows();

        $this->classify();

        $this->assertSame($before, $this->rows());
        $this->assertNotEmpty($statements);
        foreach ($statements as [$connection, $sql]) {
            $this->assertNotSame('sqlsrv', $connection, "ERP query: {$sql}");
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
        }
    }

    /** fo_complexes as plain arrays, so they compare by value. */
    private function rows(): array
    {
        return json_decode(json_encode(DB::table('fo_complexes')->orderBy('id')->get()), true);
    }
}

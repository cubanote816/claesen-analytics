<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Services\ComplexRelationDeliverySyncService;
use Modules\FieldOps\Services\ComplexSportsFacilityService;
use Modules\FieldOps\Services\ComplexSportsSignalClassifier;
use Modules\FieldOps\Support\SportsReviewReason;
use Modules\Intelligence\Models\MirrorRelationGroupMember;
use Modules\Intelligence\Services\GeminiService;
use Modules\Performance\Models\Mirror\MirrorProject;
use Modules\Performance\Models\Mirror\MirrorRelationDelivery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-912 (019 phase 2, PR5) — the group A–G and the review reason are STORED (`--apply`, and nightly for every
 * complex without a manual decision, S14 (5)). They never change `is_sports_facility`, never override a manual decision, and «To review»
 * (reason C/E and no manual decision) is what the backoffice confirms.
 */
class ComplexSportsReviewTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/fieldops';

    private const REASON_C = 'only_non_sports_projects_at_complex';

    private const REASON_E = 'client_only_non_sports_projects';

    private int $projectSeq = 0;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        config(['services.google_geocoding.key' => 'test-geocoding-key']);
        Http::fake(['maps.googleapis.com/*' => Http::response([
            'status' => 'OK',
            'results' => [['geometry' => ['location' => ['lat' => 50.9, 'lng' => 5.5]]]],
        ])]);

        foreach (['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (['super_admin', 'admin', 'project_manager', 'technician'] as $role) {
            Role::findOrCreate($role, 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update']);
        }

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    // ---------------------------------------------------------------- helpers

    private function client(int $relationId, string $name): FoClient
    {
        return FoClient::factory()->create(['relation_id' => $relationId, 'name' => $name]);
    }

    private function complex(FoClient $client, int $seq, string $name, array $extra = []): Complex
    {
        return Complex::factory()->create($extra + [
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

    /** @return array<string, int> complex id per group A–G (second complexes of C, D, E, F are not returned) */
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
        $this->complex($c, 2, 'Complex Charlie Two');
        $this->project($c, 1, 1);
        $this->project($c, 1, 2);

        $d = $this->client(4, 'Client D');
        $this->complex($d, 1, 'Complex Delta One');
        $ids['D'] = $this->complex($d, 2, 'Complex Delta')->id;
        $this->project($d, 4, 1);

        $e = $this->client(5, 'Client E');
        $this->complex($e, 1, 'Complex Echo One');
        $ids['E'] = $this->complex($e, 2, 'Zwembad De Vloetlijn')->id;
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

    private function classify(array $options = []): array
    {
        $code = Artisan::call('fieldops:classify-sports-facilities', $options);

        return [$code, Artisan::output()];
    }

    private function decide(Complex $complex, bool $sports): void
    {
        app(ComplexSportsFacilityService::class)->setForComplexes([$complex->id], $sports, $this->admin);
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(): array
    {
        return json_decode(json_encode(DB::table('fo_complexes')->orderBy('id')->get()), true);
    }

    private function delivery(int $relationId, int $seq, string $name): MirrorRelationDelivery
    {
        return MirrorRelationDelivery::create([
            'relation_id' => $relationId, 'seq_nr' => $seq, 'name' => $name,
            'street' => 'Straat '.$seq, 'city' => 'Alken', 'zipcode' => 'BE3570', 'fl_active' => true,
        ]);
    }

    private function sync(): int
    {
        return Artisan::call('fieldops:sync-complexes-from-relation-deliveries');
    }

    // ---------------------------------------------------------------- schema

    public function test_migration_adds_two_nullable_columns_and_is_reversible(): void
    {
        $columns = ['sports_facility_erp_group', 'sports_facility_review_reason'];
        $this->assertTrue(Schema::hasColumns('fo_complexes', $columns));

        $complex = Complex::factory()->create();
        $row = DB::table('fo_complexes')->where('id', $complex->id)->first();
        $this->assertNull($row->sports_facility_erp_group);
        $this->assertNull($row->sports_facility_review_reason);

        $migration = require base_path('Modules/FieldOps/database/migrations/2026_12_30_045_add_sports_facility_review_to_fo_complexes.php');
        $migration->down();
        foreach ($columns as $column) {
            $this->assertFalse(Schema::hasColumn('fo_complexes', $column), "{$column} must be dropped");
        }
        // The previous columns (CLA-906) are untouched by the rollback.
        $this->assertTrue(Schema::hasColumns('fo_complexes', ['is_sports_facility', 'sports_facility_decided_at']));

        $migration->up();
        $this->assertTrue(Schema::hasColumns('fo_complexes', $columns));
        $migration->up(); // idempotent
    }

    // ---------------------------------------------------------------- --apply

    public function test_apply_stores_the_group_and_only_c_and_e_get_a_review_reason(): void
    {
        $ids = $this->seedAllGroups();

        [$code, $output] = $this->classify(['--apply' => true]);

        $this->assertSame(0, $code);
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $group) {
            $this->assertSame($group, Complex::find($ids[$group])->sports_facility_erp_group, "group of {$group}");
        }
        $this->assertSame(self::REASON_C, Complex::find($ids['C'])->sports_facility_review_reason);
        $this->assertSame(self::REASON_E, Complex::find($ids['E'])->sports_facility_review_reason);
        foreach (['A', 'B', 'D', 'F', 'G'] as $group) {
            $this->assertNull(Complex::find($ids[$group])->sports_facility_review_reason, "no review reason for {$group}");
        }
        $this->assertStringContainsString('APPLY', $output);
    }

    public function test_apply_never_changes_the_sports_flag_nor_who_decided_nor_version_nor_updated_at(): void
    {
        $ids = $this->seedAllGroups();
        $before = $this->rows();

        $this->classify(['--apply' => true]);

        $after = $this->rows();
        $this->assertCount(count($before), $after);
        foreach ($before as $i => $row) {
            $changed = array_keys(array_diff_assoc($after[$i], $row));
            $this->assertEmpty(
                array_diff($changed, ['sports_facility_erp_group', 'sports_facility_review_reason']),
                'only the group and the reason may change, changed: '.json_encode($changed),
            );
        }
        // Every complex is still a sports facility, including the ones to review (C and E).
        $this->assertSame(0, Complex::query()->where('is_sports_facility', false)->count());
        $this->assertNull(Complex::find($ids['C'])->sports_facility_decided_at);
        $this->assertNull(Complex::find($ids['C'])->sports_facility_decided_by_user_id);
    }

    public function test_apply_writes_only_two_columns_of_fo_complexes_and_never_queries_the_erp(): void
    {
        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');
        Schema::connection('sqlsrv')->create('project', fn ($t) => $t->string('id'));
        $this->seedAllGroups();

        $statements = [];
        DB::listen(function (QueryExecuted $query) use (&$statements): void {
            $statements[] = [$query->connectionName, $query->sql];
        });

        [$code] = $this->classify(['--apply' => true]);

        $this->assertSame(0, $code);
        $writes = 0;
        foreach ($statements as [$connection, $sql]) {
            $this->assertNotSame('sqlsrv', $connection, "ERP query: {$sql}");
            if (preg_match('/^\s*select\b/i', $sql)) {
                continue;
            }
            $writes++;
            $this->assertMatchesRegularExpression(
                '/^update [`"]fo_complexes[`"] set [`"]sports_facility_erp_group[`"] = \?, [`"]sports_facility_review_reason[`"] = \? where/i',
                $sql,
                'only the group and the reason are written: '.$sql,
            );
        }
        $this->assertGreaterThan(0, $writes);
    }

    public function test_apply_skips_complexes_with_a_manual_decision(): void
    {
        $ids = $this->seedAllGroups();
        $hidden = Complex::find($ids['C']);
        $confirmed = Complex::find($ids['E']);
        $this->decide($hidden, false);
        $this->decide($confirmed, true);
        $decidedAt = $hidden->fresh()->sports_facility_decided_at;

        [$code, $output] = $this->classify(['--apply' => true]);

        $this->assertSame(0, $code);
        foreach ([$hidden, $confirmed] as $complex) {
            $fresh = $complex->fresh();
            $this->assertNull($fresh->sports_facility_erp_group, 'a manual decision is not classified');
            $this->assertNull($fresh->sports_facility_review_reason);
        }
        $this->assertFalse($hidden->fresh()->is_sports_facility);
        $this->assertTrue($confirmed->fresh()->is_sports_facility);
        $this->assertEquals($decidedAt, $hidden->fresh()->sports_facility_decided_at);
        $this->assertSame($this->admin->id, $hidden->fresh()->sports_facility_decided_by_user_id);
        $this->assertMatchesRegularExpression('/skipped[^\n]*manual decision[^\n]*\b2\b/i', $output);
        // The others were classified.
        $this->assertSame('A', Complex::find($ids['A'])->sports_facility_erp_group);
    }

    public function test_a_manual_decision_made_after_a_previous_apply_wins_on_the_next_one(): void
    {
        $ids = $this->seedAllGroups();
        $this->classify(['--apply' => true]);
        $complex = Complex::find($ids['C']);
        $this->decide($complex, true);

        // The ERP now says something else; the decided complex keeps what it had.
        $client = FoClient::where('relation_id', 3)->first();
        $this->project($client, 4, 1);
        $this->classify(['--apply' => true]);

        $fresh = $complex->fresh();
        $this->assertSame('C', $fresh->sports_facility_erp_group);
        $this->assertSame(self::REASON_C, $fresh->sports_facility_review_reason);
        $this->assertTrue($fresh->is_sports_facility);
    }

    public function test_the_default_is_still_a_dry_run_that_writes_nothing_and_reports_what_apply_would_write(): void
    {
        $this->seedAllGroups();
        $before = $this->rows();

        [$code, $output] = $this->classify();

        $this->assertSame(0, $code);
        $this->assertSame($before, $this->rows());
        $this->assertStringContainsString('DRY RUN', $output);
        $this->assertStringContainsString('nothing is written', $output);
        // 9 complexes: A, B, C(+C2), D(+D1), E(+E1), F(+F1), G → all would get a group.
        $this->assertMatchesRegularExpression('/would write[^\n]*\b11\b/i', $output);
        $this->assertStringContainsString('--apply', $output);
        $this->assertStringNotContainsString('APPLY —', $output);
    }

    public function test_apply_reports_what_it_wrote_and_a_second_run_writes_nothing(): void
    {
        $this->seedAllGroups();

        [, $first] = $this->classify(['--apply' => true]);
        $this->assertMatchesRegularExpression('/written[^\n]*\b11\b/i', $first);
        // C (4 complexes) + E (1) are to review.
        $this->assertMatchesRegularExpression('/to review[^\n]*\b5\b/i', $first);

        $afterFirst = $this->rows();
        [$code, $second] = $this->classify(['--apply' => true]);

        $this->assertSame(0, $code);
        $this->assertSame($afterFirst, $this->rows());
        $this->assertMatchesRegularExpression('/written[^\n]*\b0\b/i', $second);
        $this->assertMatchesRegularExpression('/unchanged[^\n]*\b11\b/i', $second);
    }

    public function test_apply_updates_an_undecided_complex_when_the_erp_changes_and_clears_a_stale_reason(): void
    {
        $ids = $this->seedAllGroups();
        $this->classify(['--apply' => true]);
        $this->assertSame(self::REASON_C, Complex::find($ids['C'])->sports_facility_review_reason);

        // A sports project is now linked to the complex: group A, nothing to review any more.
        $this->project(FoClient::where('relation_id', 3)->first(), 4, 1);
        $this->classify(['--apply' => true]);

        $fresh = Complex::find($ids['C']);
        $this->assertSame('A', $fresh->sports_facility_erp_group);
        $this->assertNull($fresh->sports_facility_review_reason);
        $this->assertFalse(Complex::toReview()->whereKey($ids['C'])->exists());
    }

    public function test_apply_does_not_combine_with_group_and_writes_nothing(): void
    {
        $this->seedAllGroups();
        $before = $this->rows();

        [$code, $output] = $this->classify(['--apply' => true, '--group' => ['C']]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('--group', $output);
        $this->assertSame($before, $this->rows());
    }

    public function test_nothing_is_hidden_because_of_the_name(): void
    {
        $client = $this->client(11, 'Industrie NV');
        $this->project($client, 1, 1);
        $sportName = $this->complex($client, 1, 'Zwembad Skipiste Sportstraat Stadion');
        $industrialName = $this->complex($this->client(12, 'Voetbalclub'), 1, 'Industrie Park Fabriek');
        MirrorRelationGroupMember::create(['relation_id' => 12, 'group_id' => 103]);

        $this->classify(['--apply' => true]);

        // A sporty name with only non-sports projects goes to review; it is not hidden.
        $this->assertSame('C', $sportName->fresh()->sports_facility_erp_group);
        $this->assertTrue($sportName->fresh()->is_sports_facility);
        $this->assertSame('B', $industrialName->fresh()->sports_facility_erp_group);
        $this->assertSame(0, Complex::query()->where('is_sports_facility', false)->count());
    }

    // ---------------------------------------------------------------- To review

    public function test_to_review_is_a_review_reason_without_a_manual_decision(): void
    {
        $ids = $this->seedAllGroups();
        $this->classify(['--apply' => true]);

        // Group C (4 complexes: the ones linked to a non-sports project) and group E (1): 5 to review.
        $expected = Complex::query()->whereIn('sports_facility_erp_group', ['C', 'E'])->pluck('id')->all();
        $this->assertCount(5, $expected);
        $this->assertEqualsCanonicalizing($expected, Complex::toReview()->pluck('id')->all());

        // Confirming (sports or not) records the manual decision and takes it out of «To review».
        $this->decide(Complex::find($ids['C']), true);
        $this->decide(Complex::find($ids['E']), false);

        $left = Complex::toReview()->pluck('id')->all();
        $this->assertNotContains($ids['C'], $left);
        $this->assertNotContains($ids['E'], $left);
        // The classification stays stored as history of why it was reviewed.
        $this->assertSame(self::REASON_C, Complex::find($ids['C'])->sports_facility_review_reason);
    }

    public function test_a_deleted_complex_is_not_to_review(): void
    {
        $ids = $this->seedAllGroups();
        $this->classify(['--apply' => true]);
        Complex::find($ids['C'])->delete();

        $this->assertNotContains($ids['C'], Complex::toReview()->pluck('id')->all());
    }

    public function test_the_stored_reasons_are_the_ones_the_classifier_gives_to_c_and_e(): void
    {
        $this->seedAllGroups();
        $report = app(ComplexSportsSignalClassifier::class)->classify();

        $reasons = [];
        foreach (['C', 'E'] as $group) {
            foreach ($report->forGroup(\Modules\FieldOps\Support\SportsSignalGroup::from($group)) as $signal) {
                $reasons[] = $signal->reason;
            }
        }
        $this->assertNotEmpty($reasons);
        $this->assertEqualsCanonicalizing(SportsReviewReason::ALL, array_values(array_unique($reasons)));
    }

    // ---------------------------------------------------------------- nightly (every complex without a manual decision)

    public function test_the_sync_classifies_new_and_existing_complexes_without_a_manual_decision(): void
    {
        // An EXISTING complex whose only linked project is non-sports, group C (its delivery is not in the mirror, so the sync does not
        // touch the row): the nightly run now proposes «To review» for it, writing only group and reason.
        $old = $this->client(21, 'Old client');
        $existing = $this->complex($old, 1, 'Old complex');
        $this->project($old, 1, 1);
        DB::table('fo_complexes')->where('id', $existing->id)->update(['updated_at' => '2020-01-01 00:00:00']);
        $before = (array) DB::table('fo_complexes')->where('id', $existing->id)->first();

        // Two new complexes of a client whose only projects are non-sports: group E → To review, not hidden.
        $nonSports = $this->client(22, 'Airport NV');
        $this->project($nonSports, 1);
        $this->delivery(22, 1, 'Brussels Airport');
        $this->delivery(22, 2, 'Brussels Airport cargo');

        // A new complex of a club client: group B, sports, nothing to review.
        $club = $this->client(23, 'Tennisclub');
        MirrorRelationGroupMember::create(['relation_id' => 23, 'group_id' => 102]);
        $this->delivery(23, 1, 'Tennis courts');

        // A new complex with no ERP data: group G.
        $this->client(24, 'Unknown');
        $this->delivery(24, 1, 'Somewhere');

        $flagsBefore = Complex::query()->orderBy('id')->pluck('is_sports_facility', 'id')->all();

        $this->assertSame(0, $this->sync());

        $after = (array) DB::table('fo_complexes')->where('id', $existing->id)->first();
        $this->assertSame('C', $after['sports_facility_erp_group'], 'existing complexes are classified at night');
        $this->assertSame(self::REASON_C, $after['sports_facility_review_reason']);
        $this->assertSame(
            collect($before)->except(['sports_facility_erp_group', 'sports_facility_review_reason'])->all(),
            collect($after)->except(['sports_facility_erp_group', 'sports_facility_review_reason'])->all(),
            'only the group and the reason change: not the flag, not decided_*, not version, not updated_at',
        );

        $airports = Complex::query()->where('relation_id', 22)->get();
        $this->assertCount(2, $airports);
        foreach ($airports as $airport) {
            $this->assertSame('E', $airport->sports_facility_erp_group);
            $this->assertSame(self::REASON_E, $airport->sports_facility_review_reason);
            $this->assertTrue($airport->is_sports_facility, 'a new complex starts as sports, even when it goes to review');
            $this->assertNull($airport->sports_facility_decided_at);
        }

        $tennis = Complex::query()->where('relation_id', 23)->firstOrFail();
        $this->assertSame('B', $tennis->sports_facility_erp_group);
        $this->assertNull($tennis->sports_facility_review_reason);
        $this->assertTrue($tennis->is_sports_facility);

        $unknown = Complex::query()->where('relation_id', 24)->firstOrFail();
        $this->assertSame('G', $unknown->sports_facility_erp_group);
        $this->assertTrue($unknown->is_sports_facility);

        $this->assertEqualsCanonicalizing(
            [$existing->id, ...$airports->pluck('id')->all()],
            Complex::toReview()->pluck('id')->all(),
        );
        // Nothing is hidden by the night and no flag changed.
        $this->assertSame(0, Complex::query()->where('is_sports_facility', false)->count());
        foreach ($flagsBefore as $id => $flag) {
            $this->assertSame((bool) $flag, (bool) Complex::query()->find($id)->is_sports_facility);
        }
    }

    public function test_the_sync_never_touches_a_complex_with_a_manual_decision(): void
    {
        $client = $this->client(25, 'Airport NV');
        $this->project($client, 1);
        $hiddenByHand = $this->complex($client, 1, 'Hidden by hand');
        $shownByHand = $this->complex($client, 2, 'Shown by hand');
        $undecided = $this->complex($client, 3, 'Undecided');
        $this->decide($hiddenByHand, false);
        $this->decide($shownByHand, true);
        // What an earlier run stored; the night would now say E for all three.
        DB::table('fo_complexes')->whereIn('id', [$hiddenByHand->id, $shownByHand->id, $undecided->id])
            ->update(['sports_facility_erp_group' => 'G', 'sports_facility_review_reason' => null]);
        DB::table('fo_complexes')->where('id', $shownByHand->id)
            ->update(['sports_facility_erp_group' => 'C', 'sports_facility_review_reason' => self::REASON_C]);
        $decidedBefore = [
            'hidden' => (array) DB::table('fo_complexes')->where('id', $hiddenByHand->id)->first(),
            'shown' => (array) DB::table('fo_complexes')->where('id', $shownByHand->id)->first(),
        ];

        $this->assertSame(0, $this->sync());

        $this->assertSame($decidedBefore['hidden'], (array) DB::table('fo_complexes')->where('id', $hiddenByHand->id)->first());
        $this->assertSame($decidedBefore['shown'], (array) DB::table('fo_complexes')->where('id', $shownByHand->id)->first());
        $this->assertFalse($hiddenByHand->fresh()->is_sports_facility);
        $this->assertTrue($shownByHand->fresh()->is_sports_facility);
        $this->assertSame($this->admin->id, $hiddenByHand->fresh()->sports_facility_decided_by_user_id);

        // The undecided one beside them is classified.
        $this->assertSame('E', $undecided->fresh()->sports_facility_erp_group);
        $this->assertSame(self::REASON_E, $undecided->fresh()->sports_facility_review_reason);
        $this->assertEqualsCanonicalizing([$undecided->id], Complex::toReview()->pluck('id')->all());
    }

    public function test_a_complex_that_stops_being_c_or_e_leaves_to_review_and_its_reason_is_cleared(): void
    {
        $client = $this->client(26, 'Was non sports');
        $complex = $this->complex($client, 1, 'Sporthal');
        // An earlier night put it in review (only non-sports projects)…
        DB::table('fo_complexes')->where('id', $complex->id)->update([
            'sports_facility_erp_group' => 'E', 'sports_facility_review_reason' => self::REASON_E,
        ]);
        $this->assertSame([$complex->id], Complex::toReview()->pluck('id')->all());
        // …and now the ERP has a sports project for the complex (group A).
        $this->project($client, 4, 1);

        $this->assertSame(0, $this->sync());

        $fresh = $complex->fresh();
        $this->assertSame('A', $fresh->sports_facility_erp_group);
        $this->assertNull($fresh->sports_facility_review_reason, 'the reason disappears with the signal');
        $this->assertSame([], Complex::toReview()->pluck('id')->all());
        $this->assertTrue($fresh->is_sports_facility);
        $this->assertNull($fresh->sports_facility_decided_at);
    }

    public function test_a_restored_complex_is_classified_and_a_second_sync_keeps_the_proposal_current(): void
    {
        $client = $this->client(31, 'Airport NV');
        $this->project($client, 1);
        $deleted = $this->complex($client, 1, 'Deleted before');
        $deleted->delete();
        $this->delivery(31, 1, 'Deleted before');
        $this->delivery(31, 2, 'New one');

        $this->sync();

        $restored = Complex::query()->find($deleted->id);
        $this->assertNotNull($restored, 'the sync restored it');
        $this->assertSame('E', $restored->sports_facility_erp_group, 'restored = a non-deleted complex without a decision: classified');
        $new = Complex::query()->where('relation_id', 31)->where('delivery_seq_nr', 2)->firstOrFail();
        $this->assertSame('E', $new->sports_facility_erp_group);

        // Same night again: the proposal is recomputed from the mirror, so a stale value heals.
        DB::table('fo_complexes')->where('id', $new->id)->update(['sports_facility_erp_group' => 'G', 'sports_facility_review_reason' => null]);
        $this->sync();
        $this->assertSame('E', $new->fresh()->sports_facility_erp_group);
        $this->assertSame(self::REASON_E, $new->fresh()->sports_facility_review_reason);
    }

    public function test_a_manual_decision_survives_the_following_nightly_syncs(): void
    {
        $client = $this->client(41, 'Airport NV');
        $this->project($client, 1);
        $this->delivery(41, 1, 'Brussels Airport');
        $this->sync();
        $complex = Complex::query()->where('relation_id', 41)->firstOrFail();
        $this->decide($complex, false);

        $this->delivery(41, 2, 'Second site');
        $this->sync();

        $fresh = $complex->fresh();
        $this->assertFalse($fresh->is_sports_facility);
        $this->assertSame($this->admin->id, $fresh->sports_facility_decided_by_user_id);
    }

    public function test_the_service_exposes_the_ids_it_created_and_the_second_run_creates_none(): void
    {
        $client = $this->client(51, 'Alken');
        $this->delivery(51, 1, 'Sporthal');
        $service = app(ComplexRelationDeliverySyncService::class);

        $this->assertSame(1, $service->sync());
        $created = $service->createdComplexIds();
        $this->assertSame([Complex::query()->where('relation_id', 51)->value('id')], $created);

        $this->assertSame(1, $service->sync());
        $this->assertSame([], $service->createdComplexIds(), 'the second run creates nothing');

        // Existing complexes are classified every night, even when the run creates nothing.
        $this->assertSame(0, $this->sync());
        $this->assertSame('G', Complex::query()->where('relation_id', 51)->firstOrFail()->sports_facility_erp_group);
        $this->assertNotNull($client->fresh());
    }

    public function test_a_failing_classification_does_not_fail_the_nightly_sync(): void
    {
        $this->client(61, 'Alken');
        $this->delivery(61, 1, 'Sporthal');
        $this->mock(ComplexSportsSignalClassifier::class, fn ($m) => $m->shouldReceive('classify')->andThrow(new \RuntimeException('mirror unavailable')));

        $this->assertSame(0, $this->sync());

        $complex = Complex::query()->where('relation_id', 61)->firstOrFail();
        $this->assertTrue($complex->is_sports_facility);
        $this->assertNull($complex->sports_facility_erp_group);
    }

    public function test_a_failing_classification_leaves_existing_complexes_untouched_and_does_not_fail_the_sync(): void
    {
        $client = $this->client(62, 'Old client');
        $existing = $this->complex($client, 1, 'Old complex');
        $this->project($client, 1, 1);
        $this->delivery(62, 2, 'Second site');
        $this->mock(ComplexSportsSignalClassifier::class, fn ($m) => $m->shouldReceive('classify')->andThrow(new \RuntimeException('mirror unavailable')));

        $this->assertSame(0, $this->sync());
        $this->assertStringContainsString('could not be classified', Artisan::output());

        $this->assertNull($existing->fresh()->sports_facility_erp_group);
        $this->assertNull($existing->fresh()->sports_facility_review_reason);
        $this->assertSame(2, Complex::query()->where('relation_id', 62)->count(), 'the complexes of the sync are saved');
    }

    public function test_the_nightly_schedule_is_not_changed_by_the_classification(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->map(fn ($event) => $event->command)
            ->filter(fn ($command) => str_contains((string) $command, 'classify-sports'));

        $this->assertCount(0, $events, 'the classification runs inside the existing sync command, not as a new schedule');
    }

    // ---------------------------------------------------------------- access

    public function test_the_api_cannot_write_the_group_or_the_reason(): void
    {
        $complex = Complex::factory()->create(['client_id' => FoClient::factory()->create()->id]);
        $technician = User::factory()->create();
        $technician->assignRole('technician');

        foreach ([$this->admin, $technician] as $user) {
            $this->app['auth']->forgetGuards();
            $this->withToken($user->createToken('cla-912')->plainTextToken)
                ->patchJson(self::BASE."/complexes/{$complex->id}", [
                    'zoom' => 15,
                    'sports_facility_erp_group' => 'C',
                    'sports_facility_review_reason' => self::REASON_C,
                ]);
        }

        $fresh = $complex->fresh();
        $this->assertNull($fresh->sports_facility_erp_group);
        $this->assertNull($fresh->sports_facility_review_reason);
    }

    public function test_the_group_and_the_reason_are_not_mass_assignable(): void
    {
        $complex = Complex::factory()->create();
        $complex->fill(['sports_facility_erp_group' => 'C', 'sports_facility_review_reason' => self::REASON_C])->save();

        $fresh = $complex->fresh();
        $this->assertNull($fresh->sports_facility_erp_group);
        $this->assertNull($fresh->sports_facility_review_reason);
    }
}

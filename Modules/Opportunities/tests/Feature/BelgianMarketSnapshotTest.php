<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\NoticeAccreditation;
use Modules\Opportunities\Models\NoticeTedReference;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Support\BelgianMarketSnapshot;
use Modules\Opportunities\Support\ClaesenIdentity;
use Tests\TestCase;

/**
 * CLA-753 T1b — the read model behind the management page "Belgische markt".
 * Database only: no HTTP, no live call.
 */
class BelgianMarketSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();

        $this->now = CarbonImmutable::parse('2026-11-30 10:00:00');
    }

    private function source(string $namespace): OpportunitySource
    {
        return OpportunitySource::firstOrCreate(['namespace' => $namespace], ['name' => strtoupper($namespace), 'is_enabled' => true]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function notice(string $namespace, array $overrides = [], ?Opportunity $opportunity = null): OpportunityNotice
    {
        $source = $this->source($namespace);
        $opportunity ??= Opportunity::factory()->for($source, 'source')->create();

        return OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create(array_merge([
            'country_code' => 'BE',
            'cpv_codes' => ['45316110'],
            'published_at' => '2026-06-03 00:00:00',
            'observed_at' => '2026-06-04 00:00:00',
        ], $overrides));
    }

    private function award(string $identifier, string $name, array $overrides = []): OpportunityNotice
    {
        return $this->notice('bosa', array_merge([
            'source_status' => 'E4',
            'normalized_status' => OpportunityStatus::Complete,
            'winner_identifier' => $identifier,
            'winner_name' => $name,
        ], $overrides));
    }

    /**
     * @param  list<array<string, mixed>>  $flags
     */
    private function evaluate(OpportunityNotice $notice, float $fit, string $tier = 'core', array $flags = []): void
    {
        DB::table('opportunities_evaluations')->insert([
            'opportunity_id' => $notice->opportunity_id,
            'opportunity_notice_id' => $notice->id,
            'scoring_version' => 'v2',
            'parameters_snapshot' => json_encode([]),
            'input_hash' => hash('sha256', Str::random(16)),
            'tier' => 'needs_review',
            'hard_filter' => json_encode([]),
            'axes' => json_encode(['technical_fit' => ['known' => true, 'points' => 85, 'basis' => [
                ['code' => 'cpv_in_scope', 'params' => ['in_scope' => $tier !== 'none', 'tier' => $tier], 'evidence' => null],
            ]]]),
            'flags' => json_encode($flags),
            'fit_score' => $fit,
            'profitability_status' => 'unknown_needs_review',
            'ai_status' => 'succeeded',
            'evaluated_at' => $this->now,
            'created_at' => $this->now,
        ]);
    }

    private function build(): array
    {
        return (new BelgianMarketSnapshot)->build($this->now, 2026);
    }

    // ---- ClaesenIdentity ------------------------------------------------

    public function test_the_claesen_kbo_matches_however_bosa_spells_it(): void
    {
        foreach (['0413.993.228', 'BE 0413993228', '0413993228', 'BE0413.993.228', '413993228'] as $spelling) {
            $this->assertTrue(ClaesenIdentity::matches($spelling), $spelling);
        }

        foreach (['0413.993.229', '', null, 'keine Angabe', '04139932281'] as $other) {
            $this->assertFalse(ClaesenIdentity::matches($other), (string) $other);
        }
    }

    // ---- wins -----------------------------------------------------------

    public function test_wins_are_the_bosa_awards_claesen_won_this_year_newest_first_with_their_ted_status(): void
    {
        $buyer = Buyer::factory()->create(['opportunity_source_id' => $this->source('bosa')->id, 'display_name' => 'Fluvius System Operator']);
        $alsoOnTed = $this->award('0413993228', 'Claesen NV', ['title' => 'SOV Dilbeek', 'published_at' => '2026-06-03', 'buyer_id' => $buyer->id]);
        NoticeTedReference::create(['opportunity_notice_id' => $alsoOnTed->id, 'publication_number' => '379893-2026', 'observed_at' => $this->now]);
        $this->award('0413.993.228', 'Claesen BVBA', ['title' => 'SOV Wevelgem', 'published_at' => '2026-09-08']);

        $wins = $this->build()['wins'];

        $this->assertSame(['SOV Wevelgem', 'SOV Dilbeek'], array_column($wins, 'title'));
        $this->assertTrue($wins[0]['only_on_bosa']);
        $this->assertSame([], $wins[0]['ted_numbers']);
        $this->assertFalse($wins[1]['only_on_bosa']);
        $this->assertSame(['379893-2026'], $wins[1]['ted_numbers']);
        $this->assertSame('Fluvius System Operator', $wins[1]['buyer']);
        $this->assertSame('2026-06-03', $wins[1]['published_on']);
        // CLA-753 T4: each win can be opened at its source and in Kansen.
        $this->assertSame($alsoOnTed->evidence_locator, $wins[1]['evidence_url']);
        $this->assertSame($alsoOnTed->opportunity_id, $wins[1]['opportunity_id']);
    }

    public function test_wins_exclude_other_years_competitions_other_companies_and_other_sources(): void
    {
        $this->award('0413993228', 'Claesen NV', ['published_at' => '2025-12-20']);
        $this->award('0413993228', 'Claesen NV', ['source_status' => '16', 'normalized_status' => OpportunityStatus::Active]);
        $this->award('0123456789', 'FACE BVBA');
        $this->notice('ted', ['source_status' => 'result', 'winner_identifier' => '0413993228', 'winner_name' => 'Claesen NV']);

        $this->assertSame([], $this->build()['wins']);
    }

    // ---- visibility -----------------------------------------------------

    public function test_visibility_counts_belgian_in_scope_bosa_opportunities_once(): void
    {
        $revised = $this->notice('bosa');
        $this->notice('bosa', ['observed_at' => '2026-07-01 00:00:00'], $revised->opportunity);
        $this->notice('bosa');
        $this->notice('bosa', ['cpv_codes' => ['72000000']]);
        $this->notice('bosa', ['country_code' => 'NL']);
        $this->notice('bosa', ['published_at' => '2025-06-03 00:00:00']);

        $visibility = $this->build()['visibility'];

        $this->assertSame(2, $visibility['bosa']);
        $this->assertSame('2026-07-01', $visibility['bosa_observed_on']);
    }

    public function test_visibility_counts_what_bosa_itself_does_not_link_to_ted(): void
    {
        // CLA-753: a BOSA-vs-TED ratio from the database depends on how much
        // TED was loaded, and TED serves only ~90 days (measured 120,5x in
        // dev against a real 3,7x). What BOSA links to TED does not.
        $linked = $this->notice('bosa');
        NoticeTedReference::create(['opportunity_notice_id' => $linked->id, 'publication_number' => '381782-2026', 'observed_at' => $this->now]);
        $this->notice('bosa');
        $this->notice('bosa');
        $this->notice('ted');

        $visibility = $this->build()['visibility'];

        $this->assertSame(3, $visibility['bosa']);
        $this->assertSame(2, $visibility['bosa_without_ted']);
        $this->assertSame(67, $visibility['bosa_without_ted_percent']);
        $this->assertArrayNotHasKey('ratio', $visibility);
        $this->assertArrayNotHasKey('ted', $visibility);
    }

    public function test_visibility_splits_competitions_from_awards(): void
    {
        // CLA-753 T5: the card mixed tenders Claesen can still bid on with
        // contracts already awarded.
        $competition = $this->notice('bosa', ['source_status' => '16', 'normalized_status' => OpportunityStatus::Active]);
        NoticeTedReference::create(['opportunity_notice_id' => $competition->id, 'publication_number' => '381782-2026', 'observed_at' => $this->now]);
        $this->notice('bosa', ['source_status' => '16', 'normalized_status' => OpportunityStatus::Active]);
        $this->award('0123456789', 'FACE BVBA');

        $visibility = $this->build()['visibility'];

        $this->assertSame(['total' => 2, 'without_ted' => 1], $visibility['competitions']);
        $this->assertSame(['total' => 1, 'without_ted' => 1], $visibility['awards']);
    }

    public function test_visibility_has_no_percentage_without_bosa_notices(): void
    {
        $visibility = $this->build()['visibility'];

        $this->assertSame(0, $visibility['bosa']);
        $this->assertSame(0, $visibility['bosa_without_ted']);
        $this->assertNull($visibility['bosa_without_ted_percent']);
    }

    // ---- open -----------------------------------------------------------

    public function test_open_lists_belgian_competitions_still_open_in_ranking_order(): void
    {
        $open = ['normalized_status' => OpportunityStatus::Active];
        $adjacent = $this->notice('bosa', $open + ['title' => 'Electriciteitswerken', 'submission_deadline_at' => '2026-12-02 12:00:00']);
        $core = $this->notice('bosa', $open + ['title' => 'Standaard lichtmasten', 'submission_deadline_at' => '2026-12-10 12:00:00']);
        $closed = $this->notice('bosa', $open + ['title' => 'Gesloten', 'submission_deadline_at' => '2026-11-20 12:00:00']);
        $dutch = $this->notice('bosa', $open + ['title' => 'Nederland', 'country_code' => 'NL', 'submission_deadline_at' => '2026-12-05 12:00:00']);
        $this->evaluate($adjacent, 55.0, 'adjacent', [['code' => 'short_preparation', 'params' => [], 'evidence' => null]]);
        $this->evaluate($core, 85.0, 'core');
        $this->evaluate($closed, 85.0, 'core');
        $this->evaluate($dutch, 85.0, 'core');
        NoticeAccreditation::create(['opportunity_notice_id' => $adjacent->id, 'category' => 'P1', 'class' => 2, 'observed_at' => $this->now]);

        $result = $this->build()['open'];

        $this->assertSame(2, $result['total']);
        $this->assertSame(1, $result['core']);
        $this->assertSame(['Standaard lichtmasten', 'Electriciteitswerken'], array_column($result['items'], 'title'));
        $this->assertSame(85.0, $result['items'][0]['fit']);
        $this->assertSame('2026-12-10', $result['items'][0]['deadline_on']);
        $this->assertSame([], $result['items'][0]['accreditations']);
        $this->assertFalse($result['items'][0]['short_preparation']);
        $this->assertSame([['category' => 'P1', 'class' => 2]], $result['items'][1]['accreditations']);
        $this->assertTrue($result['items'][1]['short_preparation']);
        // CLA-753 T4: each open tender can be opened in Kansen and at its source.
        $this->assertSame($core->opportunity_id, $result['items'][0]['opportunity_id']);
        $this->assertSame($core->evidence_locator, $result['items'][0]['evidence_url']);
    }

    public function test_open_is_capped_but_counts_everything(): void
    {
        foreach (range(1, 3) as $i) {
            $notice = $this->notice('bosa', ['normalized_status' => OpportunityStatus::Active, 'submission_deadline_at' => "2026-12-0{$i} 12:00:00"]);
            $this->evaluate($notice, 85.0 - $i);
        }

        $result = (new BelgianMarketSnapshot)->build($this->now, 2026, openLimit: 2);

        $this->assertSame(3, $result['open']['total']);
        $this->assertCount(2, $result['open']['items']);
    }

    // ---- competitors ----------------------------------------------------

    public function test_competitors_are_core_lighting_winners_grouped_by_company_without_claesen(): void
    {
        $this->award('BE 0123.456.789', 'FACE BVBA');
        $this->award('0123456789', 'FACE bv');
        $this->award('BE 0123.456.789', 'FACE BVBA');
        $this->award('0999888777', 'Niagara bv');
        $this->award('0413993228', 'Claesen NV');
        $this->award('0555444333', 'Electro Adjacent', ['cpv_codes' => ['45310000']]);
        $this->award('0555444333', 'Electro Adjacent', ['cpv_codes' => ['45316110'], 'published_at' => '2025-03-01 00:00:00']);
        $this->award('', 'Geen Nummer bvba');

        $competitors = $this->build()['competitors'];

        $this->assertSame([
            ['name' => 'FACE BVBA', 'wins' => 3],
            ['name' => 'Geen Nummer bvba', 'wins' => 1],
            ['name' => 'Niagara bv', 'wins' => 1],
        ], array_map(static fn (array $c): array => ['name' => $c['name'], 'wins' => $c['wins']], $competitors));
    }

    public function test_each_competitor_lists_the_awards_it_won_newest_first(): void
    {
        // CLA-753 T5: a name and a count told management nothing; each
        // competitor now carries the awards behind its count.
        $buyer = Buyer::factory()->create(['opportunity_source_id' => $this->source('bosa')->id, 'display_name' => 'Gemeente Sint-Pieters-Leeuw']);
        $older = $this->award('0123456789', 'APK Infra West NV', ['title' => 'Openbare verlichting Halle', 'published_at' => '2026-03-01 00:00:00']);
        $newer = $this->award('0123456789', 'APK Infra West NV', ['title' => 'Ledverlichting voor 4 voetballocaties', 'published_at' => '2026-09-28 00:00:00', 'buyer_id' => $buyer->id]);

        $awards = $this->build()['competitors'][0]['awards'];

        $this->assertSame(['Ledverlichting voor 4 voetballocaties', 'Openbare verlichting Halle'], array_column($awards, 'title'));
        $this->assertSame('Gemeente Sint-Pieters-Leeuw', $awards[0]['buyer']);
        $this->assertSame('2026-09-28', $awards[0]['published_on']);
        $this->assertSame($newer->evidence_locator, $awards[0]['evidence_url']);
        $this->assertSame($newer->opportunity_id, $awards[0]['opportunity_id']);
        $this->assertSame($older->opportunity_id, $awards[1]['opportunity_id']);
    }

    public function test_an_empty_database_yields_empty_sections(): void
    {
        $snapshot = $this->build();

        $this->assertSame([], $snapshot['wins']);
        $this->assertSame(0, $snapshot['visibility']['bosa']);
        $this->assertSame(0, $snapshot['open']['total']);
        $this->assertSame([], $snapshot['open']['items']);
        $this->assertSame([], $snapshot['competitors']);
    }
}

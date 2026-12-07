<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\CompetitorIntelligence;
use Tests\TestCase;

/**
 * CLA-423 (OPP-106) — CompetitorIntelligence aggregates a raw winner_name's
 * notice history: win count, CPV frequency, and typical value per currency
 * (never blended across currencies). No cross-source competitor identity --
 * winner_name is exactly the raw string TenderNedRecordMapper persisted
 * (CLA-423 Work Unit 1), same "no fabricated normalization" rule as
 * BuyerIntelligence's sourceStatusBreakdown.
 */
class CompetitorIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A notice's opportunity_source_id must match its Opportunity's source
     * (opportunities_notices_opp_source_consistency_fk). Unlike
     * BuyerIntelligenceTest, no buyer_id is set here, so the
     * buyer_source_consistency_fk (nullable column, not enforced when
     * null) never applies.
     */
    private function noticeAttributes(): array
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        return [
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $opportunity->opportunity_source_id,
        ];
    }

    public function test_a_winner_with_no_notices_returns_an_empty_valid_summary(): void
    {
        $summary = (new CompetitorIntelligence)->summarize('Nobody BV');

        $this->assertSame(0, $summary->winCount);
        $this->assertSame([], $summary->topCpvCodes);
        $this->assertSame([], $summary->typicalValueByCurrency);
    }

    public function test_cpv_codes_are_flattened_and_counted_across_notices(): void
    {
        OpportunityNotice::factory()->create([...$this->noticeAttributes(), 'winner_name' => 'Lichtinstallaties BV', 'cpv_codes' => ['45311000', '45316100']]);
        OpportunityNotice::factory()->create([...$this->noticeAttributes(), 'winner_name' => 'Lichtinstallaties BV', 'cpv_codes' => ['45311000']]);

        $summary = (new CompetitorIntelligence)->summarize('Lichtinstallaties BV');

        $this->assertSame(2, $summary->winCount);
        $this->assertSame(['45311000' => 2, '45316100' => 1], $summary->topCpvCodes);
    }

    public function test_typical_value_is_never_blended_across_currencies(): void
    {
        OpportunityNotice::factory()->create([...$this->noticeAttributes(), 'winner_name' => 'Lichtinstallaties BV', 'value_amount' => '1000.0000', 'value_currency' => 'EUR']);
        OpportunityNotice::factory()->create([...$this->noticeAttributes(), 'winner_name' => 'Lichtinstallaties BV', 'value_amount' => '3000.0000', 'value_currency' => 'EUR']);
        OpportunityNotice::factory()->create([...$this->noticeAttributes(), 'winner_name' => 'Lichtinstallaties BV', 'value_amount' => '500.0000', 'value_currency' => 'USD']);

        $summary = (new CompetitorIntelligence)->summarize('Lichtinstallaties BV');

        $this->assertSame('2000.0000', $summary->typicalValueByCurrency['EUR']);
        $this->assertSame('500.0000', $summary->typicalValueByCurrency['USD']);
    }

    public function test_a_notice_without_a_known_value_is_excluded_not_zeroed(): void
    {
        OpportunityNotice::factory()->create([...$this->noticeAttributes(), 'winner_name' => 'Lichtinstallaties BV', 'value_amount' => '1000.0000', 'value_currency' => 'EUR']);
        OpportunityNotice::factory()->unknownValue()->create([...$this->noticeAttributes(), 'winner_name' => 'Lichtinstallaties BV']);

        $summary = (new CompetitorIntelligence)->summarize('Lichtinstallaties BV');

        $this->assertSame(2, $summary->winCount);
        $this->assertSame('1000.0000', $summary->typicalValueByCurrency['EUR']);
        $this->assertCount(1, $summary->typicalValueByCurrency);
    }

    public function test_only_notices_belonging_to_this_winner_name_are_counted(): void
    {
        OpportunityNotice::factory()->create([...$this->noticeAttributes(), 'winner_name' => 'Lichtinstallaties BV']);
        OpportunityNotice::factory()->create([...$this->noticeAttributes(), 'winner_name' => 'Andere BV']);
        OpportunityNotice::factory()->create([...$this->noticeAttributes(), 'winner_name' => null]);

        $summary = (new CompetitorIntelligence)->summarize('Lichtinstallaties BV');

        $this->assertSame(1, $summary->winCount);
    }
}

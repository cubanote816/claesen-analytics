<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Services\BuyerIntelligence;
use Tests\TestCase;

/**
 * CLA-422 (OPP-105) — BuyerIntelligence aggregates a single buyer's notice
 * history: notice count, CPV frequency, typical value per currency (never
 * blended across currencies), and a raw (not normalized) source-status
 * breakdown. Cross-source deduplication is explicitly out of scope --
 * Buyer stays one row per source, exactly as CLA-410 already models it.
 */
class BuyerIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A notice's opportunity_source_id must match both its Opportunity's
     * source (opp_source_consistency_fk) AND its Buyer's source
     * (buyer_source_consistency_fk). OpportunityNotice::factory() defaults
     * opportunity_id/opportunity_source_id to independent, unrelated
     * factories, so tests must build the Opportunity from the buyer's own
     * source and pass both ids explicitly to every notice.
     */
    private function noticeAttributesFor(Buyer $buyer): array
    {
        $opportunity = Opportunity::factory()->for($buyer->source, 'source')->create();

        return [
            'buyer_id' => $buyer->id,
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $opportunity->opportunity_source_id,
        ];
    }

    public function test_a_buyer_with_no_notices_returns_an_empty_valid_summary(): void
    {
        $buyer = Buyer::factory()->create();

        $summary = (new BuyerIntelligence)->summarize($buyer);

        $this->assertSame(0, $summary->noticeCount);
        $this->assertSame([], $summary->topCpvCodes);
        $this->assertSame([], $summary->typicalValueByCurrency);
        $this->assertSame([], $summary->sourceStatusBreakdown);
    }

    public function test_cpv_codes_are_flattened_and_counted_across_notices(): void
    {
        $buyer = Buyer::factory()->create();
        OpportunityNotice::factory()->create([...$this->noticeAttributesFor($buyer), 'cpv_codes' => ['45311000', '45316100']]);
        OpportunityNotice::factory()->create([...$this->noticeAttributesFor($buyer), 'cpv_codes' => ['45311000']]);

        $summary = (new BuyerIntelligence)->summarize($buyer);

        $this->assertSame(2, $summary->noticeCount);
        $this->assertSame(['45311000' => 2, '45316100' => 1], $summary->topCpvCodes);
    }

    public function test_typical_value_is_never_blended_across_currencies(): void
    {
        $buyer = Buyer::factory()->create();
        OpportunityNotice::factory()->create([...$this->noticeAttributesFor($buyer), 'value_amount' => '1000.0000', 'value_currency' => 'EUR']);
        OpportunityNotice::factory()->create([...$this->noticeAttributesFor($buyer), 'value_amount' => '3000.0000', 'value_currency' => 'EUR']);
        OpportunityNotice::factory()->create([...$this->noticeAttributesFor($buyer), 'value_amount' => '500.0000', 'value_currency' => 'USD']);

        $summary = (new BuyerIntelligence)->summarize($buyer);

        $this->assertSame('2000.0000', $summary->typicalValueByCurrency['EUR']);
        $this->assertSame('500.0000', $summary->typicalValueByCurrency['USD']);
    }

    public function test_a_notice_without_a_known_value_is_excluded_not_zeroed(): void
    {
        $buyer = Buyer::factory()->create();
        OpportunityNotice::factory()->create([...$this->noticeAttributesFor($buyer), 'value_amount' => '1000.0000', 'value_currency' => 'EUR']);
        OpportunityNotice::factory()->unknownValue()->create($this->noticeAttributesFor($buyer));

        $summary = (new BuyerIntelligence)->summarize($buyer);

        $this->assertSame(2, $summary->noticeCount);
        $this->assertSame('1000.0000', $summary->typicalValueByCurrency['EUR']);
        $this->assertCount(1, $summary->typicalValueByCurrency);
    }

    public function test_source_status_is_reported_raw_and_counted(): void
    {
        $buyer = Buyer::factory()->create();
        OpportunityNotice::factory()->create([...$this->noticeAttributesFor($buyer), 'source_status' => 'competition']);
        OpportunityNotice::factory()->create([...$this->noticeAttributesFor($buyer), 'source_status' => 'competition']);
        OpportunityNotice::factory()->create([...$this->noticeAttributesFor($buyer), 'source_status' => 'result']);

        $summary = (new BuyerIntelligence)->summarize($buyer);

        $this->assertSame(['competition' => 2, 'result' => 1], $summary->sourceStatusBreakdown);
    }

    public function test_a_notice_without_a_source_status_is_not_counted_in_the_breakdown(): void
    {
        $buyer = Buyer::factory()->create();
        OpportunityNotice::factory()->create([...$this->noticeAttributesFor($buyer), 'source_status' => null]);

        $summary = (new BuyerIntelligence)->summarize($buyer);

        $this->assertSame([], $summary->sourceStatusBreakdown);
    }

    public function test_only_notices_belonging_to_this_buyer_are_counted(): void
    {
        $buyerA = Buyer::factory()->create();
        $buyerB = Buyer::factory()->create();
        OpportunityNotice::factory()->create($this->noticeAttributesFor($buyerA));
        OpportunityNotice::factory()->create($this->noticeAttributesFor($buyerB));

        $summary = (new BuyerIntelligence)->summarize($buyerA);

        $this->assertSame(1, $summary->noticeCount);
    }
}

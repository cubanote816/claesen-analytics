<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Opportunities\Enums\EvaluationTier;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\PursuitDecision;
use Modules\Opportunities\Support\QualifiedPipelineDigest;
use Tests\TestCase;

/**
 * CLA-419 Work Unit 2 — QualifiedPipelineDigest is the read model behind
 * the weekly email: an opportunity appears only when its latest
 * evaluation reached tier Scored, its notice is still open, and it has
 * not already been decided (Won/Lost/No-Bid). No mail/command involved
 * here -- pure query correctness.
 */
class QualifiedPipelineDigestTest extends TestCase
{
    use RefreshDatabase;

    private function makeOpportunity(): Opportunity
    {
        $source = OpportunitySource::factory()->create();

        return Opportunity::factory()->for($source, 'source')->create();
    }

    private function makeNotice(Opportunity $opportunity, array $overrides = []): OpportunityNotice
    {
        return OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create(array_merge([
                'normalized_status' => OpportunityStatus::Active,
                'submission_deadline_at' => now()->addDays(10),
            ], $overrides));
    }

    private function insertEvaluation(Opportunity $opportunity, OpportunityNotice $notice, EvaluationTier $tier): void
    {
        DB::table('opportunities_evaluations')->insert([
            'opportunity_id' => $opportunity->id,
            'opportunity_notice_id' => $notice->id,
            'scoring_version' => 'v1',
            'parameters_snapshot' => json_encode([]),
            'input_hash' => hash('sha256', Str::random(16)),
            'tier' => $tier->value,
            'hard_filter' => json_encode([]),
            'axes' => json_encode([]),
            'flags' => json_encode([]),
            'fit_score' => $tier === EvaluationTier::Scored ? 78.5 : null,
            'profitability_status' => 'unknown_needs_review',
            'ai_status' => 'succeeded',
            'evaluated_at' => now(),
            'created_at' => now(),
        ]);
    }

    private function makeScoredOpportunity(array $noticeOverrides = []): Opportunity
    {
        $opportunity = $this->makeOpportunity();
        $notice = $this->makeNotice($opportunity, $noticeOverrides);
        $this->insertEvaluation($opportunity, $notice, EvaluationTier::Scored);

        return $opportunity;
    }

    private function makeScoredWithFit(float $fit, ?int $deadlineInDays): Opportunity
    {
        $opportunity = $this->makeOpportunity();
        $notice = $this->makeNotice($opportunity, [
            'submission_deadline_at' => $deadlineInDays === null ? null : now()->addDays($deadlineInDays),
        ]);
        $this->insertEvaluation($opportunity, $notice, EvaluationTier::Scored);
        DB::table('opportunities_evaluations')->where('opportunity_id', $opportunity->id)->update(['fit_score' => $fit]);

        return $opportunity;
    }

    public function test_items_are_ordered_by_fit_then_earliest_deadline_with_unknown_deadlines_last(): void
    {
        // CLA-747: created in an order that differs from the expected one, so
        // insertion order cannot pass this test by accident.
        $highLate = $this->makeScoredWithFit(80.0, 30);
        $low = $this->makeScoredWithFit(50.0, 2);
        $highUnknown = $this->makeScoredWithFit(80.0, null);
        $highEarly = $this->makeScoredWithFit(80.0, 5);

        $ids = array_map(fn (array $item): int => $item['opportunity']->id, (new QualifiedPipelineDigest)->build());

        $this->assertSame([$highEarly->id, $highLate->id, $highUnknown->id, $low->id], $ids);
    }

    public function test_an_opportunity_without_any_evaluation_is_excluded(): void
    {
        $opportunity = $this->makeOpportunity();
        $this->makeNotice($opportunity);

        $items = (new QualifiedPipelineDigest)->build();

        $this->assertEmpty(array_filter($items, fn (array $i) => $i['opportunity']->is($opportunity)));
    }

    public function test_only_scored_tier_is_included(): void
    {
        $scored = $this->makeScoredOpportunity();

        foreach ([EvaluationTier::NeedsReview, EvaluationTier::Incomplete, EvaluationTier::Eliminated, EvaluationTier::Deprioritized] as $tier) {
            $opportunity = $this->makeOpportunity();
            $notice = $this->makeNotice($opportunity);
            $this->insertEvaluation($opportunity, $notice, $tier);
        }

        $items = (new QualifiedPipelineDigest)->build();

        $this->assertCount(1, $items);
        $this->assertTrue($items[0]['opportunity']->is($scored));
    }

    public function test_a_cancelled_or_complete_notice_is_excluded(): void
    {
        foreach ([OpportunityStatus::Cancelled, OpportunityStatus::Complete] as $status) {
            $this->makeScoredOpportunity(['normalized_status' => $status]);
        }

        $items = (new QualifiedPipelineDigest)->build();

        $this->assertEmpty($items);
    }

    public function test_a_passed_deadline_is_excluded_a_null_or_future_one_is_included(): void
    {
        $this->makeScoredOpportunity(['submission_deadline_at' => now()->subDay()]);
        $nullDeadline = $this->makeScoredOpportunity(['submission_deadline_at' => null]);
        $futureDeadline = $this->makeScoredOpportunity(['submission_deadline_at' => now()->addDays(3)]);

        $items = (new QualifiedPipelineDigest)->build();
        $ids = collect($items)->map(fn (array $i) => $i['opportunity']->id)->all();

        $this->assertCount(2, $items);
        $this->assertContains($nullDeadline->id, $ids);
        $this->assertContains($futureDeadline->id, $ids);
    }

    public function test_an_existing_won_or_lost_outcome_excludes_the_opportunity(): void
    {
        $won = $this->makeScoredOpportunity();
        CommercialOutcome::factory()->for($won)->wonWithEvidence()->create(['outcome_at' => now()]);

        $lost = $this->makeScoredOpportunity();
        CommercialOutcome::factory()->for($lost)->lostWithEvidence()->create(['outcome_at' => now()]);

        $items = (new QualifiedPipelineDigest)->build();

        $this->assertEmpty($items);
    }

    public function test_an_existing_no_bid_decision_excludes_the_opportunity(): void
    {
        $noBid = $this->makeScoredOpportunity();
        PursuitDecision::factory()->for($noBid)->noBid()->create();

        $items = (new QualifiedPipelineDigest)->build();

        $this->assertEmpty($items);
    }

    public function test_a_bid_decision_or_no_decision_does_not_exclude_the_opportunity(): void
    {
        $bid = $this->makeScoredOpportunity();
        PursuitDecision::factory()->for($bid)->bid()->create();

        $noDecision = $this->makeScoredOpportunity();

        $items = (new QualifiedPipelineDigest)->build();
        $ids = collect($items)->map(fn (array $i) => $i['opportunity']->id)->all();

        $this->assertCount(2, $items);
        $this->assertContains($bid->id, $ids);
        $this->assertContains($noDecision->id, $ids);
    }

    public function test_each_item_carries_opportunity_evaluation_and_notice(): void
    {
        $opportunity = $this->makeScoredOpportunity();

        $items = (new QualifiedPipelineDigest)->build();

        $this->assertCount(1, $items);
        $this->assertArrayHasKey('opportunity', $items[0]);
        $this->assertArrayHasKey('evaluation', $items[0]);
        $this->assertArrayHasKey('notice', $items[0]);
        $this->assertSame($opportunity->id, $items[0]['opportunity']->id);
        $this->assertSame(EvaluationTier::Scored, $items[0]['evaluation']->tier);
    }
}

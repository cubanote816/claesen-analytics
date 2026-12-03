<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\CommercialOutcomeState;
use Modules\Opportunities\Enums\PursuitState;
use Modules\Opportunities\Enums\RelevanceAssessment;
use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityExposure;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\PursuitDecision;
use Modules\Opportunities\Services\OpportunityFeedbackService;
use Tests\TestCase;

/**
 * CLA-418 Work Unit 2 — OpportunityFeedbackService is the only writer this
 * ticket adds. Every method must: insert exactly one new row (never update),
 * reuse a single review-queue exposure per opportunity (W5), keep the three
 * feedback histories independent (W3, matches CommercialHistorySeparationTest),
 * and reject an incomplete Won/Lost outcome before touching the database (W4).
 * Event firing (W7) is covered separately in
 * OpportunityFeedbackEventTrackingTest.
 */
class OpportunityFeedbackServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeOpportunity(): Opportunity
    {
        $source = OpportunitySource::factory()->create();

        return Opportunity::factory()->for($source, 'source')->create();
    }

    private function service(): OpportunityFeedbackService
    {
        return app(OpportunityFeedbackService::class);
    }

    public function test_record_relevance_creates_one_feedback_row_and_a_review_queue_exposure(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $feedback = $this->service()->recordRelevance($opportunity, $actor, [
            'assessment' => RelevanceAssessment::Relevant->value,
            'reason_category' => 'service_fit',
            'reason' => 'Matches our capability profile.',
        ]);

        $this->assertSame(RelevanceAssessment::Relevant, $feedback->assessment);
        $this->assertSame('service_fit', $feedback->reason_category->value);
        $this->assertSame($actor->id, $feedback->actor_user_id);
        $this->assertSame(1, Feedback::where('opportunity_id', $opportunity->id)->count());
        $this->assertSame(
            1,
            OpportunityExposure::where('opportunity_id', $opportunity->id)->where('context_type', 'review_queue')->count()
        );
    }

    public function test_record_relevance_reuses_the_same_exposure_on_a_second_call(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $first = $this->service()->recordRelevance($opportunity, $actor, ['assessment' => 'relevant']);
        $second = $this->service()->recordRelevance($opportunity, $actor, ['assessment' => 'not_sure']);

        $this->assertSame($first->opportunity_exposure_id, $second->opportunity_exposure_id);
        $this->assertSame(
            1,
            OpportunityExposure::where('opportunity_id', $opportunity->id)->where('context_type', 'review_queue')->count()
        );
        $this->assertSame(2, Feedback::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_record_pursuit_decision_creates_one_row_and_never_touches_feedback_or_outcomes(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();
        $this->service()->recordRelevance($opportunity, $actor, ['assessment' => 'relevant']);

        $decision = $this->service()->recordPursuitDecision($opportunity, $actor, [
            'state' => PursuitState::Bid->value,
            'rationale' => 'Strong technical fit.',
        ]);

        $this->assertSame(PursuitState::Bid, $decision->state);
        $this->assertSame(1, PursuitDecision::where('opportunity_id', $opportunity->id)->count());
        $this->assertSame(1, Feedback::where('opportunity_id', $opportunity->id)->count());
        $this->assertSame(0, CommercialOutcome::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_record_commercial_outcome_won_without_outcome_at_is_rejected_before_the_database(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $this->expectException(ValidationException::class);

        $this->service()->recordCommercialOutcome($opportunity, $actor, [
            'state' => CommercialOutcomeState::Won->value,
            'evidence_locator' => 'https://example.test/evidence/1',
        ]);
    }

    public function test_record_commercial_outcome_won_without_any_evidence_field_is_rejected(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $this->expectException(ValidationException::class);

        $this->service()->recordCommercialOutcome($opportunity, $actor, [
            'state' => CommercialOutcomeState::Won->value,
            'outcome_at' => now(),
        ]);
    }

    public function test_record_commercial_outcome_won_with_evidence_and_outcome_at_succeeds(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $outcome = $this->service()->recordCommercialOutcome($opportunity, $actor, [
            'state' => CommercialOutcomeState::Won->value,
            'outcome_at' => now(),
            'evidence_locator' => 'https://example.test/evidence/1',
        ]);

        $this->assertSame(CommercialOutcomeState::Won, $outcome->state);
        $this->assertSame(1, CommercialOutcome::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_record_commercial_outcome_no_evidence_required_for_non_affirmative_states(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $outcome = $this->service()->recordCommercialOutcome($opportunity, $actor, [
            'state' => CommercialOutcomeState::NotYetKnown->value,
        ]);

        $this->assertSame(CommercialOutcomeState::NotYetKnown, $outcome->state);
    }

    public function test_a_rejected_commercial_outcome_never_reaches_the_database(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        try {
            $this->service()->recordCommercialOutcome($opportunity, $actor, [
                'state' => CommercialOutcomeState::Lost->value,
            ]);
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame(0, CommercialOutcome::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_two_reviewers_giving_conflicting_relevance_feedback_both_persist(): void
    {
        $opportunity = $this->makeOpportunity();
        $reviewerOne = User::factory()->create();
        $reviewerTwo = User::factory()->create();

        $this->service()->recordRelevance($opportunity, $reviewerOne, ['assessment' => 'relevant']);
        $this->service()->recordRelevance($opportunity, $reviewerTwo, ['assessment' => 'irrelevant']);

        $this->assertSame(2, Feedback::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_an_unrecognised_reason_category_is_rejected_by_the_enum_cast(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $this->expectException(\ValueError::class);

        $this->service()->recordRelevance($opportunity, $actor, [
            'assessment' => 'relevant',
            'reason_category' => 'not_a_real_category',
        ]);
    }
}

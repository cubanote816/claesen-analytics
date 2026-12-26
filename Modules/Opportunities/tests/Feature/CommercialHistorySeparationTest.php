<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\CommercialOutcomeState;
use Modules\Opportunities\Enums\PursuitState;
use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityExposure;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\PursuitDecision;
use Tests\TestCase;

/**
 * CLA-410 Work Unit 5 — relevance feedback, pursuit decisions, and
 * commercial outcomes are three independent append-only histories. None
 * implies, creates, or mutates either of the other two.
 */
class CommercialHistorySeparationTest extends TestCase
{
    use RefreshDatabase;

    private function makeOpportunity(): Opportunity
    {
        $source = OpportunitySource::factory()->create();

        return Opportunity::factory()->for($source, 'source')->create();
    }

    public function test_no_pursuit_row_differs_from_an_explicit_unknown_row(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->assertSame(0, PursuitDecision::where('opportunity_id', $opportunity->id)->count());

        PursuitDecision::factory()->for($opportunity)->asActor(User::factory()->create())->unknown()->create();

        $this->assertSame(1, PursuitDecision::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_pending_is_distinct_from_unknown_and_no_bid(): void
    {
        $opportunity = $this->makeOpportunity();

        $decision = PursuitDecision::factory()->for($opportunity)->asActor(User::factory()->create())->pending()->create();

        $this->assertSame(PursuitState::Pending, $decision->state);
        $this->assertNotSame(PursuitState::Unknown, $decision->state);
        $this->assertNotSame(PursuitState::NoBid, $decision->state);
    }

    public function test_bid_decision_retains_actor_and_decision_time(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $decision = PursuitDecision::factory()->for($opportunity)->asActor($actor)->bid()->create();

        $this->assertSame(PursuitState::Bid, $decision->state);
        $this->assertSame($actor->id, $decision->actor_user_id);
        $this->assertSame($actor->id, $decision->actor_user_id_snapshot);
        $this->assertNotNull($decision->decided_at);
    }

    public function test_no_bid_creates_no_lost_outcome(): void
    {
        $opportunity = $this->makeOpportunity();

        PursuitDecision::factory()->for($opportunity)->asActor(User::factory()->create())->noBid()->create();

        $this->assertSame(0, CommercialOutcome::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_pursuit_evidence_notice_must_belong_to_the_same_opportunity(): void
    {
        $opportunityA = $this->makeOpportunity();
        $opportunityB = $this->makeOpportunity();
        $noticeFromB = OpportunityNotice::factory()->for($opportunityB->source, 'source')->for($opportunityB)->create();

        $this->expectException(QueryException::class);

        PursuitDecision::factory()
            ->for($opportunityA)
            ->asActor(User::factory()->create())
            ->bid()
            ->create(['evidence_notice_id' => $noticeFromB->id]);
    }

    public function test_pursuit_state_is_limited_to_known_values(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('opportunities_pursuit_decisions')->insert([
            'opportunity_id' => $opportunity->id,
            'state' => 'maybe_later',
            'actor_user_id' => $actor->id,
            'actor_user_id_snapshot' => $actor->id,
            'decided_at' => now(),
            'created_at' => now(),
        ]);
    }

    public function test_pursuit_actor_user_id_is_nulled_on_delete_but_snapshot_survives(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $decision = PursuitDecision::factory()->for($opportunity)->asActor($actor)->bid()->create();
        $actor->delete();

        $fresh = $decision->fresh();
        $this->assertNull($fresh->actor_user_id);
        $this->assertSame($actor->id, $fresh->actor_user_id_snapshot);
    }

    public function test_pursuit_decision_cannot_be_updated_after_creation(): void
    {
        $opportunity = $this->makeOpportunity();
        $decision = PursuitDecision::factory()->for($opportunity)->asActor(User::factory()->create())->bid()->create();

        $this->expectException(LogicException::class);

        $decision->rationale = 'Changed after the fact';
        $decision->save();
    }

    public function test_pursuit_decision_cannot_be_deleted(): void
    {
        $opportunity = $this->makeOpportunity();
        $decision = PursuitDecision::factory()->for($opportunity)->asActor(User::factory()->create())->bid()->create();

        $this->expectException(LogicException::class);

        $decision->delete();
    }

    public function test_multiple_pursuit_decisions_are_retained_as_history(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        PursuitDecision::factory()->for($opportunity)->asActor($actor)->pending()->create();
        PursuitDecision::factory()->for($opportunity)->asActor($actor)->bid()->create();
        PursuitDecision::factory()->for($opportunity)->asActor($actor)->noBid()->create();

        $this->assertCount(3, PursuitDecision::where('opportunity_id', $opportunity->id)->get());
    }

    public function test_no_outcome_row_differs_from_an_explicit_unknown_row(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->assertSame(0, CommercialOutcome::where('opportunity_id', $opportunity->id)->count());

        CommercialOutcome::factory()->for($opportunity)->asActor(User::factory()->create())->unknown()->create();

        $this->assertSame(1, CommercialOutcome::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_not_yet_known_remains_non_affirmative_without_evidence(): void
    {
        $opportunity = $this->makeOpportunity();

        $outcome = CommercialOutcome::factory()->for($opportunity)->asActor(User::factory()->create())->notYetKnown()->create();

        $this->assertSame(CommercialOutcomeState::NotYetKnown, $outcome->state);
        $this->assertNull($outcome->outcome_at);
    }

    public function test_won_requires_outcome_at(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->expectException(QueryException::class);

        CommercialOutcome::factory()
            ->for($opportunity)
            ->asActor(User::factory()->create())
            ->wonWithEvidence()
            ->create(['outcome_at' => null]);
    }

    public function test_won_requires_at_least_one_evidence_field(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->expectException(QueryException::class);

        CommercialOutcome::factory()
            ->for($opportunity)
            ->asActor(User::factory()->create())
            ->wonWithEvidence()
            ->create(['evidence_notice_id' => null, 'evidence_locator' => null, 'evidence_sha256' => null]);
    }

    public function test_lost_requires_outcome_at_and_evidence(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->expectException(QueryException::class);

        CommercialOutcome::factory()
            ->for($opportunity)
            ->asActor(User::factory()->create())
            ->lostWithEvidence()
            ->create(['outcome_at' => null, 'evidence_notice_id' => null, 'evidence_locator' => null, 'evidence_sha256' => null]);
    }

    public function test_won_with_only_an_evidence_locator_is_accepted(): void
    {
        $opportunity = $this->makeOpportunity();

        $outcome = CommercialOutcome::factory()
            ->for($opportunity)
            ->asActor(User::factory()->create())
            ->wonWithEvidence()
            ->create([
                'evidence_notice_id' => null,
                'evidence_sha256' => null,
                'evidence_locator' => 'https://example.test/evidence/award-notice',
            ]);

        $this->assertSame(CommercialOutcomeState::Won, $outcome->state);
        $this->assertNotNull($outcome->outcome_at);
    }

    public function test_outcome_state_is_limited_to_known_values(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('opportunities_commercial_outcomes')->insert([
            'opportunity_id' => $opportunity->id,
            'state' => 'probably_won',
            'actor_user_id' => $actor->id,
            'actor_user_id_snapshot' => $actor->id,
            'recorded_at' => now(),
            'created_at' => now(),
        ]);
    }

    public function test_outcome_evidence_notice_must_belong_to_the_same_opportunity(): void
    {
        $opportunityA = $this->makeOpportunity();
        $opportunityB = $this->makeOpportunity();
        $noticeFromB = OpportunityNotice::factory()->for($opportunityB->source, 'source')->for($opportunityB)->create();

        $this->expectException(QueryException::class);

        CommercialOutcome::factory()
            ->for($opportunityA)
            ->asActor(User::factory()->create())
            ->wonWithEvidence()
            ->create(['evidence_notice_id' => $noticeFromB->id]);
    }

    public function test_commercial_outcome_cannot_be_updated_after_creation(): void
    {
        $opportunity = $this->makeOpportunity();
        $outcome = CommercialOutcome::factory()->for($opportunity)->asActor(User::factory()->create())->unknown()->create();

        $this->expectException(LogicException::class);

        $outcome->rationale = 'Changed after the fact';
        $outcome->save();
    }

    public function test_commercial_outcome_cannot_be_deleted(): void
    {
        $opportunity = $this->makeOpportunity();
        $outcome = CommercialOutcome::factory()->for($opportunity)->asActor(User::factory()->create())->unknown()->create();

        $this->expectException(LogicException::class);

        $outcome->delete();
    }

    public function test_irrelevant_feedback_creates_no_pursuit_or_outcome_row(): void
    {
        $opportunity = $this->makeOpportunity();
        $exposure = OpportunityExposure::factory()->for($opportunity)->create();

        Feedback::factory()->for($opportunity)->for($exposure, 'exposure')->asActor(User::factory()->create())->irrelevant()->create();

        $this->assertSame(0, PursuitDecision::where('opportunity_id', $opportunity->id)->count());
        $this->assertSame(0, CommercialOutcome::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_a_won_outcome_does_not_rewrite_prior_feedback_or_pursuit_history(): void
    {
        $opportunity = $this->makeOpportunity();
        $exposure = OpportunityExposure::factory()->for($opportunity)->create();
        $actor = User::factory()->create();

        $feedback = Feedback::factory()->for($opportunity)->for($exposure, 'exposure')->asActor($actor)->relevant()->create();
        $pursuit = PursuitDecision::factory()->for($opportunity)->asActor($actor)->bid()->create();

        CommercialOutcome::factory()->for($opportunity)->asActor($actor)->wonWithEvidence()->create();

        $this->assertSame('relevant', $feedback->fresh()->assessment->value);
        $this->assertSame('bid', $pursuit->fresh()->state->value);
    }
}

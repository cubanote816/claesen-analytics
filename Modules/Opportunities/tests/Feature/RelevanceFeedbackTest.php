<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Core\Models\User;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityExposure;
use Modules\Opportunities\Models\OpportunityLot;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Tests\TestCase;

/**
 * CLA-410 Work Unit 4 — exposure context and attributed relevance feedback.
 * Feedback never implies or mutates pursuit/outcome state, and absence of
 * feedback is never interpreted as a negative assessment.
 */
class RelevanceFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private function makeOpportunity(): Opportunity
    {
        $source = OpportunitySource::factory()->create();

        return Opportunity::factory()->for($source, 'source')->create();
    }

    public function test_exposure_can_be_created_without_a_notice_or_lot(): void
    {
        $opportunity = $this->makeOpportunity();

        $exposure = OpportunityExposure::factory()->for($opportunity)->create();

        $this->assertNull($exposure->opportunity_notice_id);
        $this->assertNull($exposure->opportunity_lot_id);
    }

    public function test_exposure_notice_must_belong_to_the_same_opportunity(): void
    {
        $opportunityA = $this->makeOpportunity();
        $opportunityB = $this->makeOpportunity();
        $noticeFromB = OpportunityNotice::factory()->for($opportunityB->source, 'source')->for($opportunityB)->create();

        $this->expectException(QueryException::class);

        OpportunityExposure::factory()->for($opportunityA)->create(['opportunity_notice_id' => $noticeFromB->id]);
    }

    public function test_exposure_lot_must_belong_to_the_same_opportunity(): void
    {
        $opportunityA = $this->makeOpportunity();
        $opportunityB = $this->makeOpportunity();
        $lotFromB = OpportunityLot::factory()->for($opportunityB->source, 'source')->for($opportunityB)->create();

        $this->expectException(QueryException::class);

        OpportunityExposure::factory()->for($opportunityA)->create(['opportunity_lot_id' => $lotFromB->id]);
    }

    public function test_ranking_position_can_be_null_or_at_least_one(): void
    {
        $opportunity = $this->makeOpportunity();

        $unranked = OpportunityExposure::factory()->for($opportunity)->unranked()->create();
        $ranked = OpportunityExposure::factory()->for($opportunity)->atPosition(1)->create(['context_key' => 'digest-2']);

        $this->assertNull($unranked->ranking_position);
        $this->assertSame(1, $ranked->ranking_position);
    }

    public function test_ranking_position_below_one_is_rejected(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->expectException(QueryException::class);

        OpportunityExposure::factory()->for($opportunity)->create(['ranking_position' => 0]);
    }

    public function test_exposure_context_type_is_limited_to_digest_and_review_queue(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->expectException(QueryException::class);

        DB::table('opportunities_exposures')->insert([
            'opportunity_id' => $opportunity->id,
            'context_type' => 'some_other_context',
            'context_key' => 'k1',
            'exposed_at' => now(),
            'created_at' => now(),
        ]);
    }

    public function test_exposure_is_unique_per_context_and_opportunity(): void
    {
        $opportunity = $this->makeOpportunity();

        OpportunityExposure::factory()->for($opportunity)->create(['context_key' => 'digest-run-1']);

        $this->expectException(QueryException::class);

        OpportunityExposure::factory()->for($opportunity)->create(['context_key' => 'digest-run-1']);
    }

    public function test_different_opportunities_can_share_the_same_context_key(): void
    {
        $opportunityA = $this->makeOpportunity();
        $opportunityB = $this->makeOpportunity();

        $exposureA = OpportunityExposure::factory()->for($opportunityA)->create(['context_key' => 'digest-run-1']);
        $exposureB = OpportunityExposure::factory()->for($opportunityB)->create(['context_key' => 'digest-run-1']);

        $this->assertNotSame($exposureA->id, $exposureB->id);
    }

    public function test_exposure_cannot_be_updated_after_creation(): void
    {
        $exposure = OpportunityExposure::factory()->for($this->makeOpportunity())->create();

        $this->expectException(LogicException::class);

        $exposure->ranking_position = 5;
        $exposure->save();
    }

    public function test_exposure_cannot_be_deleted(): void
    {
        $exposure = OpportunityExposure::factory()->for($this->makeOpportunity())->create();

        $this->expectException(LogicException::class);

        $exposure->delete();
    }

    public function test_feedback_retains_author_time_reason_and_exposure_context(): void
    {
        $opportunity = $this->makeOpportunity();
        $exposure = OpportunityExposure::factory()->for($opportunity)->create();
        $actor = User::factory()->create();

        $feedback = Feedback::factory()
            ->for($opportunity)
            ->for($exposure, 'exposure')
            ->asActor($actor)
            ->create(['reason' => 'Matches our capability profile.']);

        $this->assertSame('relevant', $feedback->assessment->value);
        $this->assertSame('Matches our capability profile.', $feedback->reason);
        $this->assertSame($actor->id, $feedback->actor_user_id);
        $this->assertSame($actor->id, $feedback->actor_user_id_snapshot);
        $this->assertNotNull($feedback->assessed_at);
    }

    public function test_feedback_reason_is_optional(): void
    {
        $opportunity = $this->makeOpportunity();
        $exposure = OpportunityExposure::factory()->for($opportunity)->create();
        $actor = User::factory()->create();

        $feedback = Feedback::factory()
            ->for($opportunity)
            ->for($exposure, 'exposure')
            ->asActor($actor)
            ->withoutReason()
            ->create();

        $this->assertNull($feedback->reason);
    }

    public function test_feedback_exposure_must_belong_to_the_same_opportunity(): void
    {
        $opportunityA = $this->makeOpportunity();
        $opportunityB = $this->makeOpportunity();
        $exposureFromB = OpportunityExposure::factory()->for($opportunityB)->create();
        $actor = User::factory()->create();

        $this->expectException(QueryException::class);

        Feedback::factory()
            ->for($opportunityA)
            ->for($exposureFromB, 'exposure')
            ->asActor($actor)
            ->create();
    }

    public function test_multiple_feedback_assessments_are_retained_as_history(): void
    {
        $opportunity = $this->makeOpportunity();
        $exposure = OpportunityExposure::factory()->for($opportunity)->create();
        $actor = User::factory()->create();

        Feedback::factory()->for($opportunity)->for($exposure, 'exposure')->asActor($actor)->relevant()->create();
        Feedback::factory()->for($opportunity)->for($exposure, 'exposure')->asActor($actor)->irrelevant()->create();

        $this->assertCount(2, $exposure->feedback()->get());
    }

    public function test_absence_of_feedback_is_not_interpreted_as_irrelevant(): void
    {
        $opportunity = $this->makeOpportunity();
        OpportunityExposure::factory()->for($opportunity)->create();

        $this->assertSame(0, Feedback::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_feedback_actor_user_id_is_nulled_on_delete_but_snapshot_survives(): void
    {
        $opportunity = $this->makeOpportunity();
        $exposure = OpportunityExposure::factory()->for($opportunity)->create();
        $actor = User::factory()->create();

        $feedback = Feedback::factory()->for($opportunity)->for($exposure, 'exposure')->asActor($actor)->create();
        $actor->delete();

        $fresh = $feedback->fresh();
        $this->assertNull($fresh->actor_user_id);
        $this->assertSame($actor->id, $fresh->actor_user_id_snapshot);
    }

    public function test_feedback_cannot_be_updated_after_creation(): void
    {
        $opportunity = $this->makeOpportunity();
        $exposure = OpportunityExposure::factory()->for($opportunity)->create();
        $feedback = Feedback::factory()->for($opportunity)->for($exposure, 'exposure')->asActor(User::factory()->create())->create();

        $this->expectException(LogicException::class);

        $feedback->reason = 'Changed after the fact';
        $feedback->save();
    }

    public function test_feedback_cannot_be_deleted(): void
    {
        $opportunity = $this->makeOpportunity();
        $exposure = OpportunityExposure::factory()->for($opportunity)->create();
        $feedback = Feedback::factory()->for($opportunity)->for($exposure, 'exposure')->asActor(User::factory()->create())->create();

        $this->expectException(LogicException::class);

        $feedback->delete();
    }
}

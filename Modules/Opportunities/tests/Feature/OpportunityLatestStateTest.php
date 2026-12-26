<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\PursuitState;
use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityExposure;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\PursuitDecision;
use Modules\Opportunities\Support\OpportunityLatestState;
use Tests\TestCase;

/**
 * CLA-418 Work Unit 2 — Opportunity::latestNotice()/latestEvaluation() must
 * resolve the true latest row by its own domain timestamp, never by id or
 * insertion order (both are append-only histories with multiple rows).
 * OpportunityLatestState mirrors the same rule across the three independent
 * feedback/pursuit/outcome histories and never merges them (see
 * CommercialHistorySeparationTest for the standing invariant).
 */
class OpportunityLatestStateTest extends TestCase
{
    use RefreshDatabase;

    private function makeOpportunity(): Opportunity
    {
        $source = OpportunitySource::factory()->create();

        return Opportunity::factory()->for($source, 'source')->create();
    }

    private function insertEvaluation(Opportunity $opportunity, OpportunityNotice $notice, string $evaluatedAt): void
    {
        DB::table('opportunities_evaluations')->insert([
            'opportunity_id' => $opportunity->id,
            'opportunity_notice_id' => $notice->id,
            'scoring_version' => 'v1',
            'parameters_snapshot' => json_encode([]),
            'input_hash' => hash('sha256', Str::random(16)),
            'tier' => 'needs_review',
            'hard_filter' => json_encode([]),
            'axes' => json_encode([]),
            'flags' => json_encode([]),
            'profitability_status' => 'unknown_needs_review',
            'ai_status' => 'succeeded',
            'evaluated_at' => $evaluatedAt,
            'created_at' => $evaluatedAt,
        ]);
    }

    public function test_latest_notice_resolves_by_observed_at_not_by_insertion_order(): void
    {
        $opportunity = $this->makeOpportunity();

        $recent = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create(['title' => 'Recent revision', 'observed_at' => now()]);

        // Inserted second (higher id) but with an earlier observed_at than
        // $recent -- proves the relation orders by the domain timestamp.
        OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->revision()
            ->create(['title' => 'Stale revision inserted later', 'observed_at' => now()->subDays(10)]);

        $this->assertSame($recent->id, $opportunity->fresh()->latestNotice->id);
        $this->assertSame('Recent revision', $opportunity->fresh()->latestNotice->title);
    }

    public function test_latest_evaluation_resolves_by_evaluated_at_not_by_insertion_order(): void
    {
        $opportunity = $this->makeOpportunity();
        $noticeA = OpportunityNotice::factory()->for($opportunity->source, 'source')->for($opportunity)->create();
        $noticeB = OpportunityNotice::factory()->for($opportunity->source, 'source')->for($opportunity)->revision()->create();

        $this->insertEvaluation($opportunity, $noticeA, now()->toDateTimeString());
        // Inserted second (higher id) but with an earlier evaluated_at.
        $this->insertEvaluation($opportunity, $noticeB, now()->subDays(10)->toDateTimeString());

        $latest = $opportunity->fresh()->latestEvaluation;

        $this->assertSame($noticeA->id, $latest->opportunity_notice_id);
    }

    public function test_latest_returns_null_per_axis_when_no_rows_exist(): void
    {
        $opportunity = $this->makeOpportunity();

        $latest = (new OpportunityLatestState)->latest($opportunity);

        $this->assertNull($latest['feedback']);
        $this->assertNull($latest['pursuit_decision']);
        $this->assertNull($latest['commercial_outcome']);
    }

    public function test_latest_and_timeline_report_two_conflicting_feedback_rows_without_merging(): void
    {
        $opportunity = $this->makeOpportunity();
        $exposure = OpportunityExposure::factory()->for($opportunity)->create();
        $reviewerOne = User::factory()->create();
        $reviewerTwo = User::factory()->create();

        $first = Feedback::factory()->for($opportunity)->for($exposure, 'exposure')->asActor($reviewerOne)->relevant()->create(['assessed_at' => now()->subMinute()]);
        $second = Feedback::factory()->for($opportunity)->for($exposure, 'exposure')->asActor($reviewerTwo)->irrelevant()->create(['assessed_at' => now()]);

        $state = new OpportunityLatestState;
        $latest = $state->latest($opportunity);
        $timeline = $state->timeline($opportunity);

        $this->assertSame($second->id, $latest['feedback']->id);
        $this->assertCount(2, $timeline['feedback']);
        $this->assertSame([$second->id, $first->id], array_map(static fn (Feedback $row): int => $row->id, $timeline['feedback']));
    }

    public function test_timeline_keeps_the_three_axes_independent(): void
    {
        $opportunity = $this->makeOpportunity();
        $exposure = OpportunityExposure::factory()->for($opportunity)->create();
        $actor = User::factory()->create();

        Feedback::factory()->for($opportunity)->for($exposure, 'exposure')->asActor($actor)->create();
        PursuitDecision::factory()->for($opportunity)->asActor($actor)->bid()->create();
        CommercialOutcome::factory()->for($opportunity)->asActor($actor)->wonWithEvidence()->create(['outcome_at' => now()]);

        $timeline = (new OpportunityLatestState)->timeline($opportunity);

        $this->assertCount(1, $timeline['feedback']);
        $this->assertCount(1, $timeline['pursuit_decision']);
        $this->assertCount(1, $timeline['commercial_outcome']);
        $this->assertSame(PursuitState::Bid, $timeline['pursuit_decision'][0]->state);
    }
}

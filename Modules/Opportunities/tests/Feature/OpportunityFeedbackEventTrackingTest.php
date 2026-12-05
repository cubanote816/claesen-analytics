<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\CommercialOutcomeState;
use Modules\Opportunities\Enums\PursuitState;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\OpportunityFeedbackService;
use Tests\TestCase;

/**
 * CLA-418 Work Unit 2 — every OpportunityFeedbackService method must fire
 * exactly one OPPORTUNITY_FEEDBACK_GIVEN event (Modules\Analytics\Services\
 * EventTracker, first manual/non-observer call site in the repo) after its
 * write commits, and zero events when the write never happens. Tests run
 * with QUEUE_CONNECTION=sync (phpunit.xml), so RecordAppEventJob executes
 * synchronously and lands in app_events immediately -- same convention as
 * Modules/Analytics/tests/Feature/BackofficeResourceEventTest.php.
 */
class OpportunityFeedbackEventTrackingTest extends TestCase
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

    public function test_record_relevance_fires_exactly_one_event_after_commit(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $this->service()->recordRelevance($opportunity, $actor, ['assessment' => 'relevant']);

        $this->assertDatabaseHas('app_events', [
            'event_name' => 'opportunity_feedback_given',
            'app' => 'backoffice',
            'user_id' => $actor->id,
            'entity_type' => 'Opportunity',
            'entity_id' => (string) $opportunity->id,
        ]);
        $this->assertSame(
            1,
            DB::table('app_events')->where('event_name', 'opportunity_feedback_given')->count()
        );
    }

    public function test_record_pursuit_decision_fires_exactly_one_event(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $this->service()->recordPursuitDecision($opportunity, $actor, ['state' => PursuitState::Bid->value]);

        $this->assertDatabaseHas('app_events', [
            'event_name' => 'opportunity_feedback_given',
            'entity_id' => (string) $opportunity->id,
        ]);
        $this->assertSame(
            1,
            DB::table('app_events')->where('event_name', 'opportunity_feedback_given')->count()
        );
    }

    public function test_record_commercial_outcome_fires_exactly_one_event(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        $this->service()->recordCommercialOutcome($opportunity, $actor, [
            'state' => CommercialOutcomeState::Won->value,
            'outcome_at' => now(),
            'evidence_locator' => 'https://example.test/evidence/1',
        ]);

        $this->assertSame(
            1,
            DB::table('app_events')->where('event_name', 'opportunity_feedback_given')->count()
        );
    }

    public function test_a_validation_rejection_fires_no_event(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        try {
            $this->service()->recordCommercialOutcome($opportunity, $actor, [
                'state' => CommercialOutcomeState::Won->value,
            ]);
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame(0, DB::table('app_events')->where('event_name', 'opportunity_feedback_given')->count());
    }

    public function test_an_invalid_enum_value_fires_no_event(): void
    {
        $opportunity = $this->makeOpportunity();
        $actor = User::factory()->create();

        try {
            $this->service()->recordRelevance($opportunity, $actor, [
                'assessment' => 'relevant',
                'reason_category' => 'not_a_real_category',
            ]);
        } catch (\ValueError) {
            // expected -- the enum cast rejects the value before any write is attempted
        }

        $this->assertSame(0, DB::table('app_events')->where('event_name', 'opportunity_feedback_given')->count());
    }
}

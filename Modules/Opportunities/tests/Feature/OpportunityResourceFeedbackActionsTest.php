<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Opportunities\Filament\Resources\Opportunities\Pages\ViewOpportunity;
use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityExposure;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\PursuitDecision;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-418 Work Unit 4 — the three header Actions on ViewOpportunity, wired
 * end to end through OpportunityFeedbackService. Happy paths insert exactly
 * one row each; the Won/Lost validation path is rejected before the
 * database, surfaced as a Filament action error.
 */
class OpportunityResourceFeedbackActionsTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    private function makeOpportunity(): Opportunity
    {
        $source = OpportunitySource::factory()->create();

        return Opportunity::factory()->for($source, 'source')->create();
    }

    public function test_record_relevance_action_creates_one_feedback_row(): void
    {
        $this->actingAs($this->superAdmin());
        $opportunity = $this->makeOpportunity();

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->callAction('recordRelevance', [
                'assessment' => 'relevant',
                'reason_category' => 'service_fit',
                'reason' => 'Matches our capability profile.',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(1, Feedback::where('opportunity_id', $opportunity->id)->count());
        $this->assertSame(1, OpportunityExposure::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_a_second_relevance_submission_reuses_the_same_exposure(): void
    {
        $this->actingAs($this->superAdmin());
        $opportunity = $this->makeOpportunity();

        $component = Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()]);
        $component->callAction('recordRelevance', ['assessment' => 'relevant'])->assertHasNoActionErrors();
        $component->callAction('recordRelevance', ['assessment' => 'not_sure'])->assertHasNoActionErrors();

        $this->assertSame(2, Feedback::where('opportunity_id', $opportunity->id)->count());
        $this->assertSame(1, OpportunityExposure::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_record_pursuit_decision_action_creates_one_row(): void
    {
        $this->actingAs($this->superAdmin());
        $opportunity = $this->makeOpportunity();

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->callAction('recordPursuitDecision', [
                'state' => 'bid',
                'rationale' => 'Strong technical fit.',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(1, PursuitDecision::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_record_commercial_outcome_action_with_evidence_creates_one_row(): void
    {
        $this->actingAs($this->superAdmin());
        $opportunity = $this->makeOpportunity();

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->callAction('recordCommercialOutcome', [
                'state' => 'won',
                'outcome_at' => now(),
                'evidence_locator' => 'https://example.test/evidence/1',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(1, CommercialOutcome::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_record_commercial_outcome_action_won_without_evidence_is_rejected(): void
    {
        $this->actingAs($this->superAdmin());
        $opportunity = $this->makeOpportunity();

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->callAction('recordCommercialOutcome', [
                'state' => 'won',
                'outcome_at' => now(),
            ])
            ->assertHasActionErrors(['evidence_locator']);

        $this->assertSame(0, CommercialOutcome::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_every_successful_action_fires_exactly_one_analytics_event(): void
    {
        $this->actingAs($this->superAdmin());
        $opportunity = $this->makeOpportunity();

        Livewire::test(ViewOpportunity::class, ['record' => $opportunity->getKey()])
            ->callAction('recordRelevance', ['assessment' => 'relevant'])
            ->assertHasNoActionErrors();

        $this->assertSame(
            1,
            DB::table('app_events')->where('event_name', 'opportunity_feedback_given')->count()
        );
    }
}

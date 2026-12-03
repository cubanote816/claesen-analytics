<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Analytics\Enums\AppSource;
use Modules\Analytics\Enums\EventName;
use Modules\Analytics\Services\EventTracker;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\CommercialOutcomeState;
use Modules\Opportunities\Enums\ExposureContextType;
use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityExposure;
use Modules\Opportunities\Models\PursuitDecision;

/**
 * The only writer this ticket adds. Each method inserts exactly one new
 * row into an append-only table (never updates) and fires
 * OPPORTUNITY_FEEDBACK_GIVEN only after its transaction commits -- firing
 * inside the transaction risks a queue worker racing an uncommitted row,
 * since RecordAppEventJob does not chain ->afterCommit() itself.
 */
final class OpportunityFeedbackService
{
    public function recordRelevance(Opportunity $opportunity, User $actor, array $data): Feedback
    {
        $feedback = DB::transaction(function () use ($opportunity, $actor, $data): Feedback {
            $exposure = OpportunityExposure::firstOrCreate(
                [
                    'context_type' => ExposureContextType::ReviewQueue,
                    'context_key' => "review_queue:{$opportunity->id}",
                    'opportunity_id' => $opportunity->id,
                ],
                ['exposed_at' => now()],
            );

            return Feedback::create([
                'opportunity_id' => $opportunity->id,
                'opportunity_exposure_id' => $exposure->id,
                'assessment' => $data['assessment'],
                'reason' => $data['reason'] ?? null,
                'reason_category' => $data['reason_category'] ?? null,
                'actor_user_id' => $actor->id,
                'actor_user_id_snapshot' => $actor->id,
                'assessed_at' => now(),
            ]);
        });

        $this->fireEvent($opportunity, $actor, [
            'feedback_type' => 'relevance',
            'assessment' => $feedback->assessment->value,
        ]);

        return $feedback;
    }

    public function recordPursuitDecision(Opportunity $opportunity, User $actor, array $data): PursuitDecision
    {
        $decision = DB::transaction(fn (): PursuitDecision => PursuitDecision::create([
            'opportunity_id' => $opportunity->id,
            'state' => $data['state'],
            'rationale' => $data['rationale'] ?? null,
            'actor_user_id' => $actor->id,
            'actor_user_id_snapshot' => $actor->id,
            'decided_at' => now(),
        ]));

        $this->fireEvent($opportunity, $actor, [
            'feedback_type' => 'pursuit_decision',
            'state' => $decision->state->value,
        ]);

        return $decision;
    }

    public function recordCommercialOutcome(Opportunity $opportunity, User $actor, array $data): CommercialOutcome
    {
        $state = $data['state'] instanceof CommercialOutcomeState
            ? $data['state']
            : CommercialOutcomeState::from($data['state']);

        $this->assertAffirmativeOutcomeHasEvidence($state, $data);

        $outcome = DB::transaction(fn (): CommercialOutcome => CommercialOutcome::create([
            'opportunity_id' => $opportunity->id,
            'state' => $state,
            'rationale' => $data['rationale'] ?? null,
            'evidence_notice_id' => $data['evidence_notice_id'] ?? null,
            'evidence_locator' => $data['evidence_locator'] ?? null,
            'evidence_sha256' => $data['evidence_sha256'] ?? null,
            'actor_user_id' => $actor->id,
            'actor_user_id_snapshot' => $actor->id,
            'recorded_at' => now(),
            'outcome_at' => $data['outcome_at'] ?? null,
        ]));

        $this->fireEvent($opportunity, $actor, [
            'feedback_type' => 'commercial_outcome',
            'state' => $outcome->state->value,
        ]);

        return $outcome;
    }

    private function assertAffirmativeOutcomeHasEvidence(CommercialOutcomeState $state, array $data): void
    {
        if (! in_array($state, [CommercialOutcomeState::Won, CommercialOutcomeState::Lost], true)) {
            return;
        }

        if (empty($data['outcome_at'])) {
            throw ValidationException::withMessages([
                'outcome_at' => 'A Won or Lost outcome requires an outcome date.',
            ]);
        }

        if (empty($data['evidence_notice_id']) && empty($data['evidence_locator']) && empty($data['evidence_sha256'])) {
            throw ValidationException::withMessages([
                'evidence_locator' => 'A Won or Lost outcome requires at least one evidence field.',
            ]);
        }
    }

    private function fireEvent(Opportunity $opportunity, User $actor, array $properties): void
    {
        app(EventTracker::class)->track(
            EventName::OPPORTUNITY_FEEDBACK_GIVEN,
            AppSource::BACKOFFICE,
            session()->getId(),
            $actor,
            entityType: 'Opportunity',
            entityId: (string) $opportunity->id,
            properties: $properties,
        );
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\PursuitDecision;

/**
 * Read-only view over an opportunity's three independent append-only
 * histories (relevance feedback, pursuit decision, commercial outcome).
 * Never merges them into one feed -- see CommercialHistorySeparationTest for
 * the standing invariant that none of the three may imply or mutate another.
 */
final class OpportunityLatestState
{
    /**
     * @return array{feedback: ?Feedback, pursuit_decision: ?PursuitDecision, commercial_outcome: ?CommercialOutcome}
     */
    public function latest(Opportunity $opportunity): array
    {
        return [
            'feedback' => $opportunity->feedback()->latest('assessed_at')->latest('id')->first(),
            'pursuit_decision' => $opportunity->pursuitDecisions()->latest('decided_at')->latest('id')->first(),
            'commercial_outcome' => $opportunity->commercialOutcomes()->latest('recorded_at')->latest('id')->first(),
        ];
    }

    /**
     * @return array{feedback: list<Feedback>, pursuit_decision: list<PursuitDecision>, commercial_outcome: list<CommercialOutcome>}
     */
    public function timeline(Opportunity $opportunity): array
    {
        return [
            'feedback' => $opportunity->feedback()->latest('assessed_at')->latest('id')->get()->all(),
            'pursuit_decision' => $opportunity->pursuitDecisions()->latest('decided_at')->latest('id')->get()->all(),
            'commercial_outcome' => $opportunity->commercialOutcomes()->latest('recorded_at')->latest('id')->get()->all(),
        ];
    }
}

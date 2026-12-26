<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

use Illuminate\Database\Eloquent\Builder;
use Modules\Opportunities\Enums\CommercialOutcomeState;
use Modules\Opportunities\Enums\EvaluationTier;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Enums\PursuitState;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityEvaluation;
use Modules\Opportunities\Models\OpportunityNotice;

/**
 * "Which opportunities qualify for the weekly digest" -- distinct from
 * OpportunityLatestState, which answers "what's the state of one
 * opportunity". An opportunity qualifies only when its latest evaluation
 * reached tier Scored, its latest notice is still open (not
 * cancelled/complete, deadline not passed), and it has not already been
 * decided (no Won/Lost outcome, no No-Bid decision).
 */
final class QualifiedPipelineDigest
{
    /**
     * @return list<array{opportunity: Opportunity, evaluation: OpportunityEvaluation, notice: OpportunityNotice}>
     */
    public function build(): array
    {
        return Opportunity::query()
            ->whereHas('latestEvaluation', fn (Builder $query) => $query->where('tier', EvaluationTier::Scored))
            ->whereHas('latestNotice', fn (Builder $query) => $query
                ->whereNotIn('normalized_status', [OpportunityStatus::Cancelled, OpportunityStatus::Complete])
                ->where(fn (Builder $q) => $q
                    ->whereNull('submission_deadline_at')
                    ->orWhere('submission_deadline_at', '>=', now())))
            ->whereDoesntHave('commercialOutcomes', fn (Builder $query) => $query
                ->whereIn('state', [CommercialOutcomeState::Won, CommercialOutcomeState::Lost]))
            ->whereDoesntHave('pursuitDecisions', fn (Builder $query) => $query
                ->where('state', PursuitState::NoBid))
            ->with(['latestNotice.buyer', 'latestEvaluation'])
            ->tap(fn (Builder $query) => OpportunityRanking::apply($query))
            ->get()
            ->map(fn (Opportunity $opportunity): array => [
                'opportunity' => $opportunity,
                'evaluation' => $opportunity->latestEvaluation,
                'notice' => $opportunity->latestNotice,
            ])
            ->all();
    }
}

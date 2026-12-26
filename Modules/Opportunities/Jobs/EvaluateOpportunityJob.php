<?php

declare(strict_types=1);

namespace Modules\Opportunities\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Scoring\OpportunityEvaluator;

/**
 * Evaluates the latest observed notice revision of one opportunity: an
 * evidence-only hard filter, three independently-known axes, a weighted
 * score, and a tier (see Scoring/OpportunityEvaluator). Not registered on
 * the scheduler and not dispatched from any boot-time or provider code;
 * dispatching it is a separate, manually authorized operational decision.
 */
class EvaluateOpportunityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly int $opportunityId) {}

    public function handle(OpportunityEvaluator $evaluator): void
    {
        $notice = OpportunityNotice::query()
            ->where('opportunity_id', $this->opportunityId)
            ->orderByDesc('observed_at')
            ->orderByDesc('id')
            ->first();

        if ($notice === null) {
            Log::warning('Opportunities: no notice found for opportunity, skipping evaluation.', [
                'opportunity_id' => $this->opportunityId,
            ]);

            return;
        }

        $evaluator->evaluate($notice);
    }
}

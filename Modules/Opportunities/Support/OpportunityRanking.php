<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

use Illuminate\Database\Eloquent\Builder;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityEvaluation;
use Modules\Opportunities\Models\OpportunityNotice;

/**
 * CLA-747 — the one order every opportunity list uses: the latest
 * evaluation's fit, highest first; then the latest notice's deadline,
 * earliest first; unscored opportunities and unknown deadlines last.
 *
 * Neither the review workspace nor the weekly digest ordered by anything
 * before this, so a calibrated fit was invisible to whoever read them.
 *
 * "Latest" mirrors Opportunity::latestEvaluation() (evaluated_at) and
 * Opportunity::latestNotice() (observed_at), with id as the tie-break, so
 * the sort always uses the same row the screen displays.
 */
final class OpportunityRanking
{
    /**
     * @param  Builder<Opportunity>  $query
     * @return Builder<Opportunity>
     */
    public static function apply(Builder $query): Builder
    {
        $opportunities = (new Opportunity)->getTable();

        $latestFit = OpportunityEvaluation::query()
            ->select('fit_score')
            ->whereColumn('opportunity_id', "{$opportunities}.id")
            ->orderByDesc('evaluated_at')
            ->orderByDesc('id')
            ->limit(1);

        $latestDeadline = OpportunityNotice::query()
            ->select('submission_deadline_at')
            ->whereColumn('opportunity_id', "{$opportunities}.id")
            ->orderByDesc('observed_at')
            ->orderByDesc('id')
            ->limit(1);

        return $query
            ->select("{$opportunities}.*")
            ->addSelect([
                'ranking_fit_score' => $latestFit,
                'ranking_deadline_at' => $latestDeadline,
            ])
            ->orderByRaw('ranking_fit_score IS NULL')
            ->orderByDesc('ranking_fit_score')
            ->orderByRaw('ranking_deadline_at IS NULL')
            ->orderBy('ranking_deadline_at')
            ->orderBy("{$opportunities}.id");
    }
}

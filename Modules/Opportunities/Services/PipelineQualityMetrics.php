<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Modules\Opportunities\Enums\EvaluationTier;
use Modules\Opportunities\Enums\RelevanceAssessment;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\OpportunityExposure;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Support\PipelineQualityReport;

/**
 * Computes precision, a proxy for recall, noise/rejection rates, review
 * coverage, and per-source breakdowns purely from data the module already
 * persists (Feedback, OpportunityExposure, Opportunity::latestEvaluation).
 * Read-only: no writes, no side effects, no queue/mail dependency. Every
 * ratio is null (never 0/NaN/exception) when its denominator is zero --
 * see design.md in openspec/changes/opportunities-quality-metrics/ for the
 * exact definition of every metric and why each denominator was chosen.
 */
class PipelineQualityMetrics
{
    public function compute(CarbonInterface $windowStart, CarbonInterface $windowEnd, ?OpportunitySource $source = null): PipelineQualityReport
    {
        $exposures = OpportunityExposure::query()
            ->whereBetween('exposed_at', [$windowStart, $windowEnd])
            ->with(['opportunity.latestEvaluation', 'feedback'])
            ->get();

        $feedback = Feedback::query()
            ->whereBetween('assessed_at', [$windowStart, $windowEnd])
            ->with('opportunity.latestEvaluation')
            ->get();

        if ($source !== null) {
            $exposures = $this->scopedToSource($exposures, $source->id);
            $feedback = $this->scopedToSource($feedback, $source->id);

            return $this->buildReport($exposures, $feedback, $windowStart, $windowEnd);
        }

        $report = $this->buildReport($exposures, $feedback, $windowStart, $windowEnd);

        $sourceIds = $exposures->pluck('opportunity.opportunity_source_id')
            ->merge($feedback->pluck('opportunity.opportunity_source_id'))
            ->filter()
            ->unique();

        $bySource = [];

        foreach ($sourceIds as $sourceId) {
            $namespace = OpportunitySource::query()->find($sourceId)?->namespace ?? (string) $sourceId;

            $bySource[$namespace] = $this->buildReport(
                $this->scopedToSource($exposures, $sourceId),
                $this->scopedToSource($feedback, $sourceId),
                $windowStart,
                $windowEnd,
            );
        }

        return new PipelineQualityReport(
            reviewCoverage: $report->reviewCoverage,
            precision: $report->precision,
            proxyRecall: $report->proxyRecall,
            noiseRateAmongReviewed: $report->noiseRateAmongReviewed,
            rejectionRateAmongShown: $report->rejectionRateAmongShown,
            uniqueNewRelevantCount: $report->uniqueNewRelevantCount,
            disagreementCount: $report->disagreementCount,
            rawCounts: $report->rawCounts,
            bySource: $bySource,
        );
    }

    /**
     * @param  Collection<int, OpportunityExposure|Feedback>  $collection
     * @return Collection<int, OpportunityExposure|Feedback>
     */
    private function scopedToSource(Collection $collection, int $sourceId): Collection
    {
        return $collection->filter(
            fn (OpportunityExposure|Feedback $row): bool => $row->opportunity->opportunity_source_id === $sourceId
        )->values();
    }

    /**
     * @param  Collection<int, OpportunityExposure>  $exposures
     * @param  Collection<int, Feedback>  $feedback
     */
    private function buildReport(Collection $exposures, Collection $feedback, CarbonInterface $windowStart, CarbonInterface $windowEnd): PipelineQualityReport
    {
        $exposuresWithFeedback = $exposures->filter(fn (OpportunityExposure $e): bool => $e->feedback->isNotEmpty())->count();
        $exposuresWithIrrelevant = $exposures->filter(
            fn (OpportunityExposure $e): bool => $e->feedback->contains(fn (Feedback $f): bool => $f->assessment === RelevanceAssessment::Irrelevant)
        )->count();

        $feedbackIrrelevant = $feedback->filter(fn (Feedback $f): bool => $f->assessment === RelevanceAssessment::Irrelevant)->count();
        $relevantFeedback = $feedback->filter(fn (Feedback $f): bool => $f->assessment === RelevanceAssessment::Relevant);

        $isScored = fn (Feedback $f): bool => $f->opportunity->latestEvaluation?->tier === EvaluationTier::Scored;

        $scoredReviewedFeedback = $feedback->filter($isScored);
        $scoredReviewedRelevant = $scoredReviewedFeedback->filter(fn (Feedback $f): bool => $f->assessment === RelevanceAssessment::Relevant);
        $relevantAndScored = $relevantFeedback->filter($isScored);

        $uniqueNewRelevantCount = $relevantFeedback
            ->filter(fn (Feedback $f): bool => $f->opportunity->first_observed_at?->between($windowStart, $windowEnd) ?? false)
            ->pluck('opportunity_id')
            ->unique()
            ->count();

        $disagreementCount = $feedback
            ->groupBy('opportunity_exposure_id')
            ->filter(fn (Collection $group): bool => $group->pluck('assessment')->unique()->count() > 1)
            ->count();

        $rawCounts = [
            'exposures' => $exposures->count(),
            'exposuresWithFeedback' => $exposuresWithFeedback,
            'exposuresWithIrrelevant' => $exposuresWithIrrelevant,
            'feedbackTotal' => $feedback->count(),
            'feedbackIrrelevant' => $feedbackIrrelevant,
            'feedbackRelevant' => $relevantFeedback->count(),
            'scoredReviewedFeedback' => $scoredReviewedFeedback->count(),
            'scoredReviewedRelevant' => $scoredReviewedRelevant->count(),
            'feedbackRelevantAndScored' => $relevantAndScored->count(),
        ];

        return new PipelineQualityReport(
            reviewCoverage: $this->ratio($rawCounts['exposuresWithFeedback'], $rawCounts['exposures']),
            precision: $this->ratio($rawCounts['scoredReviewedRelevant'], $rawCounts['scoredReviewedFeedback']),
            proxyRecall: $this->ratio($rawCounts['feedbackRelevantAndScored'], $rawCounts['feedbackRelevant']),
            noiseRateAmongReviewed: $this->ratio($rawCounts['feedbackIrrelevant'], $rawCounts['feedbackTotal']),
            rejectionRateAmongShown: $this->ratio($rawCounts['exposuresWithIrrelevant'], $rawCounts['exposures']),
            uniqueNewRelevantCount: $uniqueNewRelevantCount,
            disagreementCount: $disagreementCount,
            rawCounts: $rawCounts,
        );
    }

    private function ratio(int $numerator, int $denominator): ?float
    {
        return $denominator === 0 ? null : $numerator / $denominator;
    }
}

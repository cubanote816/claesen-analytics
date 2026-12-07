<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

/**
 * Immutable result of one PipelineQualityMetrics::compute() call. Every
 * ratio is null when its denominator is zero -- never 0, NaN, or the
 * result of a division-by-zero. $rawCounts always exposes the numerator/
 * denominator behind every ratio so a consumer can never misread a bare
 * percentage without its population.
 *
 * @property-read array{exposures: int, exposuresWithFeedback: int, exposuresWithIrrelevant: int, feedbackTotal: int, feedbackIrrelevant: int, feedbackRelevant: int, scoredReviewedFeedback: int, scoredReviewedRelevant: int} $rawCounts
 * @property-read array<string, self> $bySource
 */
final class PipelineQualityReport
{
    /**
     * @param  array<string, int>  $rawCounts
     * @param  array<string, self>  $bySource
     */
    public function __construct(
        public readonly ?float $reviewCoverage,
        public readonly ?float $precision,
        public readonly ?float $proxyRecall,
        public readonly ?float $noiseRateAmongReviewed,
        public readonly ?float $rejectionRateAmongShown,
        public readonly int $uniqueNewRelevantCount,
        public readonly int $disagreementCount,
        public readonly array $rawCounts,
        public readonly array $bySource = [],
    ) {}
}

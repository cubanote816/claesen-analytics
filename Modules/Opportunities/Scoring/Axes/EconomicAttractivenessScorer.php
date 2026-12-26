<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Axes;

use Modules\Opportunities\Enums\ProfitabilityStatus;
use Modules\Opportunities\Scoring\EvaluationInput;

/**
 * Not a plain AxisScorer: the axis points are a direct function of the
 * profitability verdict, so both are computed together by assess() and the
 * evaluator reads both from the same EconomicAssessment. estimate() never
 * infers a cost — the only value-only inference is `value_below_threshold`
 * (profit cannot exceed revenue), everything else requires a complete,
 * evidenced cost assessment.
 */
final class EconomicAttractivenessScorer
{
    public function assess(EvaluationInput $input): EconomicAssessment
    {
        $notice = $input->notice;
        $minMarginAmount = (float) $input->minMargin['amount'];
        $minMarginCurrency = $input->minMargin['currency'];

        if ($notice->value_amount === null || $notice->value_currency === null) {
            return new EconomicAssessment(
                new AxisResult(null, false, [], [['code' => 'value_unknown', 'params' => [], 'evidence' => null]]),
                ProfitabilityStatus::UnknownNeedsReview,
            );
        }

        if ($notice->value_currency !== $minMarginCurrency) {
            return new EconomicAssessment(
                new AxisResult(null, false, [], [['code' => 'foreign_currency', 'params' => ['notice_currency' => $notice->value_currency, 'threshold_currency' => $minMarginCurrency], 'evidence' => null]]),
                ProfitabilityStatus::UnknownNeedsReview,
            );
        }

        $value = (float) $notice->value_amount;

        if ($value < $minMarginAmount) {
            return new EconomicAssessment(
                new AxisResult(0, true, [['code' => 'value_below_threshold', 'params' => ['value' => $value, 'min_margin' => $minMarginAmount], 'evidence' => null]], [['code' => 'economic_risk', 'params' => ['reason' => 'value_below_threshold'], 'evidence' => null]]),
                ProfitabilityStatus::ValueBelowThreshold,
            );
        }

        $sum = $this->completedCostSum($input, $minMarginCurrency);

        if ($sum === null) {
            return new EconomicAssessment(
                new AxisResult(null, false, [], [['code' => 'cost_assessment_required', 'params' => ['required_categories' => $input->requiredCostCategories], 'evidence' => null]]),
                ProfitabilityStatus::UnknownNeedsReview,
            );
        }

        $margin = $value - $sum;

        if ($margin < $minMarginAmount) {
            return new EconomicAssessment(
                new AxisResult(
                    0,
                    true,
                    [['code' => 'estimated_margin', 'params' => ['margin' => $margin, 'min_margin' => $minMarginAmount], 'evidence' => null]],
                    [['code' => 'economic_risk', 'params' => ['shortfall' => $minMarginAmount - $margin], 'evidence' => null]],
                ),
                ProfitabilityStatus::BelowThreshold,
                number_format($margin, 4, '.', ''),
                $minMarginCurrency,
            );
        }

        $points = $this->scaleMarginToPoints($margin, $minMarginAmount);

        return new EconomicAssessment(
            new AxisResult($points, true, [['code' => 'estimated_margin', 'params' => ['margin' => $margin, 'min_margin' => $minMarginAmount], 'evidence' => null]]),
            ProfitabilityStatus::MeetsThreshold,
            number_format($margin, 4, '.', ''),
            $minMarginCurrency,
        );
    }

    /**
     * Returns the sum of every "applies" line's amount when the assessment
     * is complete (every required category present as an amount or an
     * explicit not_applicable, and every amount already in the threshold
     * currency), or null when it is not.
     */
    private function completedCostSum(EvaluationInput $input, string $thresholdCurrency): ?float
    {
        $assessment = $input->costAssessment;

        if ($assessment === null) {
            return null;
        }

        $lines = $assessment->lines;
        $byCategory = [];
        foreach ($lines as $line) {
            $byCategory[$line['category']] = $line;
        }

        foreach ($input->requiredCostCategories as $required) {
            if (! isset($byCategory[$required])) {
                return null;
            }
        }

        $sum = 0.0;
        foreach ($lines as $line) {
            if ($line['applicability'] !== 'applies') {
                continue;
            }

            if (($line['currency'] ?? null) !== $thresholdCurrency) {
                return null;
            }

            $sum += (float) $line['amount'];
        }

        return $sum;
    }

    private function scaleMarginToPoints(float $margin, float $minMarginAmount): int
    {
        if ($minMarginAmount <= 0.0) {
            return 100;
        }

        $upperBound = 3 * $minMarginAmount;

        if ($margin >= $upperBound) {
            return 100;
        }

        $ratio = ($margin - $minMarginAmount) / ($upperBound - $minMarginAmount);

        return (int) round(50 + $ratio * 50);
    }
}

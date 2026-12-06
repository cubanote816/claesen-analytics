<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Axes;

use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Scoring\EvaluationInput;

/**
 * Days remaining until submission_deadline_at, compared against the
 * declared minimum preparation window. A deadline extracted from free text
 * only informs a flag — never the score, since it is not independently
 * verified structured data (see CLA-540's structured deadline column).
 */
final class TemporalViabilityScorer implements AxisScorer
{
    public function score(EvaluationInput $input): AxisResult
    {
        $deadline = $input->notice->submission_deadline_at;

        if ($deadline === null) {
            $flags = [];

            if ($this->hasTextOnlyDeadline($input)) {
                $flags[] = ['code' => 'deadline_from_text_only', 'params' => [], 'evidence' => $input->extraction->claims['submission_deadline']['evidence'] ?? null];
            }

            return new AxisResult(null, false, [], $flags);
        }

        if ($deadline->lessThan($input->today)) {
            return new AxisResult(
                0,
                true,
                [['code' => 'deadline_passed', 'params' => ['deadline' => $deadline->toDateString()], 'evidence' => null]],
                [['code' => 'deadline_passed', 'params' => ['deadline' => $deadline->toDateString()], 'evidence' => null]],
            );
        }

        $daysRemaining = $input->today->diffInDays($deadline);
        $threshold = $input->minPreparationDays;

        if ($daysRemaining >= 2 * $threshold) {
            $points = 100;
            $flags = [];
        } elseif ($daysRemaining >= $threshold) {
            $points = 60;
            $flags = [];
        } else {
            $points = 20;
            $flags = [['code' => 'short_preparation', 'params' => ['days_remaining' => $daysRemaining, 'min_preparation_days' => $threshold], 'evidence' => null]];
        }

        $basis = [['code' => 'days_remaining', 'params' => ['days_remaining' => $daysRemaining, 'min_preparation_days' => $threshold], 'evidence' => null]];

        return new AxisResult($points, true, $basis, $flags);
    }

    private function hasTextOnlyDeadline(EvaluationInput $input): bool
    {
        return $input->extraction !== null
            && $input->extraction->status === ExtractionStatus::Succeeded
            && ($input->extraction->claims['submission_deadline']['value'] ?? null) !== null;
    }
}

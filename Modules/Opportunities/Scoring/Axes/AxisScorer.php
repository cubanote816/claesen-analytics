<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Axes;

use Modules\Opportunities\Scoring\EvaluationInput;

interface AxisScorer
{
    public function score(EvaluationInput $input): AxisResult;
}

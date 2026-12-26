<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Rules;

use Modules\Opportunities\Scoring\EvaluationInput;

interface HardFilterRule
{
    /**
     * @return list<HardFilterOutcome>
     */
    public function evaluate(EvaluationInput $input): array;
}

<?php

namespace Modules\Magazijn\Exceptions;

use Modules\Magazijn\Support\CafcaOutcome;

/** KNX-85: thrown inside the CAFCA transaction to roll it back with a known outcome. Never leaves CafcaWriteBack. */
class CafcaAbort extends \RuntimeException
{
    public function __construct(public readonly CafcaOutcome $outcome)
    {
        parent::__construct("cafca_abort:{$outcome->status}:{$outcome->reason}");
    }
}

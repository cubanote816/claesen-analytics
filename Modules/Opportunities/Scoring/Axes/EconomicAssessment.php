<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Axes;

use Modules\Opportunities\Enums\ProfitabilityStatus;

/**
 * The economic axis's result plus the profitability verdict it is derived
 * from — the two are computed together because the axis points are a direct
 * function of the profitability status.
 */
final class EconomicAssessment
{
    public function __construct(
        public readonly AxisResult $axis,
        public readonly ProfitabilityStatus $profitabilityStatus,
        public readonly ?string $estimatedMarginAmount = null,
        public readonly ?string $estimatedMarginCurrency = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

/**
 * What is knowable about an opportunity's profitability. Never fabricated:
 * UnknownNeedsReview is the default absent a complete, evidenced cost
 * assessment.
 */
enum ProfitabilityStatus: string
{
    case UnknownNeedsReview = 'unknown_needs_review';
    case ValueBelowThreshold = 'value_below_threshold';
    case BelowThreshold = 'below_threshold';
    case MeetsThreshold = 'meets_threshold';
}

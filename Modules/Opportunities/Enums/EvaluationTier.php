<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

/**
 * Ranking tier for one opportunity evaluation. Precedence (highest first):
 * Eliminated > Incomplete > Deprioritized > NeedsReview > Scored.
 */
enum EvaluationTier: string
{
    case Eliminated = 'eliminated';
    case Incomplete = 'incomplete';
    case NeedsReview = 'needs_review';
    case Scored = 'scored';
    case Deprioritized = 'deprioritized';
}

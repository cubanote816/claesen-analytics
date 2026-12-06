<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

/**
 * Closed set of scoring parameters CLA-417 reads. Each key's current value
 * is the latest append-only ScoringParameter row for that key.
 */
enum ScoringParameterKey: string
{
    case MinMargin = 'min_margin';
    case AxisWeights = 'axis_weights';
    case TechnicalFitRubric = 'technical_fit_rubric';
    case RequiredCostCategories = 'required_cost_categories';
    case MinPreparationDays = 'min_preparation_days';
    case MinEvidenceCoverage = 'min_evidence_coverage';
}

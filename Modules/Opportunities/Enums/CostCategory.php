<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

/**
 * Closed set of cost categories a CostAssessment line may declare.
 */
enum CostCategory: string
{
    case Execution = 'execution';
    case Transport = 'transport';
    case Machinery = 'machinery';
    case Lodging = 'lodging';
    case PerDiem = 'per_diem';
    case Financing = 'financing';
    case Other = 'other';
}

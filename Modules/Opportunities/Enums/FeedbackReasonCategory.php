<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum FeedbackReasonCategory: string
{
    case ServiceFit = 'service_fit';
    case CostMargin = 'cost_margin';
    case Travel = 'travel';
    case TemporalCapacity = 'temporal_capacity';
    case Deadline = 'deadline';
    case Other = 'other';
}

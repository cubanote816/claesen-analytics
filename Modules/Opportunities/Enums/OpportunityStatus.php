<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum OpportunityStatus: string
{
    case Unknown = 'unknown';
    case Planned = 'planned';
    case Active = 'active';
    case Cancelled = 'cancelled';
    case Complete = 'complete';
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum PursuitState: string
{
    case Unknown = 'unknown';
    case Pending = 'pending';
    case Bid = 'bid';
    case NoBid = 'no_bid';
}

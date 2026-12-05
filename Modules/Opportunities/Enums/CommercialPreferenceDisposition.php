<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum CommercialPreferenceDisposition: string
{
    case Preferred = 'preferred';
    case Excluded = 'excluded';
}

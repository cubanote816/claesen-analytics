<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum CapabilityStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Inactive = 'inactive';
}

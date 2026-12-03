<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum CommercialPreferenceScope: string
{
    case Global = 'global';
    case Source = 'source';
}

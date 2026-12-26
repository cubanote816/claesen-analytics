<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum ExposureContextType: string
{
    case Digest = 'digest';
    case ReviewQueue = 'review_queue';
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum DigestDeliveryStatus: string
{
    case Sent = 'sent';
    case Failed = 'failed';
}

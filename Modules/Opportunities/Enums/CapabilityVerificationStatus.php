<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum CapabilityVerificationStatus: string
{
    case Verified = 'VERIFIED';
    case PartiallyVerified = 'PARTIALLY_VERIFIED';
    case Unknown = 'UNKNOWN';
    case NotAvailable = 'NOT_AVAILABLE';
}

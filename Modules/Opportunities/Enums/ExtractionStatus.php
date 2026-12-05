<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

/**
 * Outcome of one evidence-extraction attempt against a notice. A failed or
 * unavailable extraction is recorded explicitly — never silently treated as
 * an empty success.
 */
enum ExtractionStatus: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Unavailable = 'unavailable';
}

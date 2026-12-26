<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

enum CommercialOutcomeState: string
{
    case Unknown = 'unknown';
    case NotYetKnown = 'not_yet_known';
    case Won = 'won';
    case Lost = 'lost';
}

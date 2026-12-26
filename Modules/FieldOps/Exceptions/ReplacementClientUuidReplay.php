<?php

declare(strict_types=1);

namespace Modules\FieldOps\Exceptions;

use Modules\FieldOps\Models\Luminaire;
use RuntimeException;

/**
 * CLA-874: thrown by LuminaireReplacementService, before anything is written,
 * when a luminaire already holds the request's `client_uuid` by the time the
 * previous luminaire is locked (a concurrent retry won the race). The
 * controller resolves it to 200 (same replacement) or 409 (anything else).
 */
class ReplacementClientUuidReplay extends RuntimeException
{
    public function __construct(public readonly Luminaire $luminaire)
    {
        parent::__construct('A luminaire already holds this replacement client UUID.');
    }
}

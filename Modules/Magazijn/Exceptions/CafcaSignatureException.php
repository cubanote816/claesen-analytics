<?php

namespace Modules\Magazijn\Exceptions;

/** KNX-85 S4: the user has no usable CAFCA login, so nothing can be signed. `reason`: no_match | ambiguous | too_long. */
class CafcaSignatureException extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("no_signature:$reason");
    }
}

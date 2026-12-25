<?php

namespace Modules\Magazijn\Exceptions;

use Illuminate\Http\JsonResponse;
use Modules\Magazijn\Models\ZoneClaim;
use Modules\Magazijn\Services\Zones;
use RuntimeException;

/** MAG-24 S3: the zone is held by somebody else and the claim was not forced. */
class ZoneClaimedException extends RuntimeException
{
    public function __construct(private readonly ZoneClaim $claim)
    {
        parent::__construct('zone_claimed');
    }

    public function report(): bool
    {
        return true; // expected conflict: it does not fill the error log
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => 'zone_claimed', 'claim' => Zones::present($this->claim)], 409);
    }
}

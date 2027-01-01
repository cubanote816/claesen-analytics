<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Models\Complex;

/**
 * 022 F2: confirms a complex's stored location without moving the pin.
 * Same stamp the API update (ComplexController) sets when a pin is placed.
 */
class ComplexLocationService
{
    /** Whether the explicit «Confirm location» action applies to this complex. */
    public function canConfirm(Complex $complex): bool
    {
        return $complex->lat !== null
            && $complex->lng !== null
            && $complex->location_confirmed_at === null;
    }

    /**
     * Stamps `location_confirmed_at` (the model bumps `version` as on any save).
     * Lat/lng are never touched. Returns false when there is nothing to confirm
     * (no coordinates, or already confirmed), judged on the locked row.
     */
    public function confirm(Complex $complex): bool
    {
        return DB::transaction(function () use ($complex): bool {
            $locked = Complex::query()->lockForUpdate()->findOrFail($complex->getKey());

            if (! $this->canConfirm($locked)) {
                $complex->refresh();

                return false;
            }

            $locked->location_confirmed_at = now();
            $locked->save();

            $complex->refresh();

            return true;
        });
    }
}

<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Magazijn\Models\LocationChange;
use Modules\Magazijn\Models\Product;

/**
 * KNX-83: the one place that sets, changes and removes the location an article gets from the app
 * when CAFCA has no position for it. The API and the Bertels panel both call it, so the rules
 * (eligibility, validation, history) cannot differ. The sync takes the location back through
 * ProductMirror when CAFCA gets a position ("CAFCA manda").
 */
class AppLocation
{
    public const MAX_POSITION = 100;

    /**
     * The CAFCA warehouses known to the mirror, in natural order.
     *
     * @return list<string>
     */
    public function cafcaWarehouses(): array
    {
        $names = Product::query()->where('is_active', true)->whereNotNull('warehouse')->where('warehouse', '<>', '')
            ->distinct()->pluck('warehouse')->map(fn (string $name) => trim($name))->unique()->all();
        usort($names, 'strnatcasecmp');

        return array_values($names);
    }

    /**
     * The warehouses an app location can be put in: CAFCA's and (MAG-24) the active own zones of the office, in natural
     * order. An own zone never has the name of a CAFCA warehouse (Zones).
     *
     * @return list<string>
     */
    public function warehouses(): array
    {
        return array_column(app(Zones::class)->definitions(), 'name');
    }

    /** An active article that has no position in CAFCA. */
    public function eligible(Product $product): bool
    {
        return $product->is_active && $product->cafca_position === null;
    }

    /**
     * Sets or changes the location. Saving what is already stored writes nothing.
     *
     * @throws ValidationException
     */
    public function assign(Product $product, Authenticatable $user, mixed $warehouse, mixed $position): Product
    {
        $position = is_string($position) ? trim($position) : $position;
        $data = Validator::make(
            ['warehouse' => $warehouse, 'position' => $position === '' ? null : $position],
            [
                'warehouse' => ['required', 'string', Rule::in($this->warehouses())],
                'position' => ['required', 'string', 'max:'.self::MAX_POSITION],
            ],
        )->validate();

        return DB::transaction(function () use ($product, $user, $data) {
            $locked = $this->lockEligible($product);

            if ($locked->app_warehouse === $data['warehouse'] && $locked->app_position === $data['position'] && $locked->app_position !== null) {
                return $locked;
            }

            $this->record($locked, $locked->app_position === null ? 'set' : 'change', $user, $data['warehouse'], $data['position']);
            $locked->forceFill([
                'app_warehouse' => $data['warehouse'],
                'app_position' => $data['position'],
                'app_location_by' => $user->getAuthIdentifier(),
                'app_location_at' => now(),
            ])->save();

            return $locked->load('appLocationBy');
        });
    }

    /**
     * Removes the location; without one there is nothing to remove and nothing is written.
     *
     * @throws ValidationException
     */
    public function remove(Product $product, Authenticatable $user): Product
    {
        return DB::transaction(function () use ($product, $user) {
            $locked = $this->lockEligible($product);

            if ($locked->app_position === null) {
                return $locked;
            }

            $this->record($locked, 'remove', $user, null, null);
            $locked->forceFill(['app_warehouse' => null, 'app_position' => null, 'app_location_by' => null, 'app_location_at' => null])->save();

            return $locked->load('appLocationBy');
        });
    }

    /** Re-reads the row under lock: the sync may have given it a CAFCA position meanwhile. */
    private function lockEligible(Product $product): Product
    {
        $locked = Product::query()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();

        if (! $this->eligible($locked)) {
            throw ValidationException::withMessages(['product' => __($locked->is_active ? 'magazijn.location.has_cafca_position' : 'magazijn.location.inactive')]);
        }

        return $locked;
    }

    private function record(Product $product, string $action, Authenticatable $user, ?string $warehouse, ?string $position): void
    {
        LocationChange::create([
            'product_id' => $product->id,
            'user_id' => $user->getAuthIdentifier(),
            'action' => $action,
            'warehouse_before' => $product->app_warehouse,
            'warehouse_after' => $warehouse,
            'position_before' => $product->app_position,
            'position_after' => $position,
        ] + app(GuestMode::class)->attribution($user));
    }
}

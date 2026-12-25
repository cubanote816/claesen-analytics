<?php

namespace Modules\Magazijn\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Magazijn\Models\Product;

/** @mixin Product */
class ProductResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cafca_id' => $this->cafca_id,
            'reference' => $this->reference,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'brand' => $this->brand,
            'unit' => $this->unit,
            // KNX-83: the shown warehouse and location: CAFCA's, else the one assigned from the app
            'warehouse' => $this->effectiveWarehouse(),
            'location' => $this->effectiveLocation(),
            'other_locations' => $this->other_locations,
            'location_source' => $this->locationSource(),
            'app_location' => $this->hasAppLocation() ? [
                'warehouse' => $this->app_warehouse,
                'position' => $this->app_position,
                'by' => $this->appLocationBy?->name,
                'at' => $this->app_location_at?->toIso8601String(),
            ] : null,
            // MAG-14: the quantity CAFCA had at the shown CAFCA location on the last sync or write
            // (null = CAFCA has no location row for it); the app shows it until the product is counted
            'cafca_quantity' => $this->cafca_quantity === null ? null : (float) $this->cafca_quantity,
            'stock' => $this->stock ? [
                'quantity' => (float) $this->stock->quantity,
                'version' => $this->stock->version,
                'counted_at' => $this->stock->counted_at->toIso8601String(),
                'counted_by' => $this->stock->user?->name,
            ] : null,
            // MAG-21: the latest photo of the article, and what the warehouse already suggested and waits for the office
            // (an object so "nothing" is {}, never [])
            'photo_url' => $this->photoUrl(),
            'pending_suggestions' => (object) $this->pendingSuggestions->pluck('value', 'field')->all(),
        ];
    }
}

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
            'warehouse' => $this->warehouse,
            'location' => $this->location,
            'other_locations' => $this->other_locations,
            'stock' => $this->stock ? [
                'quantity' => (float) $this->stock->quantity,
                'version' => $this->stock->version,
                'counted_at' => $this->stock->counted_at->toIso8601String(),
                'counted_by' => $this->stock->user?->name,
            ] : null,
        ];
    }
}

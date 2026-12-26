<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\FieldOps\Enums\TerrainOutlineSource;

class TerrainOutlineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'length_m' => $this->length_m,
            'width_m' => $this->width_m,
            'rotation_deg' => $this->rotation_deg,
            'visible_on_imagery' => (bool) $this->visible_on_imagery,
            'source' => $this->source instanceof TerrainOutlineSource ? $this->source->value : $this->source,
            'geojson' => $this->geojson,
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

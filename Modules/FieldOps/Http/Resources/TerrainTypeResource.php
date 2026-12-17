<?php

namespace Modules\FieldOps\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class TerrainTypeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->getTranslations('type'),
            'code' => $this->code,
            'pin_color' => $this->pin_color,
            'default_length_m' => $this->default_length_m,
            'default_width_m' => $this->default_width_m,
        ];
    }
}

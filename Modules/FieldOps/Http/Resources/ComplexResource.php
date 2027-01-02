<?php

namespace Modules\FieldOps\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\FieldOps\Http\Resources\Concerns\HasMediaPayload;

class ComplexResource extends JsonResource
{
    use HasMediaPayload;

    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'version' => (int) ($this->version ?? 1),
            'name' => $this->name,
            'city' => $this->city,
            'street' => $this->street,
            'zipcode' => $this->zipcode,
            'country_code' => $this->country_code,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'zoom' => $this->zoom ?? 17.0,
            'location_confirmed_at' => $this->location_confirmed_at?->toIso8601String(),
            'is_sports_facility' => (bool) ($this->is_sports_facility ?? true),
            'duplicate_of_complex_id' => $this->duplicate_of_complex_id !== null ? (int) $this->duplicate_of_complex_id : null,
            'client' => $this->whenLoaded('client', fn () => new FoClientResource($this->client)),
            'counts' => $this->when($this->getAttribute('counts') !== null, fn () => $this->getAttribute('counts')),
            'photos' => $this->photosPayload(),
            'documents' => $this->documentsPayload(),
            'created_by' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
            ]),
        ];
    }
}

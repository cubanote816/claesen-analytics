<?php

namespace Modules\FieldOps\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\FieldOps\Http\Resources\Concerns\HasMediaPayload;

class StructureResource extends JsonResource
{
    use HasMediaPayload;

    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'version' => (int) ($this->version ?? 1),
            'complex_id' => $this->complex_id,
            'code' => $this->code,
            'structure_type' => $this->whenLoaded('structureType', fn () => [
                'id' => $this->structureType->id,
                'name' => $this->structureType->getTranslations('name'),
                'code' => $this->structureType->code,
                'pin_color' => $this->structureType->pin_color,
            ]),
            'height' => $this->height,
            'height_cm' => $this->height_cm,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'info' => $this->getTranslations('info'),
            'access_type' => $this->whenLoaded('accessType', fn () => $this->accessType ? [
                'id' => $this->accessType->id,
                'name' => $this->accessType->getTranslations('name'),
            ] : null),
            'access_active' => (bool) $this->access_active,
            'safety_type' => $this->whenLoaded('safetyType', fn () => $this->safetyType ? [
                'id' => $this->safetyType->id,
                'name' => $this->safetyType->getTranslations('name'),
            ] : null),
            'safety_certified' => (bool) $this->safety_certified,
            'cafca_material_id' => $this->cafca_material_id,
            'photos' => $this->photosPayload(),
            'documents' => $this->documentsPayload(),
            'terrain_ids' => $this->whenLoaded('terrains', fn () => $this->terrains->pluck('id')->map(fn ($id): int => (int) $id)->values()->all()),
            'terrains' => $this->whenLoaded('terrains', fn () => $this->terrains->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->getTranslations('name'),
            ])),
            'created_by' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
            ]),
            // Only present in show() — luminaireFrames is not loaded in index()
            // because the nested payload is too heavy for a list response.
            'luminaire_frames' => $this->whenLoaded('luminaireFrames', fn () => $this->luminaireFrames->map(fn ($frame) => [
                'id' => $frame->id,
                'luminaires' => $frame->luminaires->map(fn ($l) => [
                    'id' => $l->id,
                    // LuminaireType.name es un string plano, no traducible (ver Slice C /
                    // CLAUDE.md FO-008) — a diferencia de StructureType/AccessType/etc.
                    'type' => $l->luminaireType?->name,
                ]),
            ])),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}

<?php

namespace Modules\Magazijn\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Magazijn\Models\Candidate;

/** @mixin Candidate */
class CandidateResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $count = $this->latestCount;

        return [
            'id' => $this->id,
            'barcode' => $this->barcode,
            'description' => $this->description,
            'brand' => $this->brand,
            'supplier_reference' => $this->supplier_reference,
            'unit' => $this->unit,
            'warehouse' => $this->warehouse,
            'position' => $this->position,
            'status' => $this->status,
            'reason' => $this->reason,
            'source' => $this->source,
            'matched_product' => $this->matchedProduct ? [
                'id' => $this->matchedProduct->id,
                'reference' => $this->matchedProduct->reference,
                'name' => $this->matchedProduct->name,
            ] : null,
            'reported_by' => $this->reporter?->name,
            'latest_count' => $count ? [
                'quantity' => (float) $count->quantity,
                'note' => $count->note,
                'counted_at' => $count->created_at->toIso8601String(),
                'counted_by' => $count->user?->name,
            ] : null,
            'photos' => $this->getMedia('photos')->map(fn ($media) => ['id' => $media->id, 'url' => route('api.magazijn.candidates.photos.show', ['candidate' => $this->id, 'media' => $media->id], absolute: false)])->values()->all(),
            'suggestion' => $this->suggestion_type === null ? null : [
                'type' => $this->suggestion_type,
                'id' => $this->suggestion_id,
                'label' => $this->suggestion_label,
                'reason' => $this->suggestion_reason,
                'confidence' => (float) $this->suggestion_confidence,
            ],
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\FieldOps\Http\Requests\Concerns\ValidatesTenantScopedIds;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\FrameTerrainService;

class StoreLuminaireFrameRequest extends FormRequest
{
    use ValidatesTenantScopedIds;

    public function authorize(): bool
    {
        return $this->user()?->can('create', LuminaireFrame::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'luminaire_frame_type_id' => ['required', 'integer', 'exists:fo_luminaire_frame_types,id'],
            // A brand new frame must resolve to at least one real structure — a
            // frame with 0 structures is an orphan (CLA-278: field app / backoffice
            // parity, same rule the Filament form now enforces on create).
            'structure_ids' => ['required', 'array', 'min:1'],
            'structure_ids.*' => ['integer', 'distinct', 'exists:fo_structures,id'],
            'terrain_id' => ['sometimes', 'nullable', 'integer', 'exists:fo_terrains,id'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'client_uuid' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->assertTenantScopedIds($validator, 'structure_ids', Structure::class, $this->input('structure_ids'));

            if (! $this->filled('terrain_id') || $validator->errors()->has('terrain_id')) {
                return;
            }

            $this->assertTenantScopedIds($validator, 'terrain_id', Terrain::class, $this->input('terrain_id'));

            if ($validator->errors()->has('terrain_id') || $validator->errors()->has('structure_ids') || $validator->errors()->has('structure_ids.*')) {
                return;
            }

            $structureIds = is_array($this->input('structure_ids')) ? $this->input('structure_ids') : [];
            if (! app(FrameTerrainService::class)->terrainBelongsToStructures($this->integer('terrain_id'), $structureIds)) {
                $validator->errors()->add('terrain_id', __('fieldops::resource.luminaire_frames.validation.terrain_not_on_structures'));
            }
        });
    }
}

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

class UpdateLuminaireFrameRequest extends FormRequest
{
    use ValidatesTenantScopedIds;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Update intentionally does NOT require at least one structure — frames
        // that were already orphaned before this rule existed must stay editable
        // (same "required only on create" precedent as LuminaireResource's
        // complex/terrain/structure cascade).
        return [
            'luminaire_frame_type_id' => ['sometimes', 'integer', 'exists:fo_luminaire_frame_types,id'],
            // absent → no touch | null → detach all | array → sync
            'structure_ids' => ['sometimes', 'nullable', 'array'],
            'structure_ids.*' => ['integer', 'distinct', 'exists:fo_structures,id'],
            'terrain_id' => ['sometimes', 'nullable', 'integer', 'exists:fo_terrains,id'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'expected_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->has('structure_ids')) {
                $this->assertTenantScopedIds($validator, 'structure_ids', Structure::class, $this->input('structure_ids'));
            }

            if (! $this->filled('terrain_id') || $validator->errors()->has('terrain_id')) {
                return;
            }

            $this->assertTenantScopedIds($validator, 'terrain_id', Terrain::class, $this->input('terrain_id'));

            if ($validator->errors()->has('terrain_id') || $validator->errors()->has('structure_ids') || $validator->errors()->has('structure_ids.*')) {
                return;
            }

            /** @var LuminaireFrame|null $frame */
            $frame = $this->route('frame');
            $effectiveStructureIds = $this->has('structure_ids')
                ? (is_array($this->input('structure_ids')) ? $this->input('structure_ids') : [])
                : ($frame ? $frame->structures()->pluck('fo_structures.id')->all() : []);

            if (! app(FrameTerrainService::class)->terrainBelongsToStructures($this->integer('terrain_id'), $effectiveStructureIds)) {
                $validator->errors()->add('terrain_id', __('fieldops::resource.luminaire_frames.validation.terrain_not_on_structures'));
            }
        });
    }
}

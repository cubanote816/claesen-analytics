<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\FieldOps\Http\Requests\Concerns\ValidatesTenantScopedIds;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\FrameTerrainService;

class UpdateLuminaireRequest extends FormRequest
{
    use ValidatesTenantScopedIds;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $luminaireId = $this->route('luminaire')?->id;

        return [
            'luminaire_frame_id' => ['sometimes', 'integer', 'exists:fo_luminaire_frames,id'],
            'luminaire_type_id' => ['sometimes', 'integer', 'exists:fo_luminaire_types,id'],
            'luminaire_subgroup_id' => ['sometimes', 'integer', 'exists:fo_luminaire_subgroups,id'],
            'serial_number' => [
                'sometimes', 'string', 'max:50',
                Rule::unique('fo_luminaires', 'serial_number')->ignore($luminaireId),
            ],
            'frame_position' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'frame_x' => ['sometimes', 'nullable', 'numeric'],
            'frame_y' => ['sometimes', 'nullable', 'numeric'],
            'scale_x' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'scale_y' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'position_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'info' => ['sometimes', 'nullable', 'array:nl,en,fr,de'],
            'info.nl' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.en' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.fr' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.de' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'cafca_material_id' => ['sometimes', 'nullable', 'integer'],
            'terrain_override_id' => ['sometimes', 'nullable', 'integer', 'exists:fo_terrains,id'],
            'expected_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ($this->has('luminaire_frame_id')) {
                $this->assertTenantScopedIds($v, 'luminaire_frame_id', LuminaireFrame::class, $this->input('luminaire_frame_id'));
            }

            $luminaire = $this->route('luminaire');

            if ($this->filled('terrain_override_id') && ! $v->errors()->has('terrain_override_id')) {
                $this->assertTenantScopedIds($v, 'terrain_override_id', Terrain::class, $this->input('terrain_override_id'));

                $effectiveFrameId = $this->has('luminaire_frame_id')
                    ? $this->integer('luminaire_frame_id')
                    : (int) ($luminaire?->luminaire_frame_id ?? 0);

                if ($effectiveFrameId > 0 && ! $v->errors()->has('terrain_override_id') && ! $v->errors()->has('luminaire_frame_id')) {
                    if (! app(FrameTerrainService::class)->terrainBelongsToFrame($this->integer('terrain_override_id'), $effectiveFrameId)) {
                        $v->errors()->add('terrain_override_id', __('fieldops::resource.luminaires.validation.terrain_override_not_on_frame'));
                    }
                }
            }

            // Resolve effective type and subgroup — use sent value or fall back to current model
            $typeId = $this->has('luminaire_type_id')
                ? $this->integer('luminaire_type_id')
                : $luminaire?->luminaire_type_id;
            $subgroupId = $this->has('luminaire_subgroup_id')
                ? $this->integer('luminaire_subgroup_id')
                : $luminaire?->luminaire_subgroup_id;

            if ($typeId && $subgroupId
                && ! $v->errors()->has('luminaire_type_id')
                && ! $v->errors()->has('luminaire_subgroup_id')
            ) {
                $type = LuminaireType::find($typeId);
                if ($type && (int) $type->luminaire_subgroup_id !== (int) $subgroupId) {
                    $v->errors()->add('luminaire_type_id', 'The luminaire type does not belong to the selected subgroup.');
                }
            }
        });
    }
}

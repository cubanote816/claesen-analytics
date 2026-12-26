<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\FieldOps\Http\Requests\Concerns\ValidatesTenantScopedIds;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminairePosition;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\FrameTerrainService;

class StoreLuminaireRequest extends FormRequest
{
    use ValidatesTenantScopedIds;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Luminaire::class) ?? false;
    }

    public function rules(): array
    {
        $existingClientUuidId = null;
        $clientUuid = $this->input('client_uuid');
        if (is_string($clientUuid) && Str::isUuid($clientUuid)) {
            // Allow retries (200) and foreign-UUID conflicts (409) to reach the controller
            // instead of failing early on unique:serial_number (422).
            $existingClientUuidId = Luminaire::withTrashed()
                ->where('client_uuid', $clientUuid)
                ->value('id');
        }

        return [
            'luminaire_frame_id' => ['required', 'integer', 'exists:fo_luminaire_frames,id'],
            'luminaire_position_id' => ['sometimes', 'nullable', 'integer', 'exists:fo_luminaire_positions,id'],
            'luminaire_type_id' => ['required', 'integer', 'exists:fo_luminaire_types,id'],
            'luminaire_subgroup_id' => ['required', 'integer', 'exists:fo_luminaire_subgroups,id'],
            'serial_number' => [
                'sometimes',
                'nullable',
                'string',
                'max:50',
                Rule::unique('fo_luminaires', 'serial_number')->ignore($existingClientUuidId),
            ],
            'frame_position' => ['nullable', 'integer', 'min:1'],
            'frame_x' => ['nullable', 'numeric'],
            'frame_y' => ['nullable', 'numeric'],
            'scale_x' => ['nullable', 'numeric', 'min:0'],
            'scale_y' => ['nullable', 'numeric', 'min:0'],
            'position_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'info' => ['nullable', 'array:nl,en,fr,de'],
            'info.nl' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.en' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.fr' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.de' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'cafca_material_id' => ['nullable', 'integer'],
            'terrain_override_id' => ['sometimes', 'nullable', 'integer', 'exists:fo_terrains,id'],
            'client_uuid' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $this->assertTenantScopedIds($v, 'luminaire_frame_id', LuminaireFrame::class, $this->input('luminaire_frame_id'));

            if ($this->filled('terrain_override_id') && ! $v->errors()->has('terrain_override_id')) {
                $this->assertTenantScopedIds($v, 'terrain_override_id', Terrain::class, $this->input('terrain_override_id'));

                $frameId = $this->integer('luminaire_frame_id');
                if ($frameId && ! $v->errors()->has('terrain_override_id') && ! $v->errors()->has('luminaire_frame_id')) {
                    if (! app(FrameTerrainService::class)->terrainBelongsToFrame($this->integer('terrain_override_id'), $frameId)) {
                        $v->errors()->add('terrain_override_id', __('fieldops::resource.luminaires.validation.terrain_override_not_on_frame'));
                    }
                }
            }

            $typeId = $this->integer('luminaire_type_id');
            $subgroupId = $this->integer('luminaire_subgroup_id');

            if ($typeId && $subgroupId
                && ! $v->errors()->has('luminaire_type_id')
                && ! $v->errors()->has('luminaire_subgroup_id')
            ) {
                $type = LuminaireType::find($typeId);
                if ($type && (int) $type->luminaire_subgroup_id !== $subgroupId) {
                    $v->errors()->add('luminaire_type_id', 'The luminaire type does not belong to the selected subgroup.');
                }
            }

            $positionId = $this->integer('luminaire_position_id');
            if ($positionId && ! $v->errors()->has('luminaire_position_id')) {
                $position = LuminairePosition::find($positionId);

                if ($position && (int) $position->luminaire_frame_id !== $this->integer('luminaire_frame_id')) {
                    $v->errors()->add('luminaire_position_id', __('fieldops::resource.luminaires.position_frame_mismatch'));
                }
            }
        });
    }
}

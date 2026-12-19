<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\FieldOps\Http\Requests\Concerns\ValidatesTenantScopedIds;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\StructureHeightSync;

class UpdateStructureRequest extends FormRequest
{
    use ValidatesTenantScopedIds;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'structure_type_id' => ['sometimes', 'integer', 'exists:fo_structure_types,id'],
            'height' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'height_cm' => ['sometimes', 'nullable', 'integer', 'between:'.StructureHeightSync::MIN_HEIGHT_CM.','.StructureHeightSync::MAX_HEIGHT_CM],
            'lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'info' => ['sometimes', 'nullable', 'array:nl,en,fr,de'],
            'info.nl' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.en' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.fr' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.de' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'access_type_id' => ['sometimes', 'nullable', 'integer', 'exists:fo_access_types,id'],
            'access_active' => ['sometimes', 'nullable', 'boolean'],
            'safety_type_id' => ['sometimes', 'nullable', 'integer', 'exists:fo_safety_types,id'],
            'safety_certified' => ['sometimes', 'nullable', 'boolean'],
            'cafca_material_id' => ['sometimes', 'nullable', 'integer'],
            // absent → no touch | [] allowed when structure has complex_id | array → sync
            'terrain_ids' => ['sometimes', 'nullable', 'array'],
            'terrain_ids.*' => ['integer', 'distinct', 'exists:fo_terrains,id'],
            'expected_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->has('terrain_ids')) {
                return;
            }

            $structure = $this->route('structure');
            $rawTerrains = $this->input('terrain_ids', []);

            $terrainIds = collect(is_array($rawTerrains) ? $rawTerrains : [])
                ->filter(fn ($value) => is_numeric($value))
                ->map(fn ($value) => (int) $value)
                ->values();

            if ($terrainIds->isEmpty()) {
                if (! ($structure instanceof Structure) || $structure->complex_id === null) {
                    $validator->errors()->add('terrain_ids', __('fieldops::resource.structures.validation.terrain_required_without_complex'));
                }

                return;
            }

            $this->assertTenantScopedIds($validator, 'terrain_ids', Terrain::class, $rawTerrains);

            $complexIds = Terrain::query()
                ->whereIn('id', $terrainIds)
                ->pluck('complex_id')
                ->unique()
                ->values();

            if ($complexIds->count() > 1) {
                $validator->errors()->add('terrain_ids', __('fieldops::resource.structures.validation.terrain_same_complex'));

                return;
            }

            if ($structure instanceof Structure && $structure->complex_id !== null && $complexIds->count() === 1 && (int) $complexIds->first() !== (int) $structure->complex_id) {
                $validator->errors()->add('terrain_ids', __('fieldops::resource.structures.validation.terrain_same_complex'));
            }
        });
    }
}

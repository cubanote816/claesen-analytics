<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\FieldOps\Http\Requests\Concerns\ValidatesTenantScopedIds;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\StructureHeightSync;

class StoreStructureRequest extends FormRequest
{
    use ValidatesTenantScopedIds;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Structure::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'structure_type_id' => ['required', 'integer', 'exists:fo_structure_types,id'],
            'complex_id' => ['sometimes', 'nullable', 'integer', 'exists:fo_complexes,id'],
            'height' => ['nullable', 'integer', 'min:0'],
            'height_cm' => ['sometimes', 'nullable', 'integer', 'between:'.StructureHeightSync::MIN_HEIGHT_CM.','.StructureHeightSync::MAX_HEIGHT_CM],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'info' => ['nullable', 'array:nl,en,fr,de'],
            'info.nl' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.en' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.fr' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info.de' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'access_type_id' => ['nullable', 'integer', 'exists:fo_access_types,id'],
            'access_active' => ['nullable', 'boolean'],
            'safety_type_id' => ['nullable', 'integer', 'exists:fo_safety_types,id'],
            'safety_certified' => ['nullable', 'boolean'],
            'cafca_material_id' => ['nullable', 'integer'],
            'terrain_ids' => ['sometimes', 'nullable', 'array'],
            'terrain_ids.*' => ['integer', 'distinct', 'exists:fo_terrains,id'],
            'client_uuid' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('complex_id')) {
                $this->assertTenantScopedIds($validator, 'complex_id', Complex::class, [$this->input('complex_id')]);
            }

            $rawTerrains = $this->input('terrain_ids', []);
            if (is_array($rawTerrains) && $rawTerrains !== []) {
                $this->assertTenantScopedIds($validator, 'terrain_ids', Terrain::class, $rawTerrains);
            }

            $terrainIds = collect(is_array($rawTerrains) ? $rawTerrains : [])
                ->filter(fn ($value) => is_numeric($value))
                ->map(fn ($value) => (int) $value)
                ->values();

            if (! $this->filled('complex_id') && $terrainIds->isEmpty()) {
                $message = __('fieldops::resource.structures.validation.complex_or_terrain_required');
                $validator->errors()->add('complex_id', $message);
                $validator->errors()->add('terrain_ids', $message);

                return;
            }

            if ($terrainIds->isEmpty()) {
                return;
            }

            $complexIds = Terrain::query()
                ->whereIn('id', $terrainIds)
                ->pluck('complex_id')
                ->unique()
                ->values();

            if ($complexIds->count() > 1) {
                $validator->errors()->add('terrain_ids', __('fieldops::resource.structures.validation.terrain_same_complex'));

                return;
            }

            if ($this->filled('complex_id') && $complexIds->count() === 1 && (int) $complexIds->first() !== $this->integer('complex_id')) {
                $validator->errors()->add('terrain_ids', __('fieldops::resource.structures.validation.terrain_same_complex'));
            }
        });
    }
}

<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\FieldOps\Enums\TerrainOutlineSource;
use Modules\FieldOps\Models\Terrain;

class PutTerrainOutlineRequest extends FormRequest
{
    public function authorize(): bool
    {
        $terrain = $this->route('terrain');

        return $terrain instanceof Terrain
            && ($this->user()?->can('update', $terrain) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'length_m' => ['required', 'numeric', 'gt:0', 'max:9999.99'],
            'width_m' => ['required', 'numeric', 'gt:0', 'max:9999.99'],
            'rotation_deg' => ['required', 'numeric', 'gte:0', 'lt:180'],
            'visible_on_imagery' => ['sometimes', 'boolean'],
            'source' => ['required', 'string', Rule::enum(TerrainOutlineSource::class)],
            'geojson' => ['nullable', 'array'],
            'base_version' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }
}

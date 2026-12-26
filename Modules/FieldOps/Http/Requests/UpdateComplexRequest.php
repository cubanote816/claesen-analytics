<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateComplexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * client_id, name, street, city and zipcode are intentionally absent (FO-013, D3):
     * CAFCA owns client links and address fields and overwrites them every night via
     * ComplexRelationDeliverySyncService. FormRequest::validated() only returns keys
     * with rules defined here, so Sport payloads carrying name/address are accepted
     * without error and silently ignored before reaching Complex::fill().
     */
    public function rules(): array
    {
        return [
            'lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'zoom' => ['sometimes', 'nullable', 'numeric', 'between:1,22'],
            'expected_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}

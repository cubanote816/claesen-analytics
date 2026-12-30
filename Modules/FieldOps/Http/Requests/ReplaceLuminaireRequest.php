<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Support\FieldOpsDateTime;

class ReplaceLuminaireRequest extends FormRequest
{
    /**
     * CLA-813 (LightAtlas B1a): a replacement mutates an existing luminaire,
     * so it needs `update` on it (in scope + fieldops.update). The tenant
     * middleware only checks `view` for POST, which let read-only users
     * replace luminaires. Also covers the backoffice twin route.
     */
    public function authorize(): bool
    {
        $luminaire = $this->route('luminaire');

        return $luminaire instanceof Luminaire
            && (bool) $this->user()?->can('update', $luminaire);
    }

    public function rules(): array
    {
        $existingClientUuidId = null;
        $clientUuid = $this->input('client_uuid');
        if (is_string($clientUuid) && Str::isUuid($clientUuid)) {
            // CLA-874: let a retry (200) or a foreign-uuid conflict (409) reach the controller
            // instead of failing early on unique:serial_number (422). Same pattern as
            // StoreLuminaireRequest. authorize() has already run by now, so no 403 is bypassed.
            $existingClientUuidId = Luminaire::withTrashed()
                ->where('client_uuid', $clientUuid)
                ->value('id');
        }

        return [
            'luminaire_type_id' => ['required', 'integer', 'exists:fo_luminaire_types,id'],
            'luminaire_subgroup_id' => ['required', 'integer', 'exists:fo_luminaire_subgroups,id'],
            'serial_number' => [
                'required',
                'string',
                'max:50',
                Rule::unique('fo_luminaires', 'serial_number')->ignore($existingClientUuidId),
            ],
            'replacement_reason' => ['required', 'string', 'max:2000'],
            // CLA-896: not in the future beyond a small clock-skew margin (skewed clocks, offline sends).
            'maintenance_at' => ['nullable', 'date', 'before_or_equal:'.FieldOpsDateTime::latestAcceptable()->toIso8601String()],
            'employee_id' => ['nullable', 'string', 'exists:employees,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'root_cause' => ['nullable', 'string', 'max:1000'],
            'solution_applied' => ['nullable', 'string', 'max:1000'],
            'position_version' => ['required', 'integer', 'min:1'],
            'client_uuid' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'serial_number.unique' => __('fieldops::resource.luminaires.replacement.serial_taken'),
            'maintenance_at.before_or_equal' => __('fieldops::resource.luminaires.validation.maintenance_at_future'),
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $type = LuminaireType::find($this->integer('luminaire_type_id'));

            if ($type && (int) $type->luminaire_subgroup_id !== $this->integer('luminaire_subgroup_id')) {
                $validator->errors()->add('luminaire_type_id', 'The luminaire type does not belong to the selected subgroup.');
            }
        });
    }
}

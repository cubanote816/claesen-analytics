<?php

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\FieldOps\Services\FieldOpsTenantService;

class StoreLuminaireTypeFromSuggestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->can('fieldops.ai')
            && $user->can('fieldops.create')
            && app(FieldOpsTenantService::class)->hasActiveFieldOpsScope($user);
    }

    public function rules(): array
    {
        return [
            'brand' => ['required', 'string', 'max:255'],
            'model_name' => ['required', 'string', 'max:255'],
        ];
    }
}

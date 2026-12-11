<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * CLA-813 (LightAtlas B1f): creating a custom frame type is a catalog create,
 * so it needs fieldops.create like every other FieldOps create. It used to
 * validate inline with no permission check at all.
 */
class StoreCustomLuminaireFrameTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('fieldops.create');
    }

    public function rules(): array
    {
        return [
            'name'  => ['required', 'string', 'max:255'],
            'photo' => ['required', 'image', 'max:10240'],
        ];
    }
}

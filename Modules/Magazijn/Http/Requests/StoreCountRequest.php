<?php

namespace Modules\Magazijn\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCountRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // decimal: hay material que se cuenta por metros
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
            'expected_version' => ['required', 'integer', 'min:0'],
            'client_uuid' => ['required', 'uuid'],
        ];
    }
}

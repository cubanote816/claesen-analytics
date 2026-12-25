<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An employee work can be assigned to (CLA-866, S54). `id` is the employees.id string.
 */
class AssignableEmployeeResource extends JsonResource
{
    /**
     * @return array{id: string, name: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'name' => (string) $this->name,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Modules\Knx\Http\Resources;

use Illuminate\Http\Request;
use Modules\Knx\Models\KnxPlanDevice;

/**
 * A plan device as the field sees it (KNX-68): no `id`, no `symbolId`, no `bbox` — Veld draws the
 * standard icon of the type and addresses the device by `provisionalId` + page.
 *
 * @property KnxPlanDevice $resource
 */
class FieldPlanDeviceResource extends KnxResource
{
    public function toArray(Request $request): array
    {
        $device = $this->resource;

        return [
            'provisionalId' => $device->provisional_id,
            'type' => $device->type,
            'nx' => $device->nx,
            'ny' => $device->ny,
            'rotationDeg' => $device->rotation_deg,
            'label' => $device->label,
            'source' => $device->source ?? 'ai',
            'status' => $device->status,
        ];
    }
}

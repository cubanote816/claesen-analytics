<?php

declare(strict_types=1);

namespace Modules\Knx\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Knx\Models\Concerns\BelongsToKnxTenant;

/**
 * The revision of one plan page's device set (KNX-68, S5): bumped by every office or field
 * write so a stale office PUT can be refused. One row per (document, page).
 */
class KnxPlanDeviceSet extends Model
{
    use BelongsToKnxTenant;

    protected $table = 'knx_plan_device_sets';

    protected $fillable = [
        'organization_id',
        'project_id',
        'document_id',
        'page',
        'revision',
    ];

    protected function casts(): array
    {
        return [
            'page' => 'integer',
            'revision' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(KnxDocument::class, 'document_id');
    }
}

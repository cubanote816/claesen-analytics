<?php

declare(strict_types=1);

namespace Modules\Knx\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Knx\Models\Concerns\BelongsToKnxTenant;

/**
 * A KNX device of one plan page (KNX-48, plano IA v2): BORD, pushbutton or detector, with
 * its review status. Geometry is in page fractions and `symbol_id` points to the original
 * symbol of the PDF; the server never reads the PDF.
 */
class KnxPlanDevice extends Model
{
    use BelongsToKnxTenant;

    public const TYPES = ['bord', 'pushbutton', 'detector_180', 'detector_360', 'other_knx'];

    public const STATUSES = ['proposed', 'confirmed', 'rejected'];

    /** Where a device came from (KNX-68, S1). Old rows read as `ai` through the column default. */
    public const SOURCES = ['ai', 'template', 'manual', 'field'];

    protected $table = 'knx_plan_devices';

    protected $fillable = [
        'organization_id',
        'project_id',
        'document_id',
        'page',
        'document_revision',
        'provisional_id',
        'type',
        'nx',
        'ny',
        'bbox',
        'rotation_deg',
        'symbol_id',
        'label',
        'status',
        'source',
        'client_id',
        'rejected_in_field',
        'restored_in_field',
        'doubts',
        'analysis_id',
        'updated_by_employee_id',
    ];

    protected function casts(): array
    {
        return [
            'page' => 'integer',
            'nx' => 'float',
            'ny' => 'float',
            'bbox' => 'array',
            'rotation_deg' => 'float',
            'doubts' => 'array',
            'rejected_in_field' => 'boolean',
            'restored_in_field' => 'boolean',
        ];
    }

    /**
     * What the field may see and act on (KNX-68 L18): every `confirmed` device whatever its source,
     * the `field`-origin `proposed` ones, and every device REJECTED IN THE FIELD (`rejected_in_field`,
     * any source) so the technician can restore it, and every device RESTORED IN THE FIELD
     * (`restored_in_field`, any source, L32) until the office decides on it. Office proposals the field
     * never touched and office-rejected devices stay out.
     *
     * @param  Builder<KnxPlanDevice>  $query
     */
    public function scopeVisibleToField(Builder $query): void
    {
        $query->where(fn (Builder $visible) => $visible
            ->where('status', 'confirmed')
            ->orWhere(fn (Builder $own) => $own
                ->where('source', 'field')
                ->where('status', 'proposed'))
            ->orWhere(fn (Builder $rejected) => $rejected
                ->where('status', 'rejected')
                ->where('rejected_in_field', true))
            ->orWhere(fn (Builder $restored) => $restored
                ->where('status', 'proposed')
                ->where('restored_in_field', true)));
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(KnxDocument::class, 'document_id');
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(KnxPlanAnalysis::class, 'analysis_id');
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

/**
 * CLA-612 (OPP-022) — append-only marker: the works and design connector fetched
 * this notice, so the company that won it is a potential client rather than a
 * competitor.
 *
 * It exists because "which awards are works awards" cannot be derived from the
 * stored data. Measured on dev's 299 award notices: a literal `TedWorksScope`
 * match finds 33 (TED matches whole CPV subtrees, so what is stored are the
 * children) and a prefix rule finds 110 of which 30 also belong to the lighting
 * scope. The connector knows; the data does not. So the connector records it.
 *
 * A notice claimed by both scopes gets a row here and keeps its lighting
 * meaning too. That is correct rather than a conflict: a works contract that
 * also touches lighting is legitimately both.
 */
class WorksAward extends Model
{
    use GuardsAppendOnlyRecords;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_works_awards';

    protected $fillable = [
        'opportunity_notice_id',
        'observed_at',
    ];

    protected $casts = [
        'observed_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<OpportunityNotice, $this>
     */
    public function notice(): BelongsTo
    {
        return $this->belongsTo(OpportunityNotice::class, 'opportunity_notice_id');
    }
}

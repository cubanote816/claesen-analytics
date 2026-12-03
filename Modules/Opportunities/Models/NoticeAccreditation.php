<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

/**
 * CLA-750 (S3) — one erkenning a BOSA publication requires: a category code
 * (e.g. P1, D18) and the minimum class (1-8).
 *
 * Append-only like WorksAward, the precedent for a connector-written side
 * table: a notice revision is immutable, so what it required never changes;
 * a different requirement is a new notice, not an edit of this row. The
 * connector only ever firstOrCreate()s, so the guard costs nothing and stops
 * a later writer from silently rewriting history.
 */
class NoticeAccreditation extends Model
{
    use GuardsAppendOnlyRecords;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_notice_accreditations';

    protected $fillable = [
        'opportunity_notice_id',
        'category',
        'class',
        'observed_at',
    ];

    protected $casts = [
        'class' => 'integer',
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

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

/**
 * CLA-753 T1a — one TED publication number a BOSA notice's detail names.
 * Append-only like NoticeAccreditation: the connector only firstOrCreate()s.
 */
class NoticeTedReference extends Model
{
    use GuardsAppendOnlyRecords;

    public const UPDATED_AT = null;

    /** TED publication numbers look like "381782-2026". */
    public const PATTERN = '/^[0-9]{1,8}-[0-9]{4}$/';

    protected $table = 'opportunities_notice_ted_references';

    protected $fillable = [
        'opportunity_notice_id',
        'publication_number',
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

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Opportunities\Enums\DigestDeliveryStatus;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

/**
 * One row per digest send attempt (success or failure). A retry after a
 * failure creates a new row -- never edits the failed one. No unique
 * constraint on (digest_recipient_id, period_key): idempotency is an
 * application-level check (see Console\Commands\SendWeeklyPipelineDigestCommand),
 * precisely so this history stays intact across retries.
 */
class OpportunityDigestDelivery extends Model
{
    use GuardsAppendOnlyRecords;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_digest_deliveries';

    protected $fillable = [
        'digest_recipient_id',
        'period_key',
        'status',
        'opportunity_ids',
        'error_message',
        'attempted_at',
    ];

    protected function casts(): array
    {
        return [
            'period_key' => 'date',
            'status' => DigestDeliveryStatus::class,
            'opportunity_ids' => 'array',
            'attempted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(DigestRecipient::class, 'digest_recipient_id');
    }
}

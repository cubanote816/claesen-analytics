<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Opportunities\Database\Factories\OpportunityLotRevisionFactory;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

class OpportunityLotRevision extends Model
{
    use GuardsAppendOnlyRecords;
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_lot_revisions';

    protected $fillable = [
        'opportunity_id',
        'opportunity_lot_id',
        'opportunity_notice_id',
        'title',
        'description',
        'normalized_status',
        'source_status',
        'value_amount',
        'value_currency',
    ];

    protected function casts(): array
    {
        return [
            'normalized_status' => OpportunityStatus::class,
            'value_amount' => 'decimal:4',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): OpportunityLotRevisionFactory
    {
        return OpportunityLotRevisionFactory::new();
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(OpportunityLot::class, 'opportunity_lot_id');
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(OpportunityNotice::class, 'opportunity_notice_id');
    }
}

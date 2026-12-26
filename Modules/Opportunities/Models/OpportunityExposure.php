<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Opportunities\Database\Factories\OpportunityExposureFactory;
use Modules\Opportunities\Enums\ExposureContextType;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

class OpportunityExposure extends Model
{
    use GuardsAppendOnlyRecords;
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_exposures';

    protected $fillable = [
        'opportunity_id',
        'opportunity_notice_id',
        'opportunity_lot_id',
        'context_type',
        'context_key',
        'ranking_position',
        'exposed_at',
    ];

    protected function casts(): array
    {
        return [
            'context_type' => ExposureContextType::class,
            'ranking_position' => 'integer',
            'exposed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): OpportunityExposureFactory
    {
        return OpportunityExposureFactory::new();
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(OpportunityNotice::class, 'opportunity_notice_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(OpportunityLot::class, 'opportunity_lot_id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(Feedback::class, 'opportunity_exposure_id');
    }
}

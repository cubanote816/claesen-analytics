<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Opportunities\Database\Factories\OpportunityLotFactory;
use Modules\Opportunities\Models\Concerns\GuardsImmutableIdentity;

class OpportunityLot extends Model
{
    use GuardsImmutableIdentity;
    use HasFactory;

    protected $table = 'opportunities_lots';

    protected $fillable = [
        'opportunity_id',
        'opportunity_source_id',
        'external_lot_id',
        'first_observed_at',
        'last_observed_at',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'first_observed_at' => 'immutable_datetime',
            'last_observed_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
        ];
    }

    protected function immutableIdentityColumns(): array
    {
        return ['opportunity_id', 'opportunity_source_id', 'external_lot_id'];
    }

    protected static function newFactory(): OpportunityLotFactory
    {
        return OpportunityLotFactory::new();
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(OpportunitySource::class, 'opportunity_source_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(OpportunityLotRevision::class, 'opportunity_lot_id');
    }
}

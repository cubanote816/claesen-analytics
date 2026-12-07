<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Opportunities\Database\Factories\BuyerFactory;
use Modules\Opportunities\Models\Concerns\GuardsImmutableIdentity;

class Buyer extends Model
{
    use GuardsImmutableIdentity;
    use HasFactory;

    protected $table = 'opportunities_buyers';

    protected $fillable = [
        'opportunity_source_id',
        'external_buyer_id',
        'display_name',
        'evidence_locator',
        'evidence_sha256',
        'observed_at',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'observed_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
        ];
    }

    protected function immutableIdentityColumns(): array
    {
        return ['opportunity_source_id', 'external_buyer_id'];
    }

    protected static function newFactory(): BuyerFactory
    {
        return BuyerFactory::new();
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(OpportunitySource::class, 'opportunity_source_id');
    }

    public function notices(): HasMany
    {
        return $this->hasMany(OpportunityNotice::class, 'buyer_id');
    }
}

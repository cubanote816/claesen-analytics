<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Opportunities\Database\Factories\OpportunitySourceFactory;
use Modules\Opportunities\Models\Concerns\GuardsImmutableIdentity;

class OpportunitySource extends Model
{
    use GuardsImmutableIdentity;
    use HasFactory;

    protected $table = 'opportunities_sources';

    protected $fillable = [
        'namespace',
        'name',
        'is_enabled',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }

    protected function immutableIdentityColumns(): array
    {
        return ['namespace'];
    }

    protected static function newFactory(): OpportunitySourceFactory
    {
        return OpportunitySourceFactory::new();
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'opportunity_source_id');
    }

    public function buyers(): HasMany
    {
        return $this->hasMany(Buyer::class, 'opportunity_source_id');
    }
}

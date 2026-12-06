<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\User;
use Modules\Opportunities\Database\Factories\CommercialPreferenceFactory;
use Modules\Opportunities\Enums\CommercialPreferenceDimension;
use Modules\Opportunities\Enums\CommercialPreferenceDisposition;
use Modules\Opportunities\Enums\CommercialPreferenceScope;
use Modules\Opportunities\Enums\CommercialPreferenceValueType;

class CommercialPreference extends Model
{
    use HasFactory;

    protected $table = 'opportunities_commercial_preferences';

    protected $fillable = [
        'scope',
        'opportunity_source_id',
        'dimension',
        'value_type',
        'declared_value',
        'disposition',
        'is_active',
        'archived_at',
        'created_by_user_id',
        'created_by_user_id_snapshot',
        'updated_by_user_id',
        'updated_by_user_id_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'scope' => CommercialPreferenceScope::class,
            'dimension' => CommercialPreferenceDimension::class,
            'value_type' => CommercialPreferenceValueType::class,
            'disposition' => CommercialPreferenceDisposition::class,
            'is_active' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): CommercialPreferenceFactory
    {
        return CommercialPreferenceFactory::new();
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(OpportunitySource::class, 'opportunity_source_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}

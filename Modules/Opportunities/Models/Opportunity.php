<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Opportunities\Database\Factories\OpportunityFactory;
use Modules\Opportunities\Models\Concerns\GuardsImmutableIdentity;

class Opportunity extends Model
{
    use GuardsImmutableIdentity;
    use HasFactory;

    protected $table = 'opportunities_opportunities';

    protected $fillable = [
        'opportunity_source_id',
        'external_process_id',
        'ocid',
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
        return ['opportunity_source_id', 'external_process_id', 'ocid'];
    }

    protected static function newFactory(): OpportunityFactory
    {
        return OpportunityFactory::new();
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(OpportunitySource::class, 'opportunity_source_id');
    }

    public function notices(): HasMany
    {
        return $this->hasMany(OpportunityNotice::class);
    }

    public function lots(): HasMany
    {
        return $this->hasMany(OpportunityLot::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(Feedback::class);
    }

    public function pursuitDecisions(): HasMany
    {
        return $this->hasMany(PursuitDecision::class);
    }

    public function commercialOutcomes(): HasMany
    {
        return $this->hasMany(CommercialOutcome::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(OpportunityEvaluation::class);
    }

    public function costAssessments(): HasMany
    {
        return $this->hasMany(CostAssessment::class);
    }

    public function latestNotice(): HasOne
    {
        return $this->hasOne(OpportunityNotice::class)->latestOfMany('observed_at');
    }

    public function latestEvaluation(): HasOne
    {
        return $this->hasOne(OpportunityEvaluation::class)->latestOfMany('evaluated_at');
    }
}

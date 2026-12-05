<?php

declare(strict_types=1);

namespace Modules\Prospects\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Prospects\Database\Factories\WorksLeadFactory;

/**
 * CLA-612 (OPP-022) — a company that has just won a works or design contract,
 * and is therefore someone to call about lighting and its associated
 * electrical installation.
 *
 * Not a Prospect, and that is the whole point: see the migration and CLA-612
 * for why `Campaign::resolveAudience()` makes living in `prospects_prospects`
 * unsafe.
 *
 * `company_key` is the identity. It is stable across sightings; the display
 * name is whatever the latest award published.
 */
class WorksLead extends Model
{
    use HasFactory;

    protected $table = 'prospects_works_leads';

    protected $fillable = [
        'company_key',
        'company_name',
        'company_identifier',
        'country_code',
        'first_seen_at',
        'last_seen_at',
    ];

    protected $casts = [
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    protected static function newFactory(): Factory
    {
        return WorksLeadFactory::new();
    }

    /**
     * The grouped history: what this company won, and therefore why it is worth
     * a call.
     *
     * @return HasMany<WorksLeadProject, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(WorksLeadProject::class, 'works_lead_id');
    }

    /**
     * CLA-615 (OPP-025) — the promotion into the CRM, if it happened.
     *
     * @return HasOne<WorksLeadPromotion, $this>
     */
    public function promotion(): HasOne
    {
        return $this->hasOne(WorksLeadPromotion::class, 'works_lead_id');
    }
}

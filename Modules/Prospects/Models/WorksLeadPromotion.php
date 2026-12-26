<?php

declare(strict_types=1);

namespace Modules\Prospects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\User;

/**
 * CLA-615 (OPP-025) — the record of promoting one works lead into the CRM.
 *
 * Append-only by convention: it exists to answer "where did this email come
 * from, when was it read, and who decided to keep it", and evidence that can be
 * edited is not evidence.
 *
 * One lead promotes once; the unique index on `works_lead_id` enforces that, not
 * this class.
 */
class WorksLeadPromotion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'prospects_works_lead_promotions';

    protected $fillable = [
        'works_lead_id',
        'prospect_id',
        'publication_number',
        'xml_observed_at',
        'promoted_by_user_id',
        'promoted_at',
    ];

    protected $casts = [
        'xml_observed_at' => 'datetime',
        'promoted_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<WorksLead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(WorksLead::class, 'works_lead_id');
    }

    /**
     * @return BelongsTo<Prospect, $this>
     */
    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class, 'prospect_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function promotedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'promoted_by_user_id');
    }
}

<?php

declare(strict_types=1);

namespace Modules\Prospects\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Opportunities\Support\TedNoticeUrl;
use Modules\Prospects\Database\Factories\WorksLeadProjectFactory;

/**
 * CLA-612 (OPP-022) — one contract a lead has won.
 *
 * A snapshot of what justifies the phone call (contract, buyer, value, date,
 * CPV). Deliberately not a foreign key to `opportunities_notices`: that
 * module's `MigrationOwnershipTest` rolls its migrations back and forwards, and
 * a table here holding a FK to it would break that drop.
 *
 * `publication_number` is unique: one award was won by one company.
 */
class WorksLeadProject extends Model
{
    use HasFactory;

    protected $table = 'prospects_works_lead_projects';

    protected $fillable = [
        'works_lead_id',
        'publication_number',
        'title',
        'buyer_name',
        'value_amount',
        'value_currency',
        'published_at',
        'cpv_codes',
        'observed_at',
    ];

    protected $casts = [
        'cpv_codes' => 'array',
        'value_amount' => 'decimal:4',
        'published_at' => 'datetime',
        'observed_at' => 'datetime',
    ];

    protected static function newFactory(): Factory
    {
        return WorksLeadProjectFactory::new();
    }

    /**
     * @return BelongsTo<WorksLead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(WorksLead::class, 'works_lead_id');
    }

    /**
     * CLA-618 (OPP-027) — where this contract came from.
     *
     * On the model rather than in each screen: the origin belongs to the record,
     * and both the table row and the detail view need the same URL. Null only if
     * a publication number were ever missing, which the schema forbids.
     */
    public function noticeUrl(): ?string
    {
        return blank($this->publication_number)
            ? null
            : TedNoticeUrl::detail((string) $this->publication_number);
    }
}

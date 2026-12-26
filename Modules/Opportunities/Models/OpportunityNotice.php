<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Opportunities\Database\Factories\OpportunityNoticeFactory;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

class OpportunityNotice extends Model
{
    use GuardsAppendOnlyRecords;
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_notices';

    protected $fillable = [
        'opportunity_id',
        'opportunity_source_id',
        'buyer_id',
        'external_notice_id',
        'external_revision_id',
        'ocid',
        'title',
        'description',
        'normalized_status',
        'source_status',
        'value_amount',
        'value_currency',
        'winner_name',
        'winner_identifier',
        'country_code',
        'cpv_codes',
        'submission_deadline_at',
        'published_at',
        'revised_at',
        'observed_at',
        'evidence_locator',
        'evidence_sha256',
    ];

    protected function casts(): array
    {
        return [
            'normalized_status' => OpportunityStatus::class,
            'value_amount' => 'decimal:4',
            'cpv_codes' => 'array',
            'submission_deadline_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'revised_at' => 'immutable_datetime',
            'observed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): OpportunityNoticeFactory
    {
        return OpportunityNoticeFactory::new();
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(OpportunitySource::class, 'opportunity_source_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function lotRevisions(): HasMany
    {
        return $this->hasMany(OpportunityLotRevision::class, 'opportunity_notice_id');
    }

    /**
     * CLA-750 — the erkenning this notice requires (BOSA `dossier.accreditations`).
     *
     * @return HasMany<NoticeAccreditation, $this>
     */
    public function accreditations(): HasMany
    {
        return $this->hasMany(NoticeAccreditation::class, 'opportunity_notice_id');
    }

    /**
     * CLA-753 T1a — the TED publication numbers the BOSA detail names. No
     * row means "only on BOSA" by BOSA's own account.
     *
     * @return HasMany<NoticeTedReference, $this>
     */
    public function tedReferences(): HasMany
    {
        return $this->hasMany(NoticeTedReference::class, 'opportunity_notice_id');
    }
}

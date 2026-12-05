<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

/**
 * Append-only record of the structured tendering terms parsed from one
 * notice's eForms XML (CLA-565). Terms live here rather than on
 * opportunities_notices because that table is append-only and this is a
 * second pass with its own HTTP fetch, so it cannot write back onto the
 * notice row.
 *
 * Lot-level repetition is flattened to distinct values; lot_count keeps
 * that flattening auditable.
 */
class NoticeTerms extends Model
{
    use GuardsAppendOnlyRecords;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_notice_terms';

    protected $fillable = [
        'opportunity_notice_id',
        'procedure_code',
        'notice_language',
        'submission_languages',
        'tender_guarantee_required',
        'award_criteria',
        'tenderer_requirements',
        'document_references',
        'lot_count',
        'source_sha256',
        'parsed_at',
    ];

    protected function casts(): array
    {
        return [
            'submission_languages' => 'array',
            'tender_guarantee_required' => 'boolean',
            'award_criteria' => 'array',
            'tenderer_requirements' => 'array',
            'document_references' => 'array',
            'parsed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(OpportunityNotice::class, 'opportunity_notice_id');
    }
}

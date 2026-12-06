<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

/**
 * Append-only record of one evidence-extraction attempt against a notice.
 * A succeeded row with the same (extractor, extractor_version, input_hash)
 * is the semantic cache — see the generated cache_key column.
 */
class NoticeExtraction extends Model
{
    use GuardsAppendOnlyRecords;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_notice_extractions';

    protected $fillable = [
        'opportunity_notice_id',
        'extractor',
        'extractor_version',
        'input_hash',
        'status',
        'claims',
        'dropped_claims_count',
        'model_identifier',
        'response_sha256',
        'error_summary',
        'extracted_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ExtractionStatus::class,
            'claims' => 'array',
            'extracted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(OpportunityNotice::class, 'opportunity_notice_id');
    }
}

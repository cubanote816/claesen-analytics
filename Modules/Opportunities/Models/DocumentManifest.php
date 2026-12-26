<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Opportunities\Enums\DocumentManifestStatus;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

/**
 * Append-only record of which procurement documents a tender publishes
 * (CLA-567). Stores the manifest only -- names, categories, folder paths
 * and download URLs -- never the file bytes.
 *
 * Lives in its own table for the same reason NoticeTerms does: this is a
 * second pass with its own HTTP fetch, and opportunities_notices is
 * append-only, so it cannot write back onto the notice row.
 */
class DocumentManifest extends Model
{
    use GuardsAppendOnlyRecords;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_document_manifests';

    protected $fillable = [
        'opportunity_notice_id',
        'portal',
        'source_url',
        'bulk_download_url',
        'status',
        'documents',
        'document_count',
        'source_sha256',
        'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => DocumentManifestStatus::class,
            'documents' => 'array',
            'fetched_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(OpportunityNotice::class, 'opportunity_notice_id');
    }
}

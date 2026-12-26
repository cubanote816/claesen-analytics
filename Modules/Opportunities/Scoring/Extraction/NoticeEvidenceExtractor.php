<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Extraction;

use Modules\Opportunities\Models\NoticeExtraction;
use Modules\Opportunities\Models\OpportunityNotice;

/**
 * Extracts categorical, evidenced claims from a notice's text and persists
 * the attempt append-only. A succeeded extraction with the same input is
 * reused (semantic cache) instead of calling the model again.
 */
interface NoticeEvidenceExtractor
{
    public function extract(OpportunityNotice $notice): NoticeExtraction;
}

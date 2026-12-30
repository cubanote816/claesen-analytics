<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

/** CLA-912 — what storing the groups A–G would write (dry run) or wrote (apply). */
final class SportsStoreResult
{
    /**
     * @param  int  $considered  complexes of the classification in scope (not deleted)
     * @param  int  $skippedManual  left alone because someone decided by hand
     * @param  int  $unchanged  already store exactly this group and reason
     * @param  int  $planned  differ from what is stored: written by `--apply`, only counted by the dry run
     * @param  int  $written  rows really updated (0 in a dry run)
     * @param  int  $toReview  complexes (not decided by hand) that carry a review reason after this run
     * @param  array<string, int>  $plannedByGroup  planned writes per group A–G (every group present)
     */
    public function __construct(
        public readonly bool $applied,
        public readonly int $considered,
        public readonly int $skippedManual,
        public readonly int $unchanged,
        public readonly int $planned,
        public readonly int $written,
        public readonly int $toReview,
        public readonly array $plannedByGroup,
    ) {}
}

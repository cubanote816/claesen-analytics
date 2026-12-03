<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

/**
 * Immutable result of one BuyerIntelligence::summarize() call. Cross-source
 * buyer deduplication is out of scope (CLA-422) -- this summary reflects
 * exactly one Buyer row as currently identified (one per OpportunitySource).
 */
final class BuyerIntelligenceSummary
{
    /**
     * @param  array<string, int>  $topCpvCodes  CPV code => frequency, descending
     * @param  array<string, string>  $typicalValueByCurrency  ISO currency => median as a decimal string
     * @param  array<string, int>  $sourceStatusBreakdown  raw source_status => count
     */
    public function __construct(
        public readonly int $noticeCount,
        public readonly array $topCpvCodes,
        public readonly array $typicalValueByCurrency,
        public readonly array $sourceStatusBreakdown,
    ) {}
}

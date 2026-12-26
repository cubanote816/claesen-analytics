<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

/**
 * Immutable result of one CompetitorIntelligence::summarize() call. No
 * cross-source competitor identity -- this summary reflects exactly the
 * notices sharing one raw winner_name string (CLA-423), never a
 * deduplicated/canonical competitor.
 */
final class CompetitorIntelligenceSummary
{
    /**
     * @param  array<string, int>  $topCpvCodes  CPV code => frequency, descending
     * @param  array<string, string>  $typicalValueByCurrency  ISO currency => median as a decimal string
     */
    public function __construct(
        public readonly int $winCount,
        public readonly array $topCpvCodes,
        public readonly array $typicalValueByCurrency,
    ) {}
}

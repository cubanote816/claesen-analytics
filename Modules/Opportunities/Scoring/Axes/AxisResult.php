<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Axes;

/**
 * One axis's contribution to the score. `known = false` means this axis is
 * excluded from both the numerator and the denominator of the weighted sum
 * — never treated as zero. `basis` records every component that fed
 * `points`; `flags` are review flags merged into the evaluation's global
 * flags list.
 */
final class AxisResult
{
    /**
     * @param  list<array{code: string, evidence: ?string}>  $basis
     * @param  list<array{code: string, params: array, evidence: ?string}>  $flags
     */
    public function __construct(
        public readonly ?int $points,
        public readonly bool $known,
        public readonly array $basis = [],
        public readonly array $flags = [],
    ) {}

    public static function unknown(): self
    {
        return new self(null, false);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Rules;

/**
 * One rule's verdict against one evaluation input. `result` is one of
 * pass|fail|flag|unknown. A `fail` requires `evidence`. A `flag` carries a
 * `flagCode` merged into the evaluation's global flags list.
 */
final class HardFilterOutcome
{
    public function __construct(
        public readonly string $rule,
        public readonly string $result,
        public readonly ?string $evidence = null,
        public readonly ?string $flagCode = null,
        public readonly array $flagParams = [],
    ) {}

    public static function pass(string $rule): self
    {
        return new self($rule, 'pass');
    }

    public static function unknown(string $rule, ?string $evidence = null): self
    {
        return new self($rule, 'unknown', evidence: $evidence);
    }

    public static function fail(string $rule, string $evidence): self
    {
        return new self($rule, 'fail', evidence: $evidence);
    }

    public static function flag(string $rule, string $flagCode, ?string $evidence = null, array $flagParams = []): self
    {
        return new self($rule, 'flag', evidence: $evidence, flagCode: $flagCode, flagParams: $flagParams);
    }
}

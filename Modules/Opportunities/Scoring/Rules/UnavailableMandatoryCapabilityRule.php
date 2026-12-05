<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Rules;

use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Scoring\EvaluationInput;
use Modules\Opportunities\Scoring\Extraction\RequirementKeyMap;

/**
 * Eliminates only a requirement that maps to a registry capability whose
 * verification_status is NOT_AVAILABLE. UNKNOWN/PARTIALLY_VERIFIED matches
 * and unmapped requirement text only raise a review flag — uncertainty is
 * never treated as non-compliance. No successful extraction means the rule
 * cannot be evaluated at all.
 */
final class UnavailableMandatoryCapabilityRule implements HardFilterRule
{
    private const RULE = 'unavailable_mandatory_capability';

    public function evaluate(EvaluationInput $input): array
    {
        if ($input->extraction === null || $input->extraction->status !== ExtractionStatus::Succeeded) {
            return [HardFilterOutcome::unknown(self::RULE, 'no successful evidence extraction available')];
        }

        $requirements = $input->extraction->claims['mandatory_requirements'] ?? [];

        if ($requirements === []) {
            return [HardFilterOutcome::pass(self::RULE)];
        }

        $outcomes = [];

        foreach ($requirements as $requirement) {
            $text = $requirement['requirement'] ?? '';
            $evidence = $requirement['evidence'] ?? $text;
            $capabilityKey = RequirementKeyMap::resolve($text);

            if ($capabilityKey === null) {
                $outcomes[] = HardFilterOutcome::flag(
                    self::RULE,
                    'unrecognized_requirement',
                    $evidence,
                    ['requirement' => $text]
                );

                continue;
            }

            $status = $input->capabilityStatuses[$capabilityKey] ?? null;

            if ($status === 'NOT_AVAILABLE') {
                $outcomes[] = HardFilterOutcome::fail(
                    self::RULE,
                    "requirement '{$text}' maps to capability '{$capabilityKey}', which is NOT_AVAILABLE (evidence: {$evidence})"
                );

                continue;
            }

            if ($status === null || in_array($status, ['UNKNOWN', 'PARTIALLY_VERIFIED'], true)) {
                $outcomes[] = HardFilterOutcome::flag(
                    self::RULE,
                    'verify_capability_before_bid',
                    $evidence,
                    ['capability_key' => $capabilityKey, 'status' => $status]
                );

                continue;
            }

            $outcomes[] = HardFilterOutcome::pass(self::RULE);
        }

        return $outcomes;
    }
}

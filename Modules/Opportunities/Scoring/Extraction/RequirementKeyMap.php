<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Extraction;

/**
 * Closed, multilingual synonym table mapping a free-text extracted
 * requirement to one of the UNKNOWN capability-registry keys from
 * OpportunityCapabilityRegistrySeeder (CLA-411). Anything unmapped stays
 * unmapped — a review flag in the evaluator, never elimination and never a
 * guessed mapping.
 */
final class RequirementKeyMap
{
    private const SYNONYMS = [
        'vca_certification' => ['vca', 'vca*', 'vca**'],
        'financial_capacity' => ['omzet', "chiffre d'affaires", 'chiffre daffaires', 'umsatz', 'turnover', 'annual turnover'],
        'comparable_references_count' => ['referenties', 'références', 'references', 'referenzen', 'reference list'],
        'insurance_policies' => ['verzekering', 'assurance', 'versicherung', 'insurance', 'insurance policy'],
    ];

    public static function resolve(string $requirementText): ?string
    {
        $normalized = mb_strtolower(trim($requirementText));

        foreach (self::SYNONYMS as $capabilityKey => $synonyms) {
            foreach ($synonyms as $synonym) {
                if (str_contains($normalized, $synonym)) {
                    return $capabilityKey;
                }
            }
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Extraction;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Verifies every claim's evidence quote against the source text before it is
 * trusted. A claim whose evidence is not a verbatim (case-insensitive,
 * whitespace-collapsed) substring of the notice text is dropped and counted
 * — never silently kept. This is what makes a fabricated quote detectable.
 */
final class ClaimsValidator
{
    /**
     * @param  array<string, mixed>  $rawClaims
     * @return array{claims: array<string, mixed>, dropped_count: int}
     */
    public static function validate(array $rawClaims, string $sourceText): array
    {
        $haystack = self::normalize($sourceText);
        $dropped = 0;

        $siteType = self::validateSiteType($rawClaims['site_type'] ?? null, $haystack, $dropped);
        $brands = self::validateEvidencedList($rawClaims['brands'] ?? [], 'brand', $haystack, $dropped);
        $requirements = self::validateEvidencedList($rawClaims['mandatory_requirements'] ?? [], 'requirement', $haystack, $dropped);
        $services = self::validateEvidencedList($rawClaims['services'] ?? [], 'capability_key', $haystack, $dropped);
        $executionCountry = self::validateCountry($rawClaims['execution_country'] ?? null, $haystack, $dropped);
        $submissionDeadline = self::validateDeadline($rawClaims['submission_deadline'] ?? null, $haystack, $dropped);

        return [
            'claims' => [
                'site_type' => $siteType,
                'brands' => $brands,
                'mandatory_requirements' => $requirements,
                'services' => $services,
                'execution_country' => $executionCountry,
                'submission_deadline' => $submissionDeadline,
            ],
            'dropped_count' => $dropped,
        ];
    }

    private static function normalize(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', $text) ?? $text);
    }

    private static function hasEvidence(mixed $evidence, string $haystack): bool
    {
        if (! is_string($evidence) || trim($evidence) === '') {
            return false;
        }

        return str_contains($haystack, self::normalize($evidence));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private static function validateEvidencedList(array $items, string $valueKey, string $haystack, int &$dropped): array
    {
        $kept = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item[$valueKey])) {
                $dropped++;

                continue;
            }

            if (! self::hasEvidence($item['evidence'] ?? null, $haystack)) {
                $dropped++;

                continue;
            }

            $kept[] = [$valueKey => $item[$valueKey], 'evidence' => $item['evidence']];
        }

        return $kept;
    }

    /**
     * @return array{value: string, evidence: ?string}
     */
    private static function validateSiteType(mixed $siteType, string $haystack, int &$dropped): array
    {
        $value = is_array($siteType) ? ($siteType['value'] ?? null) : null;
        $evidence = is_array($siteType) ? ($siteType['evidence'] ?? null) : null;

        if (! in_array($value, ClaimsSchema::SITE_TYPES, true)) {
            $dropped++;

            return ['value' => 'unknown', 'evidence' => null];
        }

        if ($value !== 'unknown' && ! self::hasEvidence($evidence, $haystack)) {
            $dropped++;

            return ['value' => 'unknown', 'evidence' => null];
        }

        return ['value' => $value, 'evidence' => $value === 'unknown' ? null : $evidence];
    }

    /**
     * @return array{value: ?string, evidence: ?string}
     */
    private static function validateCountry(mixed $country, string $haystack, int &$dropped): array
    {
        $value = is_array($country) ? ($country['value'] ?? null) : null;
        $evidence = is_array($country) ? ($country['evidence'] ?? null) : null;

        if ($value === null) {
            return ['value' => null, 'evidence' => null];
        }

        if (! is_string($value) || preg_match('/^[A-Z]{2}$/', $value) !== 1 || ! self::hasEvidence($evidence, $haystack)) {
            $dropped++;

            return ['value' => null, 'evidence' => null];
        }

        return ['value' => $value, 'evidence' => $evidence];
    }

    /**
     * @return array{value: ?string, evidence: ?string}
     */
    private static function validateDeadline(mixed $deadline, string $haystack, int &$dropped): array
    {
        $value = is_array($deadline) ? ($deadline['value'] ?? null) : null;
        $evidence = is_array($deadline) ? ($deadline['evidence'] ?? null) : null;

        if ($value === null) {
            return ['value' => null, 'evidence' => null];
        }

        if (! is_string($value) || ! self::isParsableDate($value) || ! self::hasEvidence($evidence, $haystack)) {
            $dropped++;

            return ['value' => null, 'evidence' => null];
        }

        return ['value' => $value, 'evidence' => $evidence];
    }

    private static function isParsableDate(string $value): bool
    {
        try {
            CarbonImmutable::parse($value);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}

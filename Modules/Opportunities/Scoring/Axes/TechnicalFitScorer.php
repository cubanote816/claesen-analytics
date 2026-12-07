<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Axes;

use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Scoring\EvaluationInput;
use Modules\Opportunities\Support\TedCpvScope;

/**
 * Three independently-known components summed into one axis (capped at
 * 100): CPV match against the shared scope, verified-capability match from
 * extracted services, and a declared "preferred segment" preference signal
 * (sports facility + a listed brand) — never a margin. `preferred_category`
 * from CommercialPreference is intentionally not scored here: notices carry
 * no internal category code yet (see design.md), so there is nothing
 * concrete to match against in v1.
 */
final class TechnicalFitScorer implements AxisScorer
{
    private const PREFERRED_BRANDS = ['musco', 'philips', 'signify'];

    public function score(EvaluationInput $input): AxisResult
    {
        $basis = [];
        $flags = [];
        $points = 0;
        $anyKnown = false;

        $cpvPoints = $this->scoreCpvInScope($input, $basis);
        if ($cpvPoints !== null) {
            $anyKnown = true;
            $points += $cpvPoints;
        }

        $capabilityPoints = $this->scoreVerifiedCapabilityMatch($input, $basis, $flags);
        if ($capabilityPoints !== null) {
            $anyKnown = true;
            $points += $capabilityPoints;
        }

        $segmentPoints = $this->scorePreferredSegment($input, $basis);
        if ($segmentPoints !== null) {
            $anyKnown = true;
            $points += $segmentPoints;
        }

        if (! $anyKnown) {
            return AxisResult::unknown();
        }

        return new AxisResult(min(100, $points), true, $basis, $flags);
    }

    private function scoreCpvInScope(EvaluationInput $input, array &$basis): ?int
    {
        $codes = $input->notice->cpv_codes;

        if ($codes === null || $codes === []) {
            return null;
        }

        // CLA-747: the tier depends on WHICH scope codes the notice carries,
        // never on their order: TED, Germany and NRW concatenate CPVs per lot,
        // so the first code is not reliably the main one.
        $normalized = array_map(static fn (string $code): string => TedCpvScope::normalize($code), $codes);

        $tier = match (true) {
            array_intersect($normalized, TedCpvScope::CORE) !== [] => 'core',
            array_intersect($normalized, TedCpvScope::ADJACENT) !== [] => 'adjacent',
            default => 'none',
        };

        $full = $input->technicalFitRubric['cpv_in_scope'];
        $points = match ($tier) {
            'core' => $full,
            'adjacent' => intdiv($full, 2),
            'none' => 0,
        };

        $basis[] = ['code' => 'cpv_in_scope', 'params' => ['in_scope' => $tier !== 'none', 'tier' => $tier, 'cpv_codes' => $codes], 'evidence' => null];

        return $points;
    }

    private function scoreVerifiedCapabilityMatch(EvaluationInput $input, array &$basis, array &$flags): ?int
    {
        if ($input->extraction === null || $input->extraction->status !== ExtractionStatus::Succeeded) {
            return null;
        }

        $services = $input->extraction->claims['services'] ?? [];

        if ($services === []) {
            return null;
        }

        $bestStatus = null;
        foreach ($services as $service) {
            $status = $input->capabilityStatuses[$service['capability_key'] ?? ''] ?? null;

            if ($status === 'VERIFIED') {
                $bestStatus = 'VERIFIED';

                break;
            }

            if ($status === 'PARTIALLY_VERIFIED') {
                $bestStatus = 'PARTIALLY_VERIFIED';
            }
        }

        $rubricPoints = $input->technicalFitRubric['verified_capability_match'];

        $points = match ($bestStatus) {
            'VERIFIED' => $rubricPoints,
            'PARTIALLY_VERIFIED' => (int) round($rubricPoints / 2),
            default => 0,
        };

        if ($bestStatus === null) {
            $flags[] = ['code' => 'unverified_capability_claim', 'params' => ['services' => $services], 'evidence' => null];
        }

        $basis[] = ['code' => 'verified_capability_match', 'params' => ['best_status' => $bestStatus], 'evidence' => null];

        return $points;
    }

    private function scorePreferredSegment(EvaluationInput $input, array &$basis): ?int
    {
        if ($input->extraction === null || $input->extraction->status !== ExtractionStatus::Succeeded) {
            return null;
        }

        $siteType = $input->extraction->claims['site_type']['value'] ?? null;

        if ($siteType === null || $siteType === 'unknown') {
            // We do not know the site type at all -- this component is
            // unknown, not a known non-match. Only a positively identified
            // site type can tell us whether the segment preference applies.
            return null;
        }

        $brands = $input->extraction->claims['brands'] ?? [];

        $hasPreferredBrand = false;
        foreach ($brands as $brand) {
            if (in_array(mb_strtolower($brand['brand'] ?? ''), self::PREFERRED_BRANDS, true)) {
                $hasPreferredBrand = true;

                break;
            }
        }

        $matches = $siteType === 'sports_facility' && $hasPreferredBrand;
        $points = $matches ? $input->technicalFitRubric['preferred_segment'] : 0;

        $basis[] = ['code' => 'preferred_segment', 'params' => ['site_type' => $siteType, 'preferred_brand' => $hasPreferredBrand], 'evidence' => null];

        return $points;
    }
}

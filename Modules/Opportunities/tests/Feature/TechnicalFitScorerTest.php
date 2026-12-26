<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Models\NoticeExtraction;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Scoring\Axes\TechnicalFitScorer;
use Modules\Opportunities\Scoring\EvaluationInput;
use Tests\TestCase;

/**
 * CLA-417 Work Unit 3 — technical fit sums three independently-known
 * components; the axis is unknown only when all three are unknown.
 */
class TechnicalFitScorerTest extends TestCase
{
    use RefreshDatabase;

    private const RUBRIC = ['cpv_in_scope' => 60, 'verified_capability_match' => 25, 'preferred_segment' => 15];

    private function input(array $overrides = []): EvaluationInput
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)
            ->create($overrides['notice'] ?? []);

        return new EvaluationInput(
            notice: $notice,
            opportunity: $opportunity,
            minMargin: ['amount' => '10000.00', 'currency' => 'EUR'],
            axisWeights: ['technical_fit' => 50, 'economic_attractiveness' => 30, 'temporal_viability' => 20],
            technicalFitRubric: self::RUBRIC,
            requiredCostCategories: ['execution', 'transport', 'lodging', 'per_diem'],
            minPreparationDays: 14,
            minEvidenceCoverage: 0.5,
            parametersSnapshot: [],
            excludedCountries: [],
            capabilityStatuses: $overrides['capabilityStatuses'] ?? [],
            costAssessment: null,
            latestFeedback: null,
            latestPursuitDecision: null,
            latestCommercialOutcome: null,
            extraction: $overrides['extraction'] ?? null,
            today: CarbonImmutable::now()->startOfDay(),
        );
    }

    private function succeededExtraction(array $claims): NoticeExtraction
    {
        return new NoticeExtraction(['status' => ExtractionStatus::Succeeded, 'claims' => $claims]);
    }

    public function test_all_components_unknown_makes_the_axis_unknown(): void
    {
        $input = $this->input(['notice' => ['cpv_codes' => null], 'extraction' => null]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertFalse($result->known);
        $this->assertNull($result->points);
    }

    public function test_in_scope_cpv_awards_full_component_points(): void
    {
        $input = $this->input(['notice' => ['cpv_codes' => ['45316110']], 'extraction' => null]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertTrue($result->known);
        $this->assertSame(self::RUBRIC['cpv_in_scope'], $result->points);
    }

    public function test_only_adjacent_cpv_codes_award_half_the_component_points(): void
    {
        // CLA-747: a general works notice that merely carries an electrical
        // code is not lighting work, so it no longer earns the full points.
        $input = $this->input(['notice' => ['cpv_codes' => ['45000000', '45310000', '45421100']], 'extraction' => null]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertTrue($result->known);
        $this->assertSame(intdiv(self::RUBRIC['cpv_in_scope'], 2), $result->points);
        $this->assertSame('adjacent', $result->basis[0]['params']['tier']);
    }

    public function test_a_core_code_awards_full_points_regardless_of_its_position(): void
    {
        // TED, Germany and NRW concatenate CPVs per lot, so the first code is
        // not the main one: the tier must not depend on order.
        $input = $this->input(['notice' => ['cpv_codes' => ['45212221', '45310000', '45316110']], 'extraction' => null]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertSame(self::RUBRIC['cpv_in_scope'], $result->points);
        $this->assertSame('core', $result->basis[0]['params']['tier']);
    }

    public function test_a_check_digit_suffix_does_not_hide_a_core_code(): void
    {
        $input = $this->input(['notice' => ['cpv_codes' => ['34928510-6']], 'extraction' => null]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertSame(self::RUBRIC['cpv_in_scope'], $result->points);
        $this->assertSame('core', $result->basis[0]['params']['tier']);
    }

    public function test_out_of_scope_cpv_is_known_but_contributes_zero(): void
    {
        $input = $this->input(['notice' => ['cpv_codes' => ['72000000']], 'extraction' => null]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertTrue($result->known);
        $this->assertSame(0, $result->points);
        $this->assertSame('none', $result->basis[0]['params']['tier']);
        $this->assertFalse($result->basis[0]['params']['in_scope']);
    }

    public function test_verified_capability_match_awards_full_points(): void
    {
        $extraction = $this->succeededExtraction([
            'services' => [['capability_key' => 'sports_field_lighting', 'evidence' => 'x']],
        ]);
        $input = $this->input([
            'notice' => ['cpv_codes' => null],
            'extraction' => $extraction,
            'capabilityStatuses' => ['sports_field_lighting' => 'VERIFIED'],
        ]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertSame(self::RUBRIC['verified_capability_match'], $result->points);
    }

    public function test_partially_verified_capability_match_awards_half_points(): void
    {
        $extraction = $this->succeededExtraction([
            'services' => [['capability_key' => 'sports_field_lighting', 'evidence' => 'x']],
        ]);
        $input = $this->input([
            'notice' => ['cpv_codes' => null],
            'extraction' => $extraction,
            'capabilityStatuses' => ['sports_field_lighting' => 'PARTIALLY_VERIFIED'],
        ]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertSame((int) round(self::RUBRIC['verified_capability_match'] / 2), $result->points);
    }

    public function test_unknown_capability_match_scores_zero_and_flags(): void
    {
        $extraction = $this->succeededExtraction([
            'services' => [['capability_key' => 'sports_field_lighting', 'evidence' => 'x']],
        ]);
        $input = $this->input([
            'notice' => ['cpv_codes' => null],
            'extraction' => $extraction,
            'capabilityStatuses' => ['sports_field_lighting' => 'UNKNOWN'],
        ]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertSame(0, $result->points);
        $this->assertNotEmpty($result->flags);
        $this->assertSame('unverified_capability_claim', $result->flags[0]['code']);
    }

    public function test_preferred_segment_matches_sports_facility_with_listed_brand(): void
    {
        $extraction = $this->succeededExtraction([
            'site_type' => ['value' => 'sports_facility', 'evidence' => 'x'],
            'brands' => [['brand' => 'Musco', 'evidence' => 'x']],
        ]);
        $input = $this->input(['notice' => ['cpv_codes' => null], 'extraction' => $extraction]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertSame(self::RUBRIC['preferred_segment'], $result->points);
    }

    public function test_preferred_segment_without_a_listed_brand_scores_zero(): void
    {
        $extraction = $this->succeededExtraction([
            'site_type' => ['value' => 'sports_facility', 'evidence' => 'x'],
            'brands' => [],
        ]);
        $input = $this->input(['notice' => ['cpv_codes' => null], 'extraction' => $extraction]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertSame(0, $result->points);
    }

    public function test_points_sum_across_known_components_and_cap_at_100(): void
    {
        $extraction = $this->succeededExtraction([
            'site_type' => ['value' => 'sports_facility', 'evidence' => 'x'],
            'brands' => [['brand' => 'Musco', 'evidence' => 'x']],
            'services' => [['capability_key' => 'sports_field_lighting', 'evidence' => 'x']],
        ]);
        $input = $this->input([
            'notice' => ['cpv_codes' => ['45316110']],
            'extraction' => $extraction,
            'capabilityStatuses' => ['sports_field_lighting' => 'VERIFIED'],
        ]);

        $result = (new TechnicalFitScorer)->score($input);

        $this->assertSame(100, $result->points);
    }
}

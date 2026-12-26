<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Opportunities\Enums\ProfitabilityStatus;
use Modules\Opportunities\Models\CostAssessment;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Scoring\Axes\EconomicAttractivenessScorer;
use Modules\Opportunities\Scoring\EvaluationInput;
use Tests\TestCase;

/**
 * CLA-417 Work Unit 3 — the only value-only inference is
 * value_below_threshold (profit cannot exceed revenue); everything else
 * requires a complete, evidenced cost assessment. Unknown never becomes
 * zero or a guarantee.
 */
class EconomicAttractivenessScorerTest extends TestCase
{
    use RefreshDatabase;

    private function input(array $overrides = []): EvaluationInput
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)
            ->create($overrides['notice'] ?? []);

        return new EvaluationInput(
            notice: $notice,
            opportunity: $opportunity,
            minMargin: $overrides['minMargin'] ?? ['amount' => '10000.00', 'currency' => 'EUR'],
            axisWeights: ['technical_fit' => 50, 'economic_attractiveness' => 30, 'temporal_viability' => 20],
            technicalFitRubric: ['cpv_in_scope' => 60, 'verified_capability_match' => 25, 'preferred_segment' => 15],
            requiredCostCategories: ['execution', 'transport', 'lodging', 'per_diem'],
            minPreparationDays: 14,
            minEvidenceCoverage: 0.5,
            parametersSnapshot: [],
            excludedCountries: [],
            capabilityStatuses: [],
            costAssessment: $overrides['costAssessment'] ?? null,
            latestFeedback: null,
            latestPursuitDecision: null,
            latestCommercialOutcome: null,
            extraction: null,
            today: CarbonImmutable::now()->startOfDay(),
        );
    }

    private function costAssessment(array $lines): CostAssessment
    {
        return new CostAssessment(['lines' => $lines]);
    }

    public function test_null_value_is_unknown(): void
    {
        $input = $this->input(['notice' => ['value_amount' => null, 'value_currency' => null]]);

        $assessment = (new EconomicAttractivenessScorer)->assess($input);

        $this->assertFalse($assessment->axis->known);
        $this->assertSame(ProfitabilityStatus::UnknownNeedsReview, $assessment->profitabilityStatus);
        $this->assertNull($assessment->estimatedMarginAmount);
    }

    public function test_foreign_currency_is_unknown(): void
    {
        $input = $this->input(['notice' => ['value_amount' => '50000.0000', 'value_currency' => 'USD']]);

        $assessment = (new EconomicAttractivenessScorer)->assess($input);

        $this->assertFalse($assessment->axis->known);
        $this->assertSame(ProfitabilityStatus::UnknownNeedsReview, $assessment->profitabilityStatus);
    }

    public function test_value_below_threshold_needs_no_cost_assessment(): void
    {
        $input = $this->input(['notice' => ['value_amount' => '5000.0000', 'value_currency' => 'EUR']]);

        $assessment = (new EconomicAttractivenessScorer)->assess($input);

        $this->assertSame(ProfitabilityStatus::ValueBelowThreshold, $assessment->profitabilityStatus);
        $this->assertSame(0, $assessment->axis->points);
        $this->assertNull($assessment->estimatedMarginAmount);
    }

    public function test_value_above_threshold_without_a_complete_cost_assessment_is_unknown(): void
    {
        $input = $this->input([
            'notice' => ['value_amount' => '50000.0000', 'value_currency' => 'EUR'],
            'costAssessment' => null,
        ]);

        $assessment = (new EconomicAttractivenessScorer)->assess($input);

        $this->assertFalse($assessment->axis->known);
        $this->assertSame(ProfitabilityStatus::UnknownNeedsReview, $assessment->profitabilityStatus);
        $this->assertNull($assessment->estimatedMarginAmount);
    }

    public function test_a_partial_cost_assessment_missing_a_required_category_is_unknown(): void
    {
        $costAssessment = $this->costAssessment([
            ['category' => 'execution', 'applicability' => 'applies', 'amount' => '5000.00', 'currency' => 'EUR'],
            ['category' => 'transport', 'applicability' => 'applies', 'amount' => '1000.00', 'currency' => 'EUR'],
        ]);
        $input = $this->input([
            'notice' => ['value_amount' => '50000.0000', 'value_currency' => 'EUR'],
            'costAssessment' => $costAssessment,
        ]);

        $assessment = (new EconomicAttractivenessScorer)->assess($input);

        $this->assertFalse($assessment->axis->known);
    }

    public function test_a_complete_unfavourable_cost_assessment_shows_below_threshold(): void
    {
        $costAssessment = $this->costAssessment([
            ['category' => 'execution', 'applicability' => 'applies', 'amount' => '20000.00', 'currency' => 'EUR'],
            ['category' => 'transport', 'applicability' => 'applies', 'amount' => '10000.00', 'currency' => 'EUR'],
            ['category' => 'lodging', 'applicability' => 'applies', 'amount' => '6000.00', 'currency' => 'EUR'],
            ['category' => 'per_diem', 'applicability' => 'applies', 'amount' => '2000.00', 'currency' => 'EUR'],
        ]);
        $input = $this->input([
            'notice' => ['value_amount' => '40000.0000', 'value_currency' => 'EUR'],
            'costAssessment' => $costAssessment,
        ]);

        $assessment = (new EconomicAttractivenessScorer)->assess($input);

        $this->assertSame(ProfitabilityStatus::BelowThreshold, $assessment->profitabilityStatus);
        $this->assertSame(0, $assessment->axis->points);
        $this->assertSame('2000.0000', $assessment->estimatedMarginAmount);
        $this->assertSame('EUR', $assessment->estimatedMarginCurrency);
    }

    public function test_a_complete_favourable_cost_assessment_meets_threshold(): void
    {
        $costAssessment = $this->costAssessment([
            ['category' => 'execution', 'applicability' => 'applies', 'amount' => '5000.00', 'currency' => 'EUR'],
            ['category' => 'transport', 'applicability' => 'not_applicable', 'note' => 'remote work, no travel'],
            ['category' => 'lodging', 'applicability' => 'not_applicable', 'note' => 'remote work, no lodging'],
            ['category' => 'per_diem', 'applicability' => 'not_applicable', 'note' => 'remote work, no per diem'],
        ]);
        $input = $this->input([
            'notice' => ['value_amount' => '35000.0000', 'value_currency' => 'EUR'],
            'costAssessment' => $costAssessment,
        ]);

        $assessment = (new EconomicAttractivenessScorer)->assess($input);

        $this->assertSame(ProfitabilityStatus::MeetsThreshold, $assessment->profitabilityStatus);
        $this->assertSame('30000.0000', $assessment->estimatedMarginAmount);
        $this->assertGreaterThanOrEqual(50, $assessment->axis->points);
    }

    public function test_margin_at_three_times_threshold_scores_full_points(): void
    {
        $costAssessment = $this->costAssessment([
            ['category' => 'execution', 'applicability' => 'not_applicable', 'note' => 'n/a'],
            ['category' => 'transport', 'applicability' => 'not_applicable', 'note' => 'n/a'],
            ['category' => 'lodging', 'applicability' => 'not_applicable', 'note' => 'n/a'],
            ['category' => 'per_diem', 'applicability' => 'not_applicable', 'note' => 'n/a'],
        ]);
        $input = $this->input([
            'notice' => ['value_amount' => '30000.0000', 'value_currency' => 'EUR'],
            'costAssessment' => $costAssessment,
        ]);

        $assessment = (new EconomicAttractivenessScorer)->assess($input);

        $this->assertSame(100, $assessment->axis->points);
    }

    public function test_a_currency_mismatch_in_a_cost_line_is_treated_as_incomplete(): void
    {
        $costAssessment = $this->costAssessment([
            ['category' => 'execution', 'applicability' => 'applies', 'amount' => '5000.00', 'currency' => 'USD'],
            ['category' => 'transport', 'applicability' => 'not_applicable', 'note' => 'n/a'],
            ['category' => 'lodging', 'applicability' => 'not_applicable', 'note' => 'n/a'],
            ['category' => 'per_diem', 'applicability' => 'not_applicable', 'note' => 'n/a'],
        ]);
        $input = $this->input([
            'notice' => ['value_amount' => '35000.0000', 'value_currency' => 'EUR'],
            'costAssessment' => $costAssessment,
        ]);

        $assessment = (new EconomicAttractivenessScorer)->assess($input);

        $this->assertFalse($assessment->axis->known);
        $this->assertSame(ProfitabilityStatus::UnknownNeedsReview, $assessment->profitabilityStatus);
    }
}

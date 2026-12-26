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
use Modules\Opportunities\Scoring\EvaluationInput;
use Modules\Opportunities\Scoring\Rules\ExcludedCountryRule;
use Modules\Opportunities\Scoring\Rules\UnavailableMandatoryCapabilityRule;
use Tests\TestCase;

/**
 * CLA-417 Work Unit 3 — the hard filter eliminates only with explicit
 * evidence and an explicit rule; uncertainty never eliminates.
 */
class HardFilterTest extends TestCase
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
            minMargin: ['amount' => '10000.00', 'currency' => 'EUR'],
            axisWeights: ['technical_fit' => 50, 'economic_attractiveness' => 30, 'temporal_viability' => 20],
            technicalFitRubric: ['cpv_in_scope' => 60, 'verified_capability_match' => 25, 'preferred_segment' => 15],
            requiredCostCategories: ['execution', 'transport', 'lodging', 'per_diem'],
            minPreparationDays: 14,
            minEvidenceCoverage: 0.5,
            parametersSnapshot: ['min_margin' => 1, 'axis_weights' => 2, 'technical_fit_rubric' => 3, 'required_cost_categories' => 4, 'min_preparation_days' => 5, 'min_evidence_coverage' => 6],
            excludedCountries: $overrides['excludedCountries'] ?? [],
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

    public function test_excluded_country_eliminates_with_evidence(): void
    {
        $input = $this->input(['notice' => ['country_code' => 'FR'], 'excludedCountries' => ['FR']]);

        $outcomes = (new ExcludedCountryRule)->evaluate($input);

        $this->assertCount(1, $outcomes);
        $this->assertSame('fail', $outcomes[0]->result);
        $this->assertNotNull($outcomes[0]->evidence);
    }

    public function test_null_country_does_not_eliminate(): void
    {
        $input = $this->input(['notice' => ['country_code' => null], 'excludedCountries' => ['FR']]);

        $outcomes = (new ExcludedCountryRule)->evaluate($input);

        $this->assertSame('unknown', $outcomes[0]->result);
    }

    public function test_non_excluded_country_passes(): void
    {
        $input = $this->input(['notice' => ['country_code' => 'NL'], 'excludedCountries' => ['FR']]);

        $outcomes = (new ExcludedCountryRule)->evaluate($input);

        $this->assertSame('pass', $outcomes[0]->result);
    }

    public function test_alpha_three_country_code_is_unknown_not_excluded(): void
    {
        // TED sources ISO alpha-3 ("FRA"); CommercialPreference only ever
        // declares alpha-2. A 3-letter code can never equal a preference.
        $input = $this->input(['notice' => ['country_code' => 'FRA'], 'excludedCountries' => ['FR']]);

        $outcomes = (new ExcludedCountryRule)->evaluate($input);

        $this->assertSame('unknown', $outcomes[0]->result);
        $this->assertStringContainsString('alpha-2', $outcomes[0]->evidence);
    }

    public function test_not_available_capability_eliminates(): void
    {
        $extraction = $this->succeededExtraction([
            'mandatory_requirements' => [['requirement' => 'VCA*', 'evidence' => 'valid VCA*']],
        ]);
        $input = $this->input([
            'extraction' => $extraction,
            'capabilityStatuses' => ['vca_certification' => 'NOT_AVAILABLE'],
        ]);

        $outcomes = (new UnavailableMandatoryCapabilityRule)->evaluate($input);

        $this->assertCount(1, $outcomes);
        $this->assertSame('fail', $outcomes[0]->result);
    }

    public function test_unknown_capability_only_flags(): void
    {
        $extraction = $this->succeededExtraction([
            'mandatory_requirements' => [['requirement' => 'VCA*', 'evidence' => 'valid VCA*']],
        ]);
        $input = $this->input([
            'extraction' => $extraction,
            'capabilityStatuses' => ['vca_certification' => 'UNKNOWN'],
        ]);

        $outcomes = (new UnavailableMandatoryCapabilityRule)->evaluate($input);

        $this->assertSame('flag', $outcomes[0]->result);
        $this->assertSame('verify_capability_before_bid', $outcomes[0]->flagCode);
    }

    public function test_partially_verified_capability_only_flags(): void
    {
        $extraction = $this->succeededExtraction([
            'mandatory_requirements' => [['requirement' => 'insurance policy', 'evidence' => 'professional insurance policy']],
        ]);
        $input = $this->input([
            'extraction' => $extraction,
            'capabilityStatuses' => ['insurance_policies' => 'PARTIALLY_VERIFIED'],
        ]);

        $outcomes = (new UnavailableMandatoryCapabilityRule)->evaluate($input);

        $this->assertSame('flag', $outcomes[0]->result);
    }

    public function test_unmapped_requirement_only_flags(): void
    {
        $extraction = $this->succeededExtraction([
            'mandatory_requirements' => [['requirement' => 'ISO 9001 quality management', 'evidence' => 'ISO 9001 quality management']],
        ]);
        $input = $this->input(['extraction' => $extraction]);

        $outcomes = (new UnavailableMandatoryCapabilityRule)->evaluate($input);

        $this->assertSame('flag', $outcomes[0]->result);
        $this->assertSame('unrecognized_requirement', $outcomes[0]->flagCode);
    }

    public function test_no_successful_extraction_is_unknown(): void
    {
        $input = $this->input(['extraction' => null]);

        $outcomes = (new UnavailableMandatoryCapabilityRule)->evaluate($input);

        $this->assertSame('unknown', $outcomes[0]->result);
    }

    public function test_a_failed_extraction_is_also_unknown(): void
    {
        $extraction = new NoticeExtraction(['status' => ExtractionStatus::Failed]);
        $input = $this->input(['extraction' => $extraction]);

        $outcomes = (new UnavailableMandatoryCapabilityRule)->evaluate($input);

        $this->assertSame('unknown', $outcomes[0]->result);
    }

    public function test_no_mandatory_requirements_passes(): void
    {
        $extraction = $this->succeededExtraction(['mandatory_requirements' => []]);
        $input = $this->input(['extraction' => $extraction]);

        $outcomes = (new UnavailableMandatoryCapabilityRule)->evaluate($input);

        $this->assertSame('pass', $outcomes[0]->result);
    }
}

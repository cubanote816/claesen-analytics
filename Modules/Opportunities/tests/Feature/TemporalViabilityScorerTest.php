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
use Modules\Opportunities\Scoring\Axes\TemporalViabilityScorer;
use Modules\Opportunities\Scoring\EvaluationInput;
use Tests\TestCase;

/**
 * CLA-417 Work Unit 3 — temporal viability compares days remaining against
 * the declared minimum preparation window. A deadline extracted from free
 * text only ever informs a flag, never the score.
 */
class TemporalViabilityScorerTest extends TestCase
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
            parametersSnapshot: [],
            excludedCountries: [],
            capabilityStatuses: [],
            costAssessment: null,
            latestFeedback: null,
            latestPursuitDecision: null,
            latestCommercialOutcome: null,
            extraction: $overrides['extraction'] ?? null,
            today: CarbonImmutable::parse('2026-09-16')->startOfDay(),
        );
    }

    public function test_null_deadline_is_unknown(): void
    {
        $input = $this->input(['notice' => ['submission_deadline_at' => null]]);

        $result = (new TemporalViabilityScorer)->score($input);

        $this->assertFalse($result->known);
    }

    public function test_null_deadline_with_a_text_only_deadline_only_flags(): void
    {
        $extraction = new NoticeExtraction([
            'status' => ExtractionStatus::Succeeded,
            'claims' => ['submission_deadline' => ['value' => '2026-12-01', 'evidence' => 'x']],
        ]);
        $input = $this->input(['notice' => ['submission_deadline_at' => null], 'extraction' => $extraction]);

        $result = (new TemporalViabilityScorer)->score($input);

        $this->assertFalse($result->known);
        $this->assertSame('deadline_from_text_only', $result->flags[0]['code']);
    }

    public function test_a_past_deadline_scores_zero_and_flags(): void
    {
        $input = $this->input(['notice' => ['submission_deadline_at' => '2026-09-01 00:00:00']]);

        $result = (new TemporalViabilityScorer)->score($input);

        $this->assertTrue($result->known);
        $this->assertSame(0, $result->points);
        $this->assertSame('deadline_passed', $result->flags[0]['code']);
    }

    public function test_comfortable_preparation_window_scores_full_points(): void
    {
        $input = $this->input(['notice' => ['submission_deadline_at' => '2026-10-20 00:00:00']]);

        $result = (new TemporalViabilityScorer)->score($input);

        $this->assertSame(100, $result->points);
    }

    public function test_moderate_preparation_window_scores_sixty(): void
    {
        $input = $this->input(['notice' => ['submission_deadline_at' => '2026-09-30 00:00:00']]);

        $result = (new TemporalViabilityScorer)->score($input);

        $this->assertSame(60, $result->points);
    }

    public function test_short_preparation_window_scores_twenty_and_flags(): void
    {
        $input = $this->input(['notice' => ['submission_deadline_at' => '2026-09-20 00:00:00']]);

        $result = (new TemporalViabilityScorer)->score($input);

        $this->assertSame(20, $result->points);
        $this->assertSame('short_preparation', $result->flags[0]['code']);
    }
}

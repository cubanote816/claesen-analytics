<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Modules\Opportunities\Enums\EvaluationTier;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Enums\ProfitabilityStatus;
use Modules\Opportunities\Enums\RelevanceAssessment;
use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityEvaluation;
use Modules\Opportunities\Models\OpportunityExposure;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\PipelineQualityMetrics;
use ReflectionClass;
use Tests\TestCase;

/**
 * CLA-443 (OPP-013) — PipelineQualityMetrics computes precision, a proxy
 * for recall, noise/rejection rates, review coverage, and per-source
 * breakdowns purely from data the module already persists. Every ratio
 * must be null (never 0/NaN/exception) on a zero denominator, and nothing
 * here may read Modules\Analytics.
 */
class PipelineQualityMetricsTest extends TestCase
{
    use RefreshDatabase;

    private const WINDOW_START = '2026-09-01 00:00:00';

    private const WINDOW_END = '2026-09-08 00:00:00';

    private function windowStart(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::WINDOW_START);
    }

    private function windowEnd(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::WINDOW_END);
    }

    private function insideWindow(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-09-03 10:00:00');
    }

    private function makeOpportunity(?OpportunitySource $source = null, ?CarbonImmutable $firstObservedAt = null): Opportunity
    {
        $observedAt = $firstObservedAt ?? $this->insideWindow();

        return Opportunity::factory()->for($source ?? OpportunitySource::factory()->create(), 'source')->create([
            'first_observed_at' => $observedAt,
            'last_observed_at' => $observedAt,
        ]);
    }

    private function makeNotice(Opportunity $opportunity): OpportunityNotice
    {
        return OpportunityNotice::factory()->create([
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $opportunity->opportunity_source_id,
        ]);
    }

    private function makeEvaluation(OpportunityNotice $notice, EvaluationTier $tier): OpportunityEvaluation
    {
        return OpportunityEvaluation::create([
            'opportunity_id' => $notice->opportunity_id,
            'opportunity_notice_id' => $notice->id,
            'scoring_version' => 'v1',
            'parameters_snapshot' => [],
            'input_hash' => hash('sha256', (string) $notice->id.$tier->value.uniqid('', true)),
            'tier' => $tier,
            'hard_filter' => ['excluded' => false],
            'axes' => [],
            'flags' => [],
            'profitability_status' => ProfitabilityStatus::UnknownNeedsReview,
            'ai_status' => ExtractionStatus::Succeeded,
            'evaluated_at' => $this->insideWindow(),
        ]);
    }

    private function makeExposure(Opportunity $opportunity, ?CarbonImmutable $exposedAt = null): OpportunityExposure
    {
        return OpportunityExposure::factory()->create([
            'opportunity_id' => $opportunity->id,
            'exposed_at' => $exposedAt ?? $this->insideWindow(),
        ]);
    }

    private function makeFeedback(OpportunityExposure $exposure, RelevanceAssessment $assessment, ?CarbonImmutable $assessedAt = null): void
    {
        Feedback::factory()->create([
            'opportunity_id' => $exposure->opportunity_id,
            'opportunity_exposure_id' => $exposure->id,
            'assessment' => $assessment,
            'assessed_at' => $assessedAt ?? $this->insideWindow(),
        ]);
    }

    public function test_zero_feedback_leaves_ratios_null_but_coverage_is_a_real_zero(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = $this->makeOpportunity($source);
        $notice = $this->makeNotice($opportunity);
        $this->makeEvaluation($notice, EvaluationTier::Scored);
        $this->makeExposure($opportunity);

        $report = (new PipelineQualityMetrics)->compute($this->windowStart(), $this->windowEnd());

        $this->assertNull($report->precision);
        $this->assertNull($report->proxyRecall);
        $this->assertNull($report->noiseRateAmongReviewed);
        $this->assertSame(0.0, $report->reviewCoverage);
    }

    public function test_partial_feedback_excludes_unreviewed_exposures_from_precision(): void
    {
        $source = OpportunitySource::factory()->create();

        $reviewed = $this->makeOpportunity($source);
        $this->makeEvaluation($this->makeNotice($reviewed), EvaluationTier::Scored);
        $reviewedExposure = $this->makeExposure($reviewed);
        $this->makeFeedback($reviewedExposure, RelevanceAssessment::Relevant);

        $unreviewed = $this->makeOpportunity($source);
        $this->makeEvaluation($this->makeNotice($unreviewed), EvaluationTier::Scored);
        $this->makeExposure($unreviewed);

        $report = (new PipelineQualityMetrics)->compute($this->windowStart(), $this->windowEnd());

        $this->assertSame(0.5, $report->reviewCoverage);
        $this->assertSame(1.0, $report->precision);
    }

    public function test_duplicate_exposures_count_once_per_their_own_unit(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = $this->makeOpportunity($source);
        $this->makeEvaluation($this->makeNotice($opportunity), EvaluationTier::Scored);

        $firstExposure = $this->makeExposure($opportunity);
        $secondExposure = $this->makeExposure($opportunity);
        $this->makeFeedback($firstExposure, RelevanceAssessment::Relevant);

        $report = (new PipelineQualityMetrics)->compute($this->windowStart(), $this->windowEnd());

        $this->assertSame(2, $report->rawCounts['exposures']);
        $this->assertSame(1, $report->uniqueNewRelevantCount);
    }

    public function test_reviewer_disagreement_is_counted_but_never_consolidated(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = $this->makeOpportunity($source);
        $this->makeEvaluation($this->makeNotice($opportunity), EvaluationTier::Scored);
        $exposure = $this->makeExposure($opportunity);

        $this->makeFeedback($exposure, RelevanceAssessment::Relevant);
        $this->makeFeedback($exposure, RelevanceAssessment::Irrelevant);

        $report = (new PipelineQualityMetrics)->compute($this->windowStart(), $this->windowEnd());

        $this->assertSame(1, $report->disagreementCount);
        $this->assertSame(2, $report->rawCounts['feedbackTotal']);
        $this->assertSame(1, $report->rawCounts['feedbackIrrelevant']);
    }

    public function test_a_relevant_but_lost_opportunity_keeps_its_relevant_classification(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = $this->makeOpportunity($source);
        $this->makeEvaluation($this->makeNotice($opportunity), EvaluationTier::Scored);
        $exposure = $this->makeExposure($opportunity);
        $this->makeFeedback($exposure, RelevanceAssessment::Relevant);

        CommercialOutcome::factory()->lostWithEvidence()->create([
            'opportunity_id' => $opportunity->id,
        ]);

        $report = (new PipelineQualityMetrics)->compute($this->windowStart(), $this->windowEnd());

        $this->assertSame(1.0, $report->precision);
        $this->assertSame(1.0, $report->proxyRecall);
        $this->assertSame(1, $report->uniqueNewRelevantCount);
    }

    public function test_an_unevaluated_relevant_opportunity_counts_toward_recall_not_precision(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = $this->makeOpportunity($source);
        $this->makeNotice($opportunity);
        $exposure = $this->makeExposure($opportunity);
        $this->makeFeedback($exposure, RelevanceAssessment::Relevant);

        $report = (new PipelineQualityMetrics)->compute($this->windowStart(), $this->windowEnd());

        $this->assertNull($report->precision);
        $this->assertSame(0.0, $report->proxyRecall);
    }

    public function test_completely_empty_window_returns_nulls_and_zeros_without_raising(): void
    {
        $report = (new PipelineQualityMetrics)->compute($this->windowStart(), $this->windowEnd());

        $this->assertNull($report->reviewCoverage);
        $this->assertNull($report->precision);
        $this->assertNull($report->proxyRecall);
        $this->assertNull($report->noiseRateAmongReviewed);
        $this->assertNull($report->rejectionRateAmongShown);
        $this->assertSame(0, $report->uniqueNewRelevantCount);
        $this->assertSame(0, $report->disagreementCount);
    }

    public function test_mixed_source_breakdown_matches_the_aggregate(): void
    {
        $sourceA = OpportunitySource::factory()->create(['namespace' => 'ted']);
        $sourceB = OpportunitySource::factory()->create(['namespace' => 'nrw']);

        foreach ([$sourceA, $sourceB] as $source) {
            $opportunity = $this->makeOpportunity($source);
            $this->makeEvaluation($this->makeNotice($opportunity), EvaluationTier::Scored);
            $exposure = $this->makeExposure($opportunity);
            $this->makeFeedback($exposure, RelevanceAssessment::Relevant);
        }

        $report = (new PipelineQualityMetrics)->compute($this->windowStart(), $this->windowEnd());

        $this->assertCount(2, $report->bySource);
        $summedExposures = $report->bySource['ted']->rawCounts['exposures'] + $report->bySource['nrw']->rawCounts['exposures'];
        $this->assertSame($report->rawCounts['exposures'], $summedExposures);
    }

    public function test_source_filter_scopes_the_report_to_one_source(): void
    {
        $ted = OpportunitySource::factory()->create(['namespace' => 'ted']);
        $nrw = OpportunitySource::factory()->create(['namespace' => 'nrw']);

        $this->makeExposure($this->makeOpportunity($ted));
        $this->makeExposure($this->makeOpportunity($nrw));

        $report = (new PipelineQualityMetrics)->compute($this->windowStart(), $this->windowEnd(), $ted);

        $this->assertSame(1, $report->rawCounts['exposures']);
    }

    public function test_the_service_never_references_analytics_or_app_events(): void
    {
        $path = (new ReflectionClass(PipelineQualityMetrics::class))->getFileName();
        $contents = File::get($path);

        $this->assertStringNotContainsString('Analytics', $contents);
        $this->assertStringNotContainsString('app_events', $contents);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use LogicException;
use Modules\Core\Models\User;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Opportunities\Database\Seeders\OpportunityScoringParameterSeeder;
use Modules\Opportunities\Enums\CapabilityVerificationStatus;
use Modules\Opportunities\Enums\CommercialOutcomeState;
use Modules\Opportunities\Enums\CommercialPreferenceDimension;
use Modules\Opportunities\Enums\CommercialPreferenceDisposition;
use Modules\Opportunities\Enums\CommercialPreferenceScope;
use Modules\Opportunities\Enums\CommercialPreferenceValueType;
use Modules\Opportunities\Enums\EvaluationTier;
use Modules\Opportunities\Enums\ProfitabilityStatus;
use Modules\Opportunities\Enums\PursuitState;
use Modules\Opportunities\Enums\RelevanceAssessment;
use Modules\Opportunities\Enums\ScoringParameterKey;
use Modules\Opportunities\Models\CapabilityRegistryEntry;
use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\CommercialPreference;
use Modules\Opportunities\Models\CostAssessment;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityEvaluation;
use Modules\Opportunities\Models\OpportunityExposure;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\PursuitDecision;
use Modules\Opportunities\Models\ScoringParameter;
use Modules\Opportunities\Scoring\OpportunityEvaluator;
use Modules\Opportunities\Services\CommercialPreferenceService;
use Tests\TestCase;

/**
 * CLA-417 Work Unit 3 — the ticket's acceptance list, exercised end to end
 * against fixtures. No live model call in any test.
 */
class OpportunityEvaluatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (new OpportunityScoringParameterSeeder)->run();

        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                return 'fake-access-token';
            }
        });
    }

    private function notice(array $overrides = []): OpportunityNotice
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        return OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create($overrides);
    }

    private function fakeGemini(array $claims): void
    {
        Http::fake([
            '*aiplatform.googleapis.com*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($claims)]]]]],
            ], 200),
        ]);
    }

    public function test_sports_facility_with_brand_evidence_and_no_costs_gets_no_invented_margin(): void
    {
        $notice = $this->notice([
            'title' => 'Sports field lighting installation',
            'description' => 'This is a sports facility renovation project. Musco Lighting fixtures are required for the main pitch.',
            'value_amount' => '50000.0000',
            'value_currency' => 'EUR',
            'submission_deadline_at' => now()->addDays(60),
        ]);
        $this->fakeGemini([
            'site_type' => ['value' => 'sports_facility', 'evidence' => 'sports facility renovation project'],
            'brands' => [['brand' => 'Musco', 'evidence' => 'Musco Lighting fixtures are required']],
            'mandatory_requirements' => [],
            'services' => [],
        ]);

        $evaluation = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertSame(ProfitabilityStatus::UnknownNeedsReview, $evaluation->profitability_status);
        $this->assertNull($evaluation->estimated_margin_amount);
        $this->assertSame('preferred_segment', $evaluation->axes['technical_fit']['basis'][array_key_last($evaluation->axes['technical_fit']['basis'])]['code'] ?? null);
    }

    public function test_a_short_deadline_no_longer_lowers_the_fit_but_still_raises_its_flag(): void
    {
        // CLA-747: the temporal axis weighs 0, so two notices that differ only
        // in their deadline get the same fit; the short one still says so.
        $claims = [
            'site_type' => ['value' => 'other', 'evidence' => 'public lighting in the park'],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ];
        $soon = $this->notice([
            'title' => 'Openbare verlichting',
            'description' => 'Renewal of the public lighting in the park.',
            'cpv_codes' => ['45316110'],
            'submission_deadline_at' => now()->addDays(4),
        ]);
        $later = $this->notice([
            'title' => 'Openbare verlichting',
            'description' => 'Renewal of the public lighting in the park.',
            'cpv_codes' => ['45316110'],
            'submission_deadline_at' => now()->addDays(60),
        ]);
        $this->fakeGemini($claims);

        $soonEvaluation = app(OpportunityEvaluator::class)->evaluate($soon);
        $laterEvaluation = app(OpportunityEvaluator::class)->evaluate($later);

        $this->assertNotNull($soonEvaluation->fit_score);
        $this->assertSame((float) $laterEvaluation->fit_score, (float) $soonEvaluation->fit_score);
        $this->assertSame((float) $soonEvaluation->axes['technical_fit']['points'], (float) $soonEvaluation->fit_score);
        $this->assertContains('short_preparation', array_column($soonEvaluation->flags, 'code'));
        $this->assertNotContains('short_preparation', array_column($laterEvaluation->flags, 'code'));
        $this->assertSame('v2', $soonEvaluation->scoring_version);
    }

    public function test_remote_work_with_unfavourable_evidenced_costs_shows_risk(): void
    {
        $notice = $this->notice([
            'title' => 'Cabling works',
            'description' => 'Remote electrical cabling installation.',
            'value_amount' => '40000.0000',
            'value_currency' => 'EUR',
        ]);
        $this->fakeGemini([
            'site_type' => ['value' => 'other', 'evidence' => 'Remote electrical cabling installation.'],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ]);
        CostAssessment::create([
            'opportunity_id' => $notice->opportunity_id,
            'lines' => [
                ['category' => 'execution', 'applicability' => 'applies', 'amount' => '20000.00', 'currency' => 'EUR'],
                ['category' => 'transport', 'applicability' => 'applies', 'amount' => '10000.00', 'currency' => 'EUR'],
                ['category' => 'lodging', 'applicability' => 'applies', 'amount' => '6000.00', 'currency' => 'EUR'],
                ['category' => 'per_diem', 'applicability' => 'applies', 'amount' => '2000.00', 'currency' => 'EUR'],
            ],
            'actor_user_id_snapshot' => User::factory()->create()->id,
            'assessed_at' => now(),
        ]);

        $evaluation = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertSame(ProfitabilityStatus::BelowThreshold, $evaluation->profitability_status);
        $this->assertTrue(collect($evaluation->flags)->contains(fn ($f) => $f['code'] === 'economic_risk'));
    }

    public function test_lost_and_no_bid_change_nothing_about_the_score(): void
    {
        $content = [
            'title' => 'Street lighting maintenance',
            'description' => 'Routine maintenance of street lighting equipment.',
            'value_amount' => '5000.0000',
            'value_currency' => 'EUR',
        ];
        $noticeA = $this->notice($content);
        $noticeB = $this->notice($content);
        $this->fakeGemini([
            'site_type' => ['value' => 'other', 'evidence' => 'Routine maintenance of street lighting equipment.'],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ]);

        PursuitDecision::create([
            'opportunity_id' => $noticeB->opportunity_id,
            'state' => PursuitState::NoBid,
            'actor_user_id_snapshot' => User::factory()->create()->id,
            'decided_at' => now(),
        ]);
        CommercialOutcome::create([
            'opportunity_id' => $noticeB->opportunity_id,
            'state' => CommercialOutcomeState::Lost,
            'evidence_locator' => 'https://example.test/evidence/outcome',
            'actor_user_id_snapshot' => User::factory()->create()->id,
            'recorded_at' => now(),
            'outcome_at' => now(),
        ]);

        $evaluationA = app(OpportunityEvaluator::class)->evaluate($noticeA);
        $evaluationB = app(OpportunityEvaluator::class)->evaluate($noticeB);

        $this->assertEquals($evaluationA->fit_score, $evaluationB->fit_score);
        $this->assertSame($evaluationA->tier, $evaluationB->tier);
        $this->assertEquals($evaluationA->axes, $evaluationB->axes);

        $contextFlags = collect($evaluationB->flags)->where('code', 'context_only');
        $this->assertCount(2, $contextFlags);
        $this->assertCount(0, collect($evaluationA->flags)->where('code', 'context_only'));
    }

    public function test_identical_inputs_produce_exactly_one_evaluation(): void
    {
        $notice = $this->notice([
            'title' => 'Street lighting maintenance',
            'description' => 'Routine maintenance of street lighting equipment.',
        ]);
        $this->fakeGemini([
            'site_type' => ['value' => 'other', 'evidence' => 'Routine maintenance of street lighting equipment.'],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ]);

        app(OpportunityEvaluator::class)->evaluate($notice);
        app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertSame(1, OpportunityEvaluation::where('opportunity_notice_id', $notice->id)->count());
    }

    public function test_a_failed_extraction_yields_incomplete_tier_and_null_score(): void
    {
        $notice = $this->notice();
        Http::fake(['*aiplatform.googleapis.com*' => Http::response('', 500)]);

        $evaluation = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertSame(EvaluationTier::Incomplete, $evaluation->tier);
        $this->assertNull($evaluation->fit_score);
    }

    public function test_a_new_min_margin_row_changes_the_next_evaluation_not_the_previous_one(): void
    {
        $notice = $this->notice([
            'title' => 'Street lighting maintenance',
            'description' => 'Routine maintenance of street lighting equipment.',
            'value_amount' => '5000.0000',
            'value_currency' => 'EUR',
        ]);
        $this->fakeGemini([
            'site_type' => ['value' => 'other', 'evidence' => 'Routine maintenance of street lighting equipment.'],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ]);

        $first = app(OpportunityEvaluator::class)->evaluate($notice);
        $firstSnapshot = $first->parameters_snapshot;

        ScoringParameter::create([
            'key' => ScoringParameterKey::MinMargin,
            'value' => ['amount' => '2000.00', 'currency' => 'EUR'],
            'origin' => 'backoffice',
            'actor_user_id_snapshot' => User::factory()->create()->id,
            'effective_from' => now()->addMinute(),
        ]);

        $second = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertNotSame($first->id, $second->id);
        $this->assertNotSame($firstSnapshot['min_margin'], $second->parameters_snapshot['min_margin']);
        // Compares by value, not key order: MySQL's JSON storage does not
        // guarantee to preserve object key insertion order on round-trip.
        $this->assertEquals($firstSnapshot, $first->fresh()->parameters_snapshot);
        // 5000 EUR value is now >= the new 2000 EUR threshold.
        $this->assertNotSame(ProfitabilityStatus::ValueBelowThreshold, $second->profitability_status);
    }

    public function test_irrelevant_feedback_sets_tier_deprioritized_but_keeps_the_score(): void
    {
        $notice = $this->notice([
            'title' => 'Street lighting maintenance',
            'description' => 'Routine maintenance of street lighting equipment.',
        ]);
        $this->fakeGemini([
            'site_type' => ['value' => 'other', 'evidence' => 'Routine maintenance of street lighting equipment.'],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ]);
        $exposure = OpportunityExposure::factory()->for($notice->opportunity)->create();
        Feedback::create([
            'opportunity_id' => $notice->opportunity_id,
            'opportunity_exposure_id' => $exposure->id,
            'assessment' => RelevanceAssessment::Irrelevant,
            'actor_user_id_snapshot' => User::factory()->create()->id,
            'assessed_at' => now(),
        ]);

        $evaluation = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertSame(EvaluationTier::Deprioritized, $evaluation->tier);
        $this->assertSame(RelevanceAssessment::Irrelevant, $evaluation->relevance_override);
        $this->assertNotNull($evaluation->fit_score);
    }

    public function test_relevant_feedback_sets_the_override(): void
    {
        $notice = $this->notice([
            'title' => 'Street lighting maintenance',
            'description' => 'Routine maintenance of street lighting equipment.',
        ]);
        $this->fakeGemini([
            'site_type' => ['value' => 'other', 'evidence' => 'Routine maintenance of street lighting equipment.'],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ]);
        $exposure = OpportunityExposure::factory()->for($notice->opportunity)->create();
        Feedback::create([
            'opportunity_id' => $notice->opportunity_id,
            'opportunity_exposure_id' => $exposure->id,
            'assessment' => RelevanceAssessment::Relevant,
            'actor_user_id_snapshot' => User::factory()->create()->id,
            'assessed_at' => now(),
        ]);

        $evaluation = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertSame(RelevanceAssessment::Relevant, $evaluation->relevance_override);
    }

    public function test_no_known_axis_yields_needs_review_with_a_null_score(): void
    {
        $notice = $this->notice([
            'title' => 'Untitled procurement notice',
            'description' => 'General terms and conditions apply as per applicable law.',
            'value_amount' => null,
            'value_currency' => null,
            'cpv_codes' => null,
            'submission_deadline_at' => null,
        ]);
        $this->fakeGemini([
            'site_type' => ['value' => 'unknown', 'evidence' => null],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ]);

        $evaluation = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertNull($evaluation->fit_score);
        $this->assertSame(EvaluationTier::NeedsReview, $evaluation->tier);
    }

    public function test_an_evaluation_cannot_be_mutated_afterward(): void
    {
        $notice = $this->notice();
        $this->fakeGemini([
            'site_type' => ['value' => 'other', 'evidence' => null],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ]);
        $evaluation = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->expectException(LogicException::class);

        $evaluation->update(['tier' => EvaluationTier::Scored]);
    }

    public function test_excluded_country_eliminates_end_to_end(): void
    {
        CommercialPreference::create([
            'scope' => CommercialPreferenceScope::Global,
            'dimension' => CommercialPreferenceDimension::GeographyCountry,
            'value_type' => CommercialPreferenceValueType::IsoCountryCode,
            'declared_value' => 'FR',
            'disposition' => CommercialPreferenceDisposition::Excluded,
            'is_active' => true,
        ]);
        $notice = $this->notice(['country_code' => 'FR']);
        $this->fakeGemini([
            'site_type' => ['value' => 'other', 'evidence' => null],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ]);

        $evaluation = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertSame(EvaluationTier::Eliminated, $evaluation->tier);
        $this->assertNull($evaluation->fit_score);
    }

    /**
     * CLA-415 (OPP-009) — the UI's write path (CommercialPreferenceService)
     * and the evaluator's read path (EvaluationInput::build()) must agree:
     * an exclusion declared through the Service, not a raw factory/model
     * row, still eliminates a matching notice.
     */
    public function test_excluded_country_declared_through_the_service_eliminates_end_to_end(): void
    {
        $actor = User::factory()->create();
        app(CommercialPreferenceService::class)->create($actor, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'IT',
            'disposition' => CommercialPreferenceDisposition::Excluded->value,
            'is_active' => true,
        ]);
        $notice = $this->notice(['country_code' => 'IT']);
        $this->fakeGemini([
            'site_type' => ['value' => 'other', 'evidence' => null],
            'brands' => [],
            'mandatory_requirements' => [],
            'services' => [],
        ]);

        $evaluation = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertSame(EvaluationTier::Eliminated, $evaluation->tier);
        $this->assertNull($evaluation->fit_score);
    }

    public function test_not_available_capability_eliminates_end_to_end(): void
    {
        CapabilityRegistryEntry::create([
            'key' => 'vca_certification',
            'name' => 'VCA* certification',
            'verification_status' => CapabilityVerificationStatus::NotAvailable,
        ]);
        $notice = $this->notice([
            'title' => 'Electrical panel installation',
            'description' => 'Bidders must hold a valid VCA* certification before submitting a tender.',
        ]);
        $this->fakeGemini([
            'site_type' => ['value' => 'unknown', 'evidence' => null],
            'brands' => [],
            'mandatory_requirements' => [['requirement' => 'VCA*', 'evidence' => 'valid VCA* certification']],
            'services' => [],
        ]);

        $evaluation = app(OpportunityEvaluator::class)->evaluate($notice);

        $this->assertSame(EvaluationTier::Eliminated, $evaluation->tier);
    }
}

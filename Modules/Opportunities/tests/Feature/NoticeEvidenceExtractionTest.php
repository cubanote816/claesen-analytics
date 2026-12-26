<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use LogicException;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Models\NoticeExtraction;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Scoring\Extraction\GeminiNoticeEvidenceExtractor;
use Tests\TestCase;

/**
 * CLA-417 Work Unit 2 — Gemini is used only as an evidence extractor: every
 * claim must carry a verbatim quote from the notice text, a fabricated quote
 * is dropped and counted, and any failure is recorded explicitly — never
 * presented as a satisfactory (empty) success. All requests are faked
 * against recorded fixtures; no live model call.
 */
class NoticeEvidenceExtractionTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/gemini';

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(self::FIXTURES."/{$name}.json"), true);
    }

    private function withAuthToken(): void
    {
        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                return 'fake-access-token';
            }
        });
    }

    private function withoutAuthToken(): void
    {
        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                return null;
            }
        });
    }

    private function notice(): OpportunityNotice
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        return OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'title' => 'Sports field lighting installation',
            'description' => 'This is a sports facility renovation project located in Ghent, Belgium. '
                .'The contractor must hold a valid VCA certification. Musco Lighting fixtures are required '
                .'for the main pitch. The submission deadline of 2026-11-01 applies.',
        ]);
    }

    public function test_a_succeeded_response_stores_claims_with_verified_quotes(): void
    {
        $this->withAuthToken();
        Http::fake(['*aiplatform.googleapis.com*' => Http::response($this->fixture('extraction-success'), 200)]);

        $extraction = app(GeminiNoticeEvidenceExtractor::class)->extract($this->notice());

        $this->assertSame(ExtractionStatus::Succeeded, $extraction->status);
        $this->assertSame('sports_facility', $extraction->claims['site_type']['value']);
        $this->assertSame('BE', $extraction->claims['execution_country']['value']);
        $this->assertSame('2026-11-01', $extraction->claims['submission_deadline']['value']);
        $this->assertCount(1, $extraction->claims['mandatory_requirements']);
        $this->assertSame('sports_field_lighting', $extraction->claims['services'][0]['capability_key']);
    }

    public function test_a_fabricated_quote_is_dropped_and_counted(): void
    {
        $this->withAuthToken();
        Http::fake(['*aiplatform.googleapis.com*' => Http::response($this->fixture('extraction-success'), 200)]);

        $extraction = app(GeminiNoticeEvidenceExtractor::class)->extract($this->notice());

        // The fixture claims two brands (Musco with a real quote, Philips
        // with a fabricated one) — only Musco should survive.
        $this->assertCount(1, $extraction->claims['brands']);
        $this->assertSame('Musco', $extraction->claims['brands'][0]['brand']);
        $this->assertSame(1, $extraction->dropped_claims_count);
    }

    public function test_site_type_without_evidence_is_coerced_to_unknown(): void
    {
        $this->withAuthToken();

        $response = $this->fixture('extraction-success');
        $decoded = json_decode($response['candidates'][0]['content']['parts'][0]['text'], true);
        $decoded['site_type'] = ['value' => 'sports_facility', 'evidence' => null];
        $response['candidates'][0]['content']['parts'][0]['text'] = json_encode($decoded);

        Http::fake(['*aiplatform.googleapis.com*' => Http::response($response, 200)]);

        $extraction = app(GeminiNoticeEvidenceExtractor::class)->extract($this->notice());

        $this->assertSame('unknown', $extraction->claims['site_type']['value']);
    }

    public function test_the_request_carries_the_documented_deterministic_shape(): void
    {
        $this->withAuthToken();
        Http::fake(['*aiplatform.googleapis.com*' => Http::response($this->fixture('extraction-success'), 200)]);

        app(GeminiNoticeEvidenceExtractor::class)->extract($this->notice());

        Http::assertSent(function ($request) {
            return $request['generationConfig']['responseMimeType'] === 'application/json'
                && is_array($request['generationConfig']['responseSchema'])
                && $request['generationConfig']['temperature'] === 0
                && $request['generationConfig']['seed'] === 42;
        });
    }

    public function test_http_500_after_bounded_retries_is_recorded_as_failed(): void
    {
        $this->withAuthToken();
        Http::fake(['*aiplatform.googleapis.com*' => Http::response('', 500)]);

        $extraction = app(GeminiNoticeEvidenceExtractor::class)->extract($this->notice());

        $this->assertSame(ExtractionStatus::Failed, $extraction->status);
        $this->assertNotNull($extraction->error_summary);
        $this->assertNull($extraction->claims);
    }

    public function test_empty_text_output_is_recorded_as_failed(): void
    {
        $this->withAuthToken();
        Http::fake(['*aiplatform.googleapis.com*' => Http::response($this->fixture('extraction-empty-text'), 200)]);

        $extraction = app(GeminiNoticeEvidenceExtractor::class)->extract($this->notice());

        $this->assertSame(ExtractionStatus::Failed, $extraction->status);
    }

    public function test_unparsable_json_output_is_recorded_as_failed(): void
    {
        $this->withAuthToken();
        Http::fake(['*aiplatform.googleapis.com*' => Http::response($this->fixture('extraction-bad-json'), 200)]);

        $extraction = app(GeminiNoticeEvidenceExtractor::class)->extract($this->notice());

        $this->assertSame(ExtractionStatus::Failed, $extraction->status);
    }

    public function test_missing_token_is_recorded_as_unavailable_without_a_request(): void
    {
        $this->withoutAuthToken();
        Http::fake();

        $extraction = app(GeminiNoticeEvidenceExtractor::class)->extract($this->notice());

        $this->assertSame(ExtractionStatus::Unavailable, $extraction->status);
        Http::assertNothingSent();
    }

    public function test_the_same_input_is_not_sent_to_the_model_twice(): void
    {
        $this->withAuthToken();
        Http::fake(['*aiplatform.googleapis.com*' => Http::response($this->fixture('extraction-success'), 200)]);

        $notice = $this->notice();
        app(GeminiNoticeEvidenceExtractor::class)->extract($notice);
        app(GeminiNoticeEvidenceExtractor::class)->extract($notice);

        Http::assertSentCount(1);
        $this->assertSame(1, NoticeExtraction::count());
    }

    public function test_an_extraction_cannot_be_mutated_afterward(): void
    {
        $this->withAuthToken();
        Http::fake(['*aiplatform.googleapis.com*' => Http::response($this->fixture('extraction-success'), 200)]);

        $extraction = app(GeminiNoticeEvidenceExtractor::class)->extract($this->notice());

        $this->expectException(LogicException::class);

        $extraction->update(['status' => ExtractionStatus::Failed]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\AiUsageRecorder;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\UnsafeVertexEndpointException;
use Modules\Intelligence\Services\VertexGeminiHttp;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Scoring\Extraction\GeminiStructuredClient;
use Tests\TestCase;

/**
 * CLA-779 (first slice): every extraction call of opportunities:evaluate is
 * recorded in ai_usage_events, so its cost shows in the backoffice AI costs page.
 * The transport is unchanged (still outside GeminiService, CLA-773 S5 exception).
 */
class GeminiStructuredClientUsageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/gemini-2.5-flash:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.url' => self::URL]);
    }

    private function fakeAuthToken(?string $token = 'fake-access-token'): void
    {
        $this->app->instance(GoogleServiceAccountAuthService::class, new class($token) extends GoogleServiceAccountAuthService
        {
            public function __construct(private readonly ?string $fakeToken) {}

            public function getAccessToken(): ?string
            {
                return $this->fakeToken;
            }
        });
    }

    /** @param array<string, mixed> $body */
    private function fakeResponse(array $body, int $status = 200): void
    {
        Http::fake(['europe-west1-aiplatform.googleapis.com/*' => Http::response($body, $status)]);
    }

    private const USAGE = [
        'promptTokenCount' => 1200,
        'candidatesTokenCount' => 300,
        'thoughtsTokenCount' => 50,
        'cachedContentTokenCount' => 100,
    ];

    public function test_a_successful_extraction_records_one_usage_event_with_tokens_and_cost(): void
    {
        $this->fakeAuthToken();
        $this->fakeResponse([
            'candidates' => [['content' => ['parts' => [['text' => '{"a":1}']]]]],
            'usageMetadata' => self::USAGE,
            'modelVersion' => 'gemini-2.5-flash',
        ]);

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Succeeded, $result->status);
        $event = AiUsageEvent::query()->sole();
        $this->assertSame(AiUsageRecorder::PROVIDER_GEMINI, $event->provider);
        $this->assertSame(AiFeature::OpportunityExtraction, $event->feature);
        $this->assertSame('opportunities', $event->module);
        $this->assertSame('gemini-2.5-flash', $event->model);
        $this->assertSame(AiUsageRecorder::STATUS_SUCCESS, $event->status);
        $this->assertSame(1200, $event->input_tokens);
        $this->assertSame(350, $event->output_tokens, 'output = candidates + thoughts, like the gate');
        $this->assertSame(100, $event->cached_input_tokens);
        $this->assertSame(50, $event->reasoning_tokens);
        $this->assertNull($event->error);
        $this->assertNotNull($event->latency_ms);
        $this->assertNotNull($event->estimated_cost, 'gemini-2.5-flash is priced, so the cost shows in the backoffice');
    }

    public function test_without_model_version_the_model_comes_from_the_endpoint(): void
    {
        $this->fakeAuthToken();
        $this->fakeResponse([
            'candidates' => [['content' => ['parts' => [['text' => '{"a":1}']]]]],
            'usageMetadata' => self::USAGE,
        ]);

        app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame('gemini-2.5-flash', AiUsageEvent::query()->sole()->model);
    }

    public function test_a_non_2xx_response_is_recorded_as_an_error_and_the_result_is_unchanged(): void
    {
        $this->fakeAuthToken();
        $this->fakeResponse(['error' => ['message' => 'secret body']], 400);

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Failed, $result->status);
        $event = AiUsageEvent::query()->sole();
        $this->assertSame(AiFeature::OpportunityExtraction, $event->feature);
        $this->assertSame(AiUsageRecorder::STATUS_ERROR, $event->status);
        $this->assertStringContainsString('http_400', (string) $event->error);
        $this->assertStringNotContainsString('secret body', (string) $event->error);
    }

    public function test_a_2xx_response_without_valid_json_is_an_error_that_keeps_its_tokens(): void
    {
        $this->fakeAuthToken();
        $this->fakeResponse([
            'candidates' => [['content' => ['parts' => [['text' => 'not json']]]]],
            'usageMetadata' => self::USAGE,
        ]);

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Failed, $result->status);
        $event = AiUsageEvent::query()->sole();
        $this->assertSame(AiUsageRecorder::STATUS_ERROR, $event->status);
        $this->assertSame('invalid_json', $event->error);
        $this->assertSame(1200, $event->input_tokens, 'the tokens were billed, so they are kept');
        $this->assertStringNotContainsString('not json', (string) $event->error);
    }

    public function test_a_missing_token_records_an_error_and_sends_nothing(): void
    {
        $this->fakeAuthToken(null);
        Http::fake();

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Unavailable, $result->status);
        Http::assertNothingSent();
        $event = AiUsageEvent::query()->sole();
        $this->assertSame(AiUsageRecorder::STATUS_ERROR, $event->status);
        $this->assertSame('missing_token', $event->error);
        $this->assertNull($event->input_tokens);
    }

    public function test_an_unsafe_endpoint_records_an_error_before_any_token(): void
    {
        $this->app->instance(VertexGeminiHttp::class, new class extends VertexGeminiHttp
        {
            public function endpoint(): string
            {
                throw new UnsafeVertexEndpointException('refused');
            }
        });
        $this->app->instance(GoogleServiceAccountAuthService::class, new class extends GoogleServiceAccountAuthService
        {
            public function getAccessToken(): ?string
            {
                throw new \LogicException('the token must not be fetched');
            }
        });
        Http::fake();

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Failed, $result->status);
        Http::assertNothingSent();
        $event = AiUsageEvent::query()->sole();
        $this->assertSame(AiUsageRecorder::STATUS_ERROR, $event->status);
        $this->assertSame('UnsafeVertexEndpointException: unsafe_endpoint', $event->error);
    }

    public function test_the_feature_belongs_to_the_opportunities_module_and_has_labels(): void
    {
        $this->assertSame('opportunities', AiFeature::OpportunityExtraction->module());

        foreach (['en', 'nl', 'fr', 'de'] as $locale) {
            $key = 'intelligence::ai_usage.features.opportunity_extraction';
            $this->assertNotSame($key, __($key, [], $locale), "missing {$locale} label");
        }
    }
}

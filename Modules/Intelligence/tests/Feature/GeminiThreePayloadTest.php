<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Tests\TestCase;

/**
 * CLA-729: generationConfig is shaped by the model actually called (Gemini >= 3 vs 2.x).
 */
final class GeminiThreePayloadTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/global/publishers/google/models/';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Cache::flush();
        Http::preventStrayRequests();

        $this->mock(GoogleServiceAccountAuthService::class, function ($mock): void {
            $mock->shouldReceive('getAccessToken')->andReturn('fake-token');
        });
    }

    private function service(string $model): GeminiService
    {
        config(['services.gemini.url' => self::BASE.$model.':generateContent']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"detected_locale":"nl","translations":{"en":"hi"}}']]]]]])]);

        return app(GeminiService::class);
    }

    /** @return array<string, mixed> */
    private function sentPayload(): array
    {
        $payload = null;
        Http::assertSent(function (Request $request) use (&$payload): bool {
            $payload = $request->data();

            return true;
        });

        return $payload;
    }

    public function test_a_model_named_only_in_the_query_does_not_reshape_the_payload(): void
    {
        // A deployed-endpoint URL names no model in its path; a model in the
        // query string is not the one called, so the payload stays as built.
        config(['services.gemini.url' => 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/endpoints/123:generateContent?route=/models/gemini-3.5-flash-lite:trace']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{}']]]]]])]);

        app(GeminiService::class)->generateText('p', ['temperature' => 0.2]);

        $this->assertSame(['temperature' => 0.2], $this->sentPayload()['generationConfig']);
    }

    public function test_generate_text_with_gemini_3_url_uses_minimal_thinking_and_drops_sampling(): void
    {
        $this->service('gemini-3.5-flash-lite')->generateText('p', ['response_mime_type' => 'application/json', 'temperature' => 0.2, 'topK' => 5, 'topP' => 0.9, 'top_k' => 5, 'top_p' => 0.9]);

        $this->assertSame(
            ['response_mime_type' => 'application/json', 'thinkingConfig' => ['thinkingLevel' => 'MINIMAL']],
            $this->sentPayload()['generationConfig'],
        );
    }

    public function test_generate_text_keeps_a_thinking_config_the_caller_set(): void
    {
        $this->service('gemini-3.5-flash-lite')->generateText('p', ['temperature' => 0.2, 'thinkingConfig' => ['thinkingLevel' => 'HIGH']]);

        $this->assertSame(['thinkingConfig' => ['thinkingLevel' => 'HIGH']], $this->sentPayload()['generationConfig']);
    }

    public function test_generate_text_with_gemini_2_url_is_unchanged(): void
    {
        $this->service('gemini-2.5-flash')->generateText('p');

        $this->assertSame(
            ['response_mime_type' => 'application/json', 'temperature' => 0.2],
            $this->sentPayload()['generationConfig'],
        );
    }

    public function test_unparseable_model_is_unchanged(): void
    {
        $this->service('fake')->generateText('p');

        $this->assertSame(
            ['response_mime_type' => 'application/json', 'temperature' => 0.2],
            $this->sentPayload()['generationConfig'],
        );
    }

    public function test_generate_text_with_empty_config_on_2x_sends_no_generation_config(): void
    {
        $this->service('gemini-2.5-flash')->generateText('p', []);

        $this->assertArrayNotHasKey('generationConfig', $this->sentPayload());
    }

    public function test_generate_content_model_argument_3x_wins_over_a_2x_url(): void
    {
        $this->service('gemini-2.5-flash')->generateContent('gemini-3.5-flash-lite', 'p', temperature: 0.3, maxTokens: 100);

        $this->assertSame(
            ['maxOutputTokens' => 100, 'thinkingConfig' => ['thinkingLevel' => 'MINIMAL']],
            $this->sentPayload()['generationConfig'],
        );
    }

    public function test_generate_content_3x_without_other_options_still_sends_only_thinking(): void
    {
        $this->service('gemini-2.5-flash')->generateContent('gemini-3.5-flash-lite', 'p');

        $this->assertSame(['thinkingConfig' => ['thinkingLevel' => 'MINIMAL']], $this->sentPayload()['generationConfig']);
    }

    public function test_generate_content_2x_model_keeps_temperature_and_has_no_thinking(): void
    {
        $this->service('gemini-3.5-flash-lite')->generateContent('gemini-2.5-flash', 'p', temperature: 0.3);

        $this->assertSame(['temperature' => 0.3], $this->sentPayload()['generationConfig']);
    }

    public function test_generate_content_2x_without_options_sends_no_generation_config(): void
    {
        $this->service('gemini-3.5-flash-lite')->generateContent('gemini-2.5-flash', 'p');

        $this->assertArrayNotHasKey('generationConfig', $this->sentPayload());
    }

    public function test_translate_and_detect_with_3x_url_uses_minimal_thinking(): void
    {
        config(['intelligence.ai.tasks.translation.model' => 'gemini-3.5-flash-lite']);
        config(['intelligence.ai.providers.gemini.models' => ['gemini-2.5-flash', 'gemini-2.5-pro', 'gemini-3.5-flash-lite']]);
        $result = $this->service('gemini-3.5-flash-lite')->translateAndDetect('hallo', ['en']);

        $this->assertSame('hi', $result['translations']['en']);
        $config = $this->sentPayload()['generationConfig'];
        $this->assertSame(['thinkingLevel' => 'MINIMAL'], $config['thinkingConfig']);
        $this->assertArrayNotHasKey('temperature', $config);
    }

    public function test_generate_structured_response_with_3x_url_uses_minimal_thinking(): void
    {
        $this->service('gemini-3.5-flash-lite')->generateStructuredResponse('p');

        $config = $this->sentPayload()['generationConfig'];
        $this->assertSame(['thinkingLevel' => 'MINIMAL'], $config['thinkingConfig']);
        $this->assertArrayNotHasKey('temperature', $config);
    }

    public function test_translate_batch_with_2x_url_sends_no_generation_config(): void
    {
        $this->service('gemini-2.5-flash')->translateBatch(['hallo'], 'en');

        $this->assertArrayNotHasKey('generationConfig', $this->sentPayload());
    }

    public function test_usage_still_records_the_called_model_for_3x(): void
    {
        $this->service('gemini-2.5-flash')->generateContent('gemini-3.5-flash-lite', 'p');

        $this->assertSame('gemini-3.5-flash-lite', AiUsageEvent::query()->sole()->model);
    }

    public function test_missing_endpoint_still_fails_closed(): void
    {
        config(['services.gemini.url' => '']);
        Http::fake();

        $this->assertNull(app(GeminiService::class)->generateStructuredResponse('p') ?: null);
        Http::assertNothingSent();
    }
}

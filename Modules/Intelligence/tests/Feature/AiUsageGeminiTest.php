<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\GeminiProviderException;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Tests\TestCase;

/**
 * CLA-703: GeminiService::sendRequest() records exactly one usage event per call outcome.
 */
final class AiUsageGeminiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/l/publishers/google/models/gemini-fake-1:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.url' => self::URL]);
        Sleep::fake();
        Cache::flush();
        Http::preventStrayRequests();

        $this->mock(GoogleServiceAccountAuthService::class, function ($mock): void {
            $mock->shouldReceive('getAccessToken')->andReturn('fake-token');
        });
    }

    private function answer(string $text, array $usage = [], ?string $modelVersion = null): array
    {
        return array_filter([
            'candidates' => [['content' => ['parts' => [['text' => $text]]]]],
            'usageMetadata' => $usage ?: null,
            'modelVersion' => $modelVersion,
        ]);
    }

    public function test_success_records_tokens_with_thoughts_in_output_model_and_latency(): void
    {
        Http::fake([self::URL => Http::response($this->answer('{"a":1}', [
            'promptTokenCount' => 100,
            'candidatesTokenCount' => 40,
            'thoughtsTokenCount' => 60,
            'cachedContentTokenCount' => 7,
        ], 'gemini-2.5-flash-001'))]);

        $result = app(GeminiService::class)->analyzeEmployee(['x' => 1]);

        $this->assertSame(['a' => 1], $result);
        $event = AiUsageEvent::query()->sole();
        $this->assertSame('gemini', $event->provider);
        $this->assertSame('gemini-2.5-flash-001', $event->model);
        $this->assertSame(AiFeature::EmployeeAnalysis, $event->feature);
        $this->assertSame('performance', $event->module);
        $this->assertSame(100, $event->input_tokens);
        $this->assertSame(100, $event->output_tokens);
        $this->assertSame(60, $event->reasoning_tokens);
        $this->assertSame(7, $event->cached_input_tokens);
        $this->assertSame('success', $event->status);
        $this->assertNull($event->error);
        $this->assertFalse($event->cache_hit);
        $this->assertNotNull($event->latency_ms);
    }

    public function test_model_falls_back_to_the_url_and_unattributed_feature(): void
    {
        Http::fake([self::URL => Http::response($this->answer('ok', ['promptTokenCount' => 1, 'candidatesTokenCount' => 2]))]);

        app(GeminiService::class)->generateText('prompt');

        $event = AiUsageEvent::query()->sole();
        $this->assertSame('gemini-fake-1', $event->model);
        $this->assertSame(AiFeature::Unattributed, $event->feature);
        $this->assertSame(2, $event->output_tokens);
        $this->assertNull($event->reasoning_tokens);
    }

    public function test_http_error_records_one_error_row_and_still_throws(): void
    {
        Http::fake([self::URL => Http::response('boom', 500)]);

        try {
            app(GeminiService::class)->generateText('prompt', feature: AiFeature::MaterialBrain);
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException) {
        }

        $event = AiUsageEvent::query()->sole();
        $this->assertSame('error', $event->status);
        $this->assertSame(AiFeature::MaterialBrain, $event->feature);
        $this->assertNull($event->input_tokens);
        $this->assertNull($event->output_tokens);
        $this->assertSame('GeminiProviderException: http_500', $event->error);
    }

    public function test_structured_response_still_returns_empty_array_on_failure_and_records_error(): void
    {
        Http::fake([self::URL => Http::response('boom', 500)]);

        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('prompt', AiFeature::CashFlowWatchdog));

        $this->assertSame(AiFeature::CashFlowWatchdog, AiUsageEvent::query()->sole()->feature);
    }

    public function test_retried_connection_error_records_only_the_final_outcome(): void
    {
        Http::fake([self::URL => Http::sequence()
            ->pushFailedConnection('blip')
            ->push($this->answer('ok', ['promptTokenCount' => 5, 'candidatesTokenCount' => 6]))]);

        app(GeminiService::class)->generateText('prompt');

        $event = AiUsageEvent::query()->sole();
        $this->assertSame('success', $event->status);
        $this->assertSame(5, $event->input_tokens);
    }

    public function test_connection_error_after_the_retry_records_one_error_row(): void
    {
        Http::fake([self::URL => Http::sequence()->pushFailedConnection('down')->pushFailedConnection('down')]);

        try {
            app(GeminiService::class)->generateText('prompt');
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException) {
        }

        $event = AiUsageEvent::query()->sole();
        $this->assertSame('error', $event->status);
        $this->assertNull($event->output_tokens);
    }

    public function test_missing_token_records_an_error_row(): void
    {
        $this->mock(GoogleServiceAccountAuthService::class, function ($mock): void {
            $mock->shouldReceive('getAccessToken')->andReturn(null);
        });
        Http::fake();

        try {
            app(GeminiService::class)->generateText('prompt');
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException) {
        }

        $this->assertSame('error', AiUsageEvent::query()->sole()->status);
        Http::assertNothingSent();
    }

    public function test_empty_endpoint_sends_nothing_and_records_missing_endpoint(): void
    {
        config(['services.gemini.url' => '']);
        Http::fake();

        try {
            app(GeminiService::class)->generateText('prompt', feature: AiFeature::MaterialBrain);
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException) {
        }

        Http::assertNothingSent();
        $event = AiUsageEvent::query()->sole();
        $this->assertSame('error', $event->status);
        $this->assertNull($event->model);
        $this->assertSame('GeminiProviderException: missing_endpoint', $event->error);
    }

    public function test_a_200_without_answer_text_records_one_error_row_keeping_tokens(): void
    {
        Http::fake([self::URL => Http::response(['candidates' => [['finishReason' => 'SAFETY']], 'usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 3]])]);

        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('prompt'));

        $event = AiUsageEvent::query()->sole();
        $this->assertSame('error', $event->status);
        $this->assertSame(12, $event->input_tokens);
        $this->assertSame(3, $event->output_tokens);
        $this->assertSame('GeminiProviderException: no_answer_text', $event->error);
    }

    public function test_provider_exception_messages_are_never_stored(): void
    {
        Http::fake(fn () => throw new ConnectionException('LEAK-MARKER-42'));

        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('prompt'));

        $this->assertSame('GeminiProviderException: transport', AiUsageEvent::query()->sole()->error);
    }

    public function test_a_failing_recorder_does_not_break_the_feature(): void
    {
        Http::fake([self::URL => Http::response($this->answer('{"a":1}', ['promptTokenCount' => 1]))]);
        AiUsageEvent::creating(function (): never {
            throw new \RuntimeException('insert failed');
        });

        try {
            $result = app(GeminiService::class)->generateStructuredResponse('prompt');
        } finally {
            AiUsageEvent::flushEventListeners();
        }

        $this->assertSame(['a' => 1], $result);
    }

    public function test_a_failing_recorder_and_failing_warning_log_do_not_break_the_feature(): void
    {
        Http::fake([self::URL => Http::response($this->answer('{"a":1}', ['promptTokenCount' => 1]))]);
        Log::shouldReceive('warning')->andThrow(new \RuntimeException('disk full'));
        AiUsageEvent::creating(function (): never {
            throw new \RuntimeException('insert failed');
        });

        try {
            $result = app(GeminiService::class)->generateText('prompt');
        } finally {
            AiUsageEvent::flushEventListeners();
        }

        $this->assertSame('{"a":1}', $result);
    }

    public function test_a_200_with_empty_answer_text_records_an_error_row_and_returns_it_unchanged(): void
    {
        Http::fake([self::URL => Http::response($this->answer('', ['promptTokenCount' => 5, 'candidatesTokenCount' => 0]))]);

        $this->assertSame('', app(GeminiService::class)->generateText('prompt'));

        $event = AiUsageEvent::query()->sole();
        $this->assertSame('error', $event->status);
        $this->assertSame(5, $event->input_tokens);
        $this->assertSame('GeminiProviderException: no_answer_text', $event->error);
    }

    public function test_translation_provider_call_is_attributed_to_translation(): void
    {
        Http::fake(['https://europe-west1-aiplatform.googleapis.com/*' => Http::response($this->answer('{"detected_locale":"nl","translations":{"en":"Hello"}}', ['promptTokenCount' => 3, 'candidatesTokenCount' => 4]))]);

        app(GeminiService::class)->translateAndDetect('Hallo', ['en']);

        $event = AiUsageEvent::query()->sole();
        $this->assertSame(AiFeature::Translation, $event->feature);
        $this->assertFalse($event->cache_hit);
    }

    public function test_translation_cache_hit_records_cache_hit_row_without_tokens(): void
    {
        Http::fake(['https://europe-west1-aiplatform.googleapis.com/*' => Http::response($this->answer('{"detected_locale":"nl","translations":{"en":"Hello"}}', ['promptTokenCount' => 3, 'candidatesTokenCount' => 4]))]);
        $service = app(GeminiService::class);

        $service->translateAndDetect('Hallo', ['en']);
        $service->translateAndDetect('Hallo', ['en']);

        $this->assertSame(2, AiUsageEvent::query()->count());
        $hit = AiUsageEvent::query()->where('cache_hit', true)->sole();
        $this->assertSame(AiFeature::Translation, $hit->feature);
        $this->assertSame('success', $hit->status);
        $this->assertNull($hit->input_tokens);
        $this->assertNull($hit->output_tokens);
        Http::assertSentCount(1);
    }

    public function test_batch_translation_records_its_feature_and_cache_hits(): void
    {
        Http::fake(['https://europe-west1-aiplatform.googleapis.com/*' => Http::response($this->answer('{"translations":{"1":"Hello"}}', ['promptTokenCount' => 3, 'candidatesTokenCount' => 4]))]);
        $service = app(GeminiService::class);

        $service->translateBatch(['Hallo'], 'en');
        $service->translateBatch(['Hallo'], 'en');

        $this->assertSame(AiFeature::TranslationBatch, AiUsageEvent::query()->where('cache_hit', false)->sole()->feature);
        $this->assertSame(AiFeature::TranslationBatch, AiUsageEvent::query()->where('cache_hit', true)->sole()->feature);
    }

    public function test_analyze_project_and_media_metadata_record_their_features(): void
    {
        Http::fake([self::URL => Http::response($this->answer('{}', ['promptTokenCount' => 1, 'candidatesTokenCount' => 1]))]);
        $service = app(GeminiService::class);

        $service->analyzeProject(['a' => 1], (object) ['locale' => 'nl']);
        $service->generateMediaMetadata(['title' => 't'], null, null, ['nl']);

        $this->assertEqualsCanonicalizing(
            [AiFeature::ProjectAudit, AiFeature::GalleryMetadata],
            AiUsageEvent::query()->get()->pluck('feature')->all(),
        );
    }

    public function test_no_prompt_or_answer_text_is_stored(): void
    {
        Http::fake([self::URL => Http::response($this->answer('SECRET-ANSWER', ['promptTokenCount' => 1]))]);

        app(GeminiService::class)->generateText('SECRET-PROMPT');

        $this->assertStringNotContainsString('SECRET', json_encode(AiUsageEvent::query()->sole()->getAttributes()));
    }
}

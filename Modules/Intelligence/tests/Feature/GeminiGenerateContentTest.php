<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Modules\Intelligence\Exceptions\GeminiProviderException;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Tests\TestCase;

/**
 * CLA-702: GeminiService::generateText() is the single Gemini call point.
 */
final class GeminiGenerateContentTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://europe-west1-aiplatform.googleapis.com/v1/models/fake:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.url' => self::URL]);
        Sleep::fake();
        Http::preventStrayRequests();

        $this->mock(GoogleServiceAccountAuthService::class, function ($mock): void {
            $mock->shouldReceive('getAccessToken')->andReturn('fake-token');
        });
    }

    private function answer(string $text): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]];
    }

    public function test_connection_error_is_retried_once_then_succeeds(): void
    {
        Http::fake([self::URL => Http::sequence()
            ->pushFailedConnection('cURL error 28')
            ->push($this->answer('hello'))]);

        $text = app(GeminiService::class)->generateText('prompt');

        $this->assertSame('hello', $text);
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_connection_error_twice_throws_after_exactly_two_requests(): void
    {
        Http::fake([self::URL => Http::sequence()
            ->pushFailedConnection('down')
            ->pushFailedConnection('down')
            ->push($this->answer('never reached'))]);

        try {
            app(GeminiService::class)->generateText('prompt');
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException $e) {
            $this->assertStringContainsString('Gemini request failed', $e->getMessage());
        }

        Http::assertSentCount(2);
    }

    public function test_http_500_is_not_retried(): void
    {
        Http::fake([self::URL => Http::response('boom', 500)]);

        try {
            app(GeminiService::class)->generateText('prompt');
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException $e) {
            $this->assertSame('Gemini request failed with HTTP 500.', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_request_shape_default_config_and_no_system_instruction(): void
    {
        Http::fake([self::URL => Http::response($this->answer('{}'))]);

        app(GeminiService::class)->generateText('the prompt');

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === self::URL
                && $request->hasHeader('Authorization', 'Bearer fake-token')
                && $body['contents'] === [['role' => 'user', 'parts' => [['text' => 'the prompt']]]]
                && $body['generationConfig'] === ['response_mime_type' => 'application/json', 'temperature' => 0.2]
                && ! array_key_exists('system_instruction', $body);
        });
    }

    public function test_custom_generation_config_and_system_instruction_are_sent_verbatim(): void
    {
        Http::fake([self::URL => Http::response($this->answer('plain'))]);

        $text = app(GeminiService::class)->generateText('p', ['temperature' => 0.1, 'topK' => 10], 'be strict');

        $this->assertSame('plain', $text);
        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $body['generationConfig'] === ['temperature' => 0.1, 'topK' => 10]
                && $body['system_instruction'] === ['parts' => [['text' => 'be strict']]];
        });
    }

    public function test_missing_answer_text_returns_null(): void
    {
        Http::fake([self::URL => Http::response(['candidates' => []])]);

        $this->assertNull(app(GeminiService::class)->generateText('p'));
    }

    public function test_missing_token_throws_without_sending_a_request(): void
    {
        $this->mock(GoogleServiceAccountAuthService::class, function ($mock): void {
            $mock->shouldReceive('getAccessToken')->andReturn(null);
        });

        try {
            app(GeminiService::class)->generateText('p');
            $this->fail('Expected GeminiProviderException.');
        } catch (GeminiProviderException $e) {
            $this->assertSame('Gemini access token could not be obtained.', $e->getMessage());
            $this->assertSame(GeminiProviderException::MISSING_TOKEN, $e->getCode());
        }

        Http::assertNothingSent();
    }
}

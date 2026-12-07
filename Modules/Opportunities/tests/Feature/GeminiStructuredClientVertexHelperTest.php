<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\VertexGeminiHttp;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Scoring\Extraction\GeminiStructuredClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-732 S1 — GeminiStructuredClient reads the endpoint and builds its
 * request through VertexGeminiHttp (no redirects), keeping its retry chain.
 */
class GeminiStructuredClientVertexHelperTest extends TestCase
{
    // CLA-779: the client now records every call in ai_usage_events.
    use RefreshDatabase;

    private const URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent';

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

    public function test_the_endpoint_comes_from_the_helper_and_the_response_is_parsed(): void
    {
        $this->withAuthToken();
        $this->app->instance(VertexGeminiHttp::class, new class extends VertexGeminiHttp
        {
            public function endpoint(): string
            {
                return 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/helper-model:generateContent';
            }
        });
        config(['services.gemini.url' => 'https://config.example.test/should-not-be-used']);
        Http::fake(['europe-west1-aiplatform.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => '{"a":1}']]]]],
        ], 200)]);

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Succeeded, $result->status);
        $this->assertSame('helper-model', $result->modelIdentifier);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'helper-model'));
    }

    public function test_a_redirect_is_not_followed_and_is_recorded_as_failed(): void
    {
        $this->withAuthToken();
        config(['services.gemini.url' => self::URL]);
        Http::fake([
            'europe-west1-aiplatform.googleapis.com/*' => Http::response('', 302, ['Location' => 'https://evil.example.test/x']),
            'evil.example.test/*' => Http::response('leaked', 200),
        ]);

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Failed, $result->status);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.example.test'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'http scheme' => ['http://europe-west1-aiplatform.googleapis.com/v1/x:generateContent'],
            'foreign host' => ['https://evil.example/v1/x:generateContent'],
            'lookalike suffix host' => ['https://europe-west1-aiplatform.googleapis.com.evil.example/v1/x:generateContent'],
            'userinfo' => ['https://user:pw@europe-west1-aiplatform.googleapis.com/v1/x:generateContent'],
            'explicit port' => ['https://europe-west1-aiplatform.googleapis.com:8443/v1/x:generateContent'],
            'empty' => [''],
        ];
    }

    #[DataProvider('unsafeUrls')]
    public function test_an_unsafe_endpoint_is_refused_as_a_failed_result_without_sending_anything(string $url): void
    {
        $this->withAuthToken();
        config(['services.gemini.url' => $url]);
        Http::fake();

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Failed, $result->status);
        $this->assertStringNotContainsString('evil.example', (string) json_encode($result));
        Http::assertNothingSent();
    }

    public function test_a_wrong_region_google_host_is_still_called(): void
    {
        $this->withAuthToken();
        config(['services.gemini.url' => 'https://us-central1-aiplatform.googleapis.com/v1/projects/p/locations/us-central1/publishers/google/models/m:generateContent']);
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => '{"a":1}']]]]],
        ], 200)]);

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Succeeded, $result->status);
        Http::assertSentCount(1);
    }

    #[DataProvider('unsafeUrls')]
    public function test_an_unsafe_endpoint_is_refused_before_the_token_is_fetched(string $url): void
    {
        $auth = \Mockery::mock(GoogleServiceAccountAuthService::class);
        $auth->shouldNotReceive('getAccessToken');
        $this->app->instance(GoogleServiceAccountAuthService::class, $auth);
        config(['services.gemini.url' => $url]);
        Http::fake();

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Failed, $result->status);
        Http::assertNothingSent();
    }

    public function test_a_redirect_with_a_valid_looking_body_is_a_failure_not_a_success(): void
    {
        $this->withAuthToken();
        config(['services.gemini.url' => self::URL]);
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => '{"a":1}']]]]],
        ], 302, ['Location' => 'https://evil.example.test/x'])]);

        $result = app(GeminiStructuredClient::class)->generate('sys', 'user', []);

        $this->assertSame(ExtractionStatus::Failed, $result->status);
        $this->assertStringContainsString('HTTP 302', (string) $result->errorSummary);
    }
}

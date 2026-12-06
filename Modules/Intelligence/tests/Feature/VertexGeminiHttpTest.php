<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Services\UnsafeVertexEndpointException;
use Modules\Intelligence\Services\VertexGeminiHttp;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-732 — every Bearer call to Vertex goes through VertexGeminiHttp: it
 * never follows a redirect (S1) and only warns when a valid Google https
 * host is not europe-west1 (S2); unsafe hosts are refused (S6, see
 * VertexGeminiUnsafeEndpointTest).
 */
class VertexGeminiHttpTest extends TestCase
{
    private const EU_URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/gemini:generateContent';

    public function test_the_request_never_follows_a_redirect(): void
    {
        Http::fake([
            'europe-west1-aiplatform.googleapis.com/*' => Http::response('', 302, ['Location' => 'https://evil.example.test/steal']),
            'evil.example.test/*' => Http::response('leaked', 200),
        ]);

        $response = app(VertexGeminiHttp::class)->request('secret-token')->post(self::EU_URL, ['a' => 1]);

        $this->assertSame(302, $response->status());
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.example.test'));
    }

    public function test_the_request_carries_the_bearer_token(): void
    {
        Http::fake(['*' => Http::response('{}', 200)]);

        app(VertexGeminiHttp::class)->request('secret-token')->post(self::EU_URL, []);

        Http::assertSent(fn (Request $request): bool => $request->header('Authorization') === ['Bearer secret-token']);
    }

    public function test_the_valid_europe_west1_https_endpoint_is_returned_without_a_warning(): void
    {
        config(['services.gemini.url' => self::EU_URL]);
        Log::spy();

        $this->assertSame(self::EU_URL, app(VertexGeminiHttp::class)->endpoint());

        Log::shouldNotHaveReceived('warning');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonCompliantUrls(): array
    {
        return [
            'us-central1' => ['https://us-central1-aiplatform.googleapis.com/v1/projects/p/locations/us-central1/publishers/google/models/m:generateContent'],
            'europe-west2' => ['https://europe-west2-aiplatform.googleapis.com/v1/projects/p/locations/europe-west2/publishers/google/models/m:generateContent'],
            'europe-west6' => ['https://europe-west6-aiplatform.googleapis.com/v1/projects/p/locations/europe-west6/publishers/google/models/m:generateContent'],
        ];
    }

    #[DataProvider('nonCompliantUrls')]
    public function test_a_google_https_host_in_another_region_logs_one_warning_and_is_still_returned(string $url): void
    {
        config(['services.gemini.url' => $url]);
        Log::spy();

        $this->assertSame($url, app(VertexGeminiHttp::class)->endpoint());

        Log::shouldHaveReceived('warning')->once();
    }

    public function test_a_missing_config_value_is_refused(): void
    {
        config(['services.gemini.url' => null]);

        $this->expectException(UnsafeVertexEndpointException::class);

        app(VertexGeminiHttp::class)->endpoint();
    }

    public function test_the_warning_context_carries_only_host_and_scheme(): void
    {
        $url = 'https://us-central1-aiplatform.googleapis.com/v1/x:generateContent?key=secret-query-xyz';
        config(['services.gemini.url' => $url]);

        $captured = null;
        Log::shouldReceive('warning')->once()->andReturnUsing(function (string $message, array $context = []) use (&$captured): void {
            $captured = $message.' '.json_encode($context);
        });

        app(VertexGeminiHttp::class)->endpoint();

        $this->assertStringContainsString('us-central1-aiplatform.googleapis.com', (string) $captured);
        $this->assertStringContainsString('https', (string) $captured);
        $this->assertStringNotContainsString('secret-query-xyz', (string) $captured);
        $this->assertStringNotContainsString('generateContent', (string) $captured);
    }

    public function test_the_warning_never_contains_a_token(): void
    {
        config(['services.gemini.url' => 'https://us-central1-aiplatform.googleapis.com/v1/x']);

        $captured = null;
        Log::shouldReceive('warning')->once()->andReturnUsing(function (string $message, array $context = []) use (&$captured): void {
            $captured = $message.' '.json_encode($context);
        });

        $helper = app(VertexGeminiHttp::class);
        $helper->request('token-abc-123');
        $helper->endpoint();

        $this->assertStringNotContainsString('token-abc-123', (string) $captured);
    }
}

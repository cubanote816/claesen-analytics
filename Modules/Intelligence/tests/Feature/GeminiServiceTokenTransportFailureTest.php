<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Services\GeminiService;
use Tests\TestCase;

/**
 * CLA-737 S1 — a transport failure in the real auth service never escapes GeminiService.
 */
class GeminiServiceTokenTransportFailureTest extends TestCase
{
    // GeminiService records an ai_usage_events row for the failed call; without the
    // transaction wrapper that row is committed and leaks into later tests.
    use RefreshDatabase;

    private const URL = 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent';

    private string $credentialsPath;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('google_service_account_access_token');

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        $this->credentialsPath = tempnam(sys_get_temp_dir(), 'sa');
        file_put_contents($this->credentialsPath, json_encode([
            'client_email' => 'svc@example.test',
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.example.test/token',
        ]));
        config([
            'services.gemini.service_account_path' => $this->credentialsPath,
            'services.gemini.url' => self::URL,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->credentialsPath);
        Cache::forget('google_service_account_access_token');

        parent::tearDown();
    }

    public function test_a_token_transport_failure_makes_gemini_service_return_its_fallback(): void
    {
        Http::fake(['oauth2.example.test/*' => fn () => throw new ConnectionException('secret-transport-xyz')]);
        Log::spy();

        $this->assertSame([], app(GeminiService::class)->generateStructuredResponse('prompt'));
    }
}

<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Tests\TestCase;

/**
 * CLA-780 S6: the OAuth allowance in the translation job's time budget is only true if the
 * token request itself cannot take longer than that allowance.
 */
final class GoogleServiceAccountAuthTimeoutTest extends TestCase
{
    use RefreshDatabase;

    private ?string $credentialsPath = null;

    protected function tearDown(): void
    {
        if ($this->credentialsPath !== null && is_file($this->credentialsPath)) {
            unlink($this->credentialsPath);
        }
        Cache::forget('google_service_account_access_token');

        parent::tearDown();
    }

    public function test_the_token_exchange_request_has_an_explicit_timeout_equal_to_the_budget_allowance(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $this->credentialsPath = tempnam(sys_get_temp_dir(), 'sa');
        file_put_contents($this->credentialsPath, json_encode([
            'client_email' => 'svc@example.test',
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.example.test/token',
        ]));
        config(['services.gemini.service_account_path' => $this->credentialsPath]);
        Cache::forget('google_service_account_access_token');

        $options = null;
        Http::fake(function ($request, $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(['access_token' => 'tok']);
        });

        $this->assertSame('tok', app(GoogleServiceAccountAuthService::class)->getAccessToken());

        $this->assertSame(GoogleServiceAccountAuthService::TOKEN_TIMEOUT_SECONDS, $options['timeout'] ?? null);
    }
}

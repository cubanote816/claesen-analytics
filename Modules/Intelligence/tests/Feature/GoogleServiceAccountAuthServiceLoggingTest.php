<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Tests\TestCase;

/**
 * CLA-732 S4 — a failed token exchange logs only the HTTP status, never the
 * response body.
 */
class GoogleServiceAccountAuthServiceLoggingTest extends TestCase
{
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
        config(['services.gemini.service_account_path' => $this->credentialsPath]);
    }

    protected function tearDown(): void
    {
        @unlink($this->credentialsPath);
        Cache::forget('google_service_account_access_token');

        parent::tearDown();
    }

    public function test_a_failed_token_exchange_logs_the_status_and_never_the_body(): void
    {
        Http::fake(['oauth2.example.test/*' => Http::response('{"error":"secret-body-xyz"}', 400)]);

        $logged = [];
        Log::shouldReceive('error')->andReturnUsing(function (string $message, array $context = []) use (&$logged): void {
            $logged[] = ['message' => $message, 'context' => $context];
        });

        $token = app(GoogleServiceAccountAuthService::class)->getAccessToken();

        $this->assertNull($token);
        $this->assertCount(1, $logged);
        $this->assertSame(['status' => 400], $logged[0]['context']);
        $this->assertStringNotContainsString('secret-body-xyz', json_encode($logged));
    }

    public function test_a_successful_exchange_returns_the_token_and_logs_nothing(): void
    {
        Http::fake(['oauth2.example.test/*' => Http::response(['access_token' => 'tok-1'], 200)]);
        Log::spy();

        $this->assertSame('tok-1', app(GoogleServiceAccountAuthService::class)->getAccessToken());

        Log::shouldNotHaveReceived('error');
    }

    private function captureErrors(array &$logged): void
    {
        Log::shouldReceive('error')->andReturnUsing(function (string $message, array $context = []) use (&$logged): void {
            $logged[] = ['message' => $message, 'context' => $context];
        });
    }

    public function test_a_transport_failure_returns_null_logs_only_the_class_and_is_not_cached(): void
    {
        $requests = 0;
        Http::fake(['oauth2.example.test/*' => function () use (&$requests): never {
            $requests++;

            throw new ConnectionException('secret-transport-xyz');
        }]);

        $logged = [];
        $this->captureErrors($logged);

        $service = app(GoogleServiceAccountAuthService::class);

        $this->assertNull($service->getAccessToken());
        $this->assertCount(1, $logged);
        $this->assertSame('GoogleServiceAccountAuthService: token exchange transport failure.', $logged[0]['message']);
        $this->assertSame(['exception' => ConnectionException::class], $logged[0]['context']);
        $this->assertStringNotContainsString('secret-transport-xyz', json_encode($logged));

        $this->assertNull($service->getAccessToken());
        $this->assertSame(2, $requests, 'a failed token must not be cached');
    }

    public function test_a_successful_token_is_cached(): void
    {
        Http::fake(['oauth2.example.test/*' => Http::response(['access_token' => 'tok-1'], 200)]);

        $service = app(GoogleServiceAccountAuthService::class);

        $this->assertSame('tok-1', $service->getAccessToken());
        $this->assertSame('tok-1', $service->getAccessToken());
        Http::assertSentCount(1);
    }

    public function test_a_failed_status_is_not_cached(): void
    {
        Http::fake(['oauth2.example.test/*' => Http::response('x', 500)]);
        Log::spy();

        $service = app(GoogleServiceAccountAuthService::class);
        $this->assertNull($service->getAccessToken());
        $this->assertNull($service->getAccessToken());

        Http::assertSentCount(2);
    }

    public function test_the_missing_file_log_does_not_include_the_path(): void
    {
        config(['services.gemini.service_account_path' => '/tmp/secret-path-xyz/missing.json']);
        Http::fake();

        $logged = [];
        $this->captureErrors($logged);

        $this->assertNull(app(GoogleServiceAccountAuthService::class)->getAccessToken());
        $this->assertCount(1, $logged);
        $this->assertSame(['configured' => true], $logged[0]['context']);
        $this->assertStringNotContainsString('secret-path-xyz', json_encode($logged));
        Http::assertNothingSent();
    }

    public function test_the_missing_file_log_reports_an_unconfigured_path(): void
    {
        config(['services.gemini.service_account_path' => null]);

        $logged = [];
        $this->captureErrors($logged);

        $this->assertNull(app(GoogleServiceAccountAuthService::class)->getAccessToken());
        $this->assertSame(['configured' => false], $logged[0]['context']);
    }

    private function writeCredentials(array $overrides, string $suffix = ''): void
    {
        $base = json_decode((string) file_get_contents($this->credentialsPath), true);
        $path = tempnam(sys_get_temp_dir(), 'sa'.$suffix);
        file_put_contents($path, json_encode(array_merge($base, $overrides)));
        @unlink($this->credentialsPath);
        $this->credentialsPath = $path;
        config(['services.gemini.service_account_path' => $path]);
    }

    private function allowCacheForget(): void
    {
        Cache::shouldReceive('forget')->zeroOrMoreTimes()->andReturn(true);
    }

    public function test_a_cache_write_failure_still_returns_the_token_and_never_leaks_it(): void
    {
        Http::fake(['oauth2.example.test/*' => Http::response(['access_token' => 'secret-token-xyz'], 200)]);
        $this->allowCacheForget();
        Cache::shouldReceive('get')->once()->andReturn(null);
        Cache::shouldReceive('put')->once()->andThrow(new \RuntimeException('insert secret-token-xyz'));

        $logged = [];
        $this->captureErrors($logged);

        $this->assertSame('secret-token-xyz', app(GoogleServiceAccountAuthService::class)->getAccessToken());
        $this->assertCount(1, $logged);
        $this->assertSame(['exception' => \RuntimeException::class], $logged[0]['context']);
        $this->assertStringNotContainsString('secret-token-xyz', json_encode($logged));
    }

    public function test_a_cache_read_failure_is_a_miss_and_the_token_is_minted(): void
    {
        Http::fake(['oauth2.example.test/*' => Http::response(['access_token' => 'tok-r'], 200)]);
        $this->allowCacheForget();
        Cache::shouldReceive('get')->once()->andThrow(new \RuntimeException('read secret-token-xyz'));
        Cache::shouldReceive('put')->once()->andReturn(true);

        $logged = [];
        $this->captureErrors($logged);

        $this->assertSame('tok-r', app(GoogleServiceAccountAuthService::class)->getAccessToken());
        $this->assertCount(1, $logged);
        $this->assertSame(['exception' => \RuntimeException::class], $logged[0]['context']);
        $this->assertStringNotContainsString('secret-token-xyz', json_encode($logged));
    }

    public function test_an_invalid_private_key_is_contained_and_logs_only_the_class(): void
    {
        $this->writeCredentials(['private_key' => 'not-a-pem'], '-secret-path-xyz');
        Http::fake();

        $logged = [];
        $this->captureErrors($logged);

        $this->assertNull(app(GoogleServiceAccountAuthService::class)->getAccessToken());
        $this->assertCount(1, $logged);
        $this->assertArrayHasKey('exception', $logged[0]['context']);
        $this->assertStringNotContainsString('secret-path-xyz', json_encode($logged));
        $this->assertStringNotContainsString('not-a-pem', json_encode($logged));
        Http::assertNothingSent();
    }

    public function test_an_array_private_key_type_error_is_contained(): void
    {
        $this->writeCredentials(['private_key' => ['x']]);
        Http::fake();

        $logged = [];
        $this->captureErrors($logged);

        $this->assertNull(app(GoogleServiceAccountAuthService::class)->getAccessToken());
        $this->assertCount(1, $logged);
        $this->assertSame(['exception' => \TypeError::class], $logged[0]['context']);
    }

    public function test_an_array_access_token_returns_null_and_is_not_cached(): void
    {
        Http::fake(['oauth2.example.test/*' => Http::response(['access_token' => ['a']], 200)]);
        Log::spy();

        $service = app(GoogleServiceAccountAuthService::class);
        $this->assertNull($service->getAccessToken());
        $this->assertNull($service->getAccessToken());
        Http::assertSentCount(2);
    }

    public function test_a_null_mint_is_never_put_into_the_cache(): void
    {
        Http::fake(['oauth2.example.test/*' => Http::response('x', 500)]);
        Log::spy();
        $this->allowCacheForget();
        Cache::shouldReceive('get')->andReturn(null);
        Cache::shouldReceive('put')->never();

        $this->assertNull(app(GoogleServiceAccountAuthService::class)->getAccessToken());
    }
}

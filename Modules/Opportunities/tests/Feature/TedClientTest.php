<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Services\TedClient;
use Modules\Opportunities\Support\TedCpvScope;
use Tests\TestCase;

/**
 * CLA-412 Work Unit 1 — the TED Search API client speaks HTTP only: it sends
 * the documented request shape and retries with bounded exponential backoff
 * on 429/5xx, but never retries a non-429 client error and never retries
 * forever. All assertions run against fixtures; no live network call.
 */
class TedClientTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/ted';

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(self::FIXTURES."/{$name}.json"), true);
    }

    public function test_successful_search_returns_decoded_notices(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response($this->fixture('search-success'), 200),
        ]);

        $result = (new TedClient)->search('classification-cpv=34928510', ['publication-number'], 50, 'ACTIVE');

        $this->assertSame(3, $result['totalNoticeCount']);
        $this->assertCount(3, $result['notices']);
        $this->assertSame('331891-2016', $result['notices'][0]['publication-number']);
    }

    public function test_client_retries_after_rate_limiting_then_succeeds(): void
    {
        Http::fakeSequence()
            ->push($this->fixture('search-rate-limited'), 429)
            ->push($this->fixture('search-success'), 200);

        $result = (new TedClient)->search('classification-cpv=34928510', ['publication-number'], 50, 'ACTIVE');

        $this->assertSame(3, $result['totalNoticeCount']);
        Http::assertSentCount(2);
    }

    public function test_client_fails_after_bounded_retries_on_persistent_server_error(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response($this->fixture('search-server-error'), 500),
        ]);

        $this->expectException(RequestException::class);

        try {
            (new TedClient)->search('classification-cpv=34928510', ['publication-number'], 50, 'ACTIVE');
        } finally {
            Http::assertSentCount(TedClient::MAX_ATTEMPTS);
        }
    }

    public function test_client_does_not_retry_on_a_non_rate_limit_client_error(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response(['message' => 'Bad query syntax'], 400),
        ]);

        $this->expectException(RequestException::class);

        try {
            (new TedClient)->search('not a valid query(', ['publication-number'], 50, 'ACTIVE');
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_cpv_scope_excludes_the_wrong_mast_family(): void
    {
        $this->assertNotContains('34991000', TedCpvScope::CODES);
        $this->assertContains('34928510', TedCpvScope::CODES);
    }

    public function test_cpv_scope_expert_query_references_every_code(): void
    {
        $query = TedCpvScope::expertQuery();

        foreach (TedCpvScope::CODES as $code) {
            $this->assertStringContainsString("classification-cpv={$code}", $query);
        }

        $this->assertStringNotContainsString('34991000', $query);
    }

    public function test_client_sends_the_documented_request_shape(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response($this->fixture('search-success'), 200),
        ]);

        (new TedClient)->search('classification-cpv=34928510', ['publication-number', 'notice-title'], 25, 'ACTIVE');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.ted.europa.eu/v3/notices/search'
                && $request->method() === 'POST'
                && $request['query'] === 'classification-cpv=34928510'
                && $request['fields'] === ['publication-number', 'notice-title']
                && $request['limit'] === 25
                && $request['scope'] === 'ACTIVE';
        });
    }
}

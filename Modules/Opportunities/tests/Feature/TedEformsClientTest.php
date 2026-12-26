<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Services\TedEformsClient;
use Tests\TestCase;

/**
 * CLA-565 Work Unit 2 — the eForms XML client speaks HTTP only. Same bounded
 * backoff policy as TedClient: retries 429/5xx, never another 4xx. All
 * assertions run against fakes; no live network call.
 */
class TedEformsClientTest extends TestCase
{
    public function test_a_successful_fetch_returns_the_raw_xml_body(): void
    {
        Http::fake([
            'ted.europa.eu/*' => Http::response('<ContractNotice/>', 200),
        ]);

        $xml = (new TedEformsClient)->fetchXml('15074-2025');

        $this->assertSame('<ContractNotice/>', $xml);
    }

    public function test_the_request_targets_the_requested_publication_number(): void
    {
        Http::fake([
            'ted.europa.eu/*' => Http::response('<ContractNotice/>', 200),
        ]);

        (new TedEformsClient)->fetchXml('27268-2025');

        Http::assertSent(static fn ($request): bool => $request->url() === 'https://ted.europa.eu/en/notice/27268-2025/xml');
    }

    public function test_client_retries_after_rate_limiting_then_succeeds(): void
    {
        Http::fakeSequence()
            ->push('too many requests', 429)
            ->push('<ContractNotice/>', 200);

        $xml = (new TedEformsClient)->fetchXml('15074-2025');

        $this->assertSame('<ContractNotice/>', $xml);
        Http::assertSentCount(2);
    }

    public function test_client_fails_after_bounded_retries_on_persistent_server_error(): void
    {
        Http::fake([
            'ted.europa.eu/*' => Http::response('boom', 500),
        ]);

        $this->expectException(RequestException::class);

        (new TedEformsClient)->fetchXml('15074-2025');
    }

    public function test_client_does_not_retry_a_not_found_notice(): void
    {
        Http::fake([
            'ted.europa.eu/*' => Http::response('not found', 404),
        ]);

        try {
            (new TedEformsClient)->fetchXml('does-not-exist');
        } catch (RequestException) {
            // expected
        }

        Http::assertSentCount(1);
    }
}

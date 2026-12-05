<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Services\RibTenderClient;
use Tests\TestCase;

/**
 * CLA-567 Work Unit 2 — the RIB client speaks HTTP only. Same bounded
 * backoff policy as TedClient: retries 429/5xx, never another 4xx. All
 * assertions run against fakes; no live network call.
 */
class RibTenderClientTest extends TestCase
{
    private const URL = 'https://www.meinauftrag.rib.de/public/DetailsByPlatformIdAndTenderId/platformId/1/tenderId/300071';

    public function test_a_successful_fetch_returns_the_raw_page_body(): void
    {
        Http::fake(['meinauftrag.rib.de/*' => Http::response('<html>tender</html>', 200)]);

        $this->assertSame('<html>tender</html>', (new RibTenderClient)->fetchTenderPage(self::URL));
    }

    public function test_the_request_targets_the_url_it_was_given(): void
    {
        Http::fake(['meinauftrag.rib.de/*' => Http::response('<html></html>', 200)]);

        (new RibTenderClient)->fetchTenderPage(self::URL);

        Http::assertSent(static fn ($request): bool => $request->url() === self::URL);
    }

    public function test_client_retries_after_rate_limiting_then_succeeds(): void
    {
        Http::fakeSequence()
            ->push('too many requests', 429)
            ->push('<html>tender</html>', 200);

        $this->assertSame('<html>tender</html>', (new RibTenderClient)->fetchTenderPage(self::URL));
        Http::assertSentCount(2);
    }

    public function test_client_fails_after_bounded_retries_on_persistent_server_error(): void
    {
        Http::fake(['meinauftrag.rib.de/*' => Http::response('boom', 500)]);

        $this->expectException(RequestException::class);

        (new RibTenderClient)->fetchTenderPage(self::URL);
    }

    public function test_client_does_not_retry_a_not_found_page(): void
    {
        Http::fake(['meinauftrag.rib.de/*' => Http::response('not found', 404)]);

        try {
            (new RibTenderClient)->fetchTenderPage(self::URL);
        } catch (RequestException) {
            // expected
        }

        Http::assertSentCount(1);
    }
}

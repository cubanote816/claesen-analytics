<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Services\NrwClient;
use Tests\TestCase;

/**
 * CLA-441 Work Unit 1 — the NRW (evergabe.nrw.de) opendata client speaks
 * HTTP only: a single unauthenticated GET returning a ZIP batch, with the
 * same bounded exponential backoff on 429/5xx as TedClient, never retrying
 * a non-429 client error and never retrying forever. All assertions run
 * against fixtures; no live network call.
 */
class NrwClientTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/nrw';

    private function fixtureBytes(): string
    {
        return file_get_contents(self::FIXTURES.'/open-data-batch.zip');
    }

    public function test_successful_fetch_returns_the_raw_zip_bytes(): void
    {
        Http::fake([
            'www.evergabe.nrw.de/*' => Http::response($this->fixtureBytes(), 200),
        ]);

        $bytes = (new NrwClient)->fetchBatch();

        $this->assertSame($this->fixtureBytes(), $bytes);
    }

    public function test_client_retries_after_rate_limiting_then_succeeds(): void
    {
        Http::fakeSequence()
            ->push('rate limited', 429)
            ->push($this->fixtureBytes(), 200);

        $bytes = (new NrwClient)->fetchBatch();

        $this->assertSame($this->fixtureBytes(), $bytes);
        Http::assertSentCount(2);
    }

    public function test_client_fails_after_bounded_retries_on_persistent_server_error(): void
    {
        Http::fake([
            'www.evergabe.nrw.de/*' => Http::response('server error', 500),
        ]);

        $this->expectException(RequestException::class);

        try {
            (new NrwClient)->fetchBatch();
        } finally {
            Http::assertSentCount(NrwClient::MAX_ATTEMPTS);
        }
    }

    public function test_client_does_not_retry_on_a_non_rate_limit_client_error(): void
    {
        Http::fake([
            'www.evergabe.nrw.de/*' => Http::response('not found', 404),
        ]);

        $this->expectException(RequestException::class);

        try {
            (new NrwClient)->fetchBatch();
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_client_fetches_the_verified_live_opendata_url(): void
    {
        Http::fake([
            'www.evergabe.nrw.de/*' => Http::response($this->fixtureBytes(), 200),
        ]);

        (new NrwClient)->fetchBatch();

        Http::assertSent(function ($request) {
            return $request->url() === 'https://www.evergabe.nrw.de/VMPSatellite/opendata?id=0bb4c8bc-514f-49bf-a490-d93103c377f0'
                && $request->method() === 'GET';
        });
    }
}

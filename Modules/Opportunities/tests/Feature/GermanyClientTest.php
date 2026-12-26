<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Services\GermanyClient;
use Tests\TestCase;

/**
 * CLA-426 Work Unit 1 — GermanyClient downloads one year's OCDS dataset
 * file on demand from the OCP Data Registry (same infrastructure as
 * TenderNedClient, different publication id) and decodes it, with the
 * same bounded exponential backoff on 429/5xx. All assertions run against
 * fixtures; no live download.
 */
class GermanyClientTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/germany';

    private function fixtureGzipped(): string
    {
        return gzencode(file_get_contents(self::FIXTURES.'/germany-2024-sample.jsonl'));
    }

    public function test_fetching_a_year_yields_decoded_records(): void
    {
        Http::fake([
            'data.open-contracting.org/en/publication/136/download*' => Http::response($this->fixtureGzipped(), 200),
        ]);

        $records = iterator_to_array((new GermanyClient)->fetchYear(2024));

        $this->assertCount(6, $records);
        $this->assertStringStartsWith('ocds-mnwr74-', $records[0]['ocid']);
    }

    public function test_the_request_targets_the_requested_year(): void
    {
        Http::fake([
            'data.open-contracting.org/en/publication/136/download*' => Http::response($this->fixtureGzipped(), 200),
        ]);

        iterator_to_array((new GermanyClient)->fetchYear(2024));

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'data.open-contracting.org/en/publication/136/download')
                && $request['name'] === '2024.jsonl.gz';
        });
    }

    public function test_client_retries_after_rate_limiting_then_succeeds(): void
    {
        Http::fakeSequence()
            ->push('rate limited', 429)
            ->push($this->fixtureGzipped(), 200);

        $records = iterator_to_array((new GermanyClient)->fetchYear(2024));

        $this->assertCount(6, $records);
        Http::assertSentCount(2);
    }

    public function test_client_fails_after_bounded_retries_on_persistent_server_error(): void
    {
        Http::fake([
            'data.open-contracting.org/en/publication/136/download*' => Http::response('server error', 500),
        ]);

        $this->expectException(RequestException::class);

        try {
            iterator_to_array((new GermanyClient)->fetchYear(2024));
        } finally {
            Http::assertSentCount(GermanyClient::MAX_ATTEMPTS);
        }
    }

    public function test_client_does_not_retry_on_a_non_rate_limit_client_error(): void
    {
        Http::fake([
            'data.open-contracting.org/en/publication/136/download*' => Http::response('not found', 404),
        ]);

        $this->expectException(RequestException::class);

        try {
            iterator_to_array((new GermanyClient)->fetchYear(2024));
        } finally {
            Http::assertSentCount(1);
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Services\TenderNedClient;
use Modules\Opportunities\Support\TedCpvScope;
use Tests\TestCase;

/**
 * CLA-413 Work Unit 1 — the TenderNed client downloads one year's OCDS
 * dataset file on demand and decodes it. CPV matching reuses TedCpvScope,
 * tolerant of TenderNed's check-digit suffix. All assertions run against
 * fixtures; no live download.
 */
class TenderNedClientTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/tenderned';

    private function fakeYearDownload(int $year): void
    {
        $jsonl = file_get_contents(self::FIXTURES.'/tenderned-2016-sample.jsonl');
        $gzipped = gzencode($jsonl);

        Http::fake([
            'data.open-contracting.org/en/publication/133/download*' => Http::response($gzipped, 200),
        ]);
    }

    public function test_fetching_a_year_yields_decoded_records(): void
    {
        $this->fakeYearDownload(2016);

        $records = iterator_to_array((new TenderNedClient)->fetchYear(2016));

        $this->assertCount(5, $records);
        $this->assertSame('ocds-1l04xe-100100', $records[0]['ocid']);
    }

    public function test_the_request_targets_the_requested_year(): void
    {
        $this->fakeYearDownload(2016);

        iterator_to_array((new TenderNedClient)->fetchYear(2016));

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'data.open-contracting.org/en/publication/133/download')
                && $request['name'] === '2016.jsonl.gz';
        });
    }

    public function test_a_suffixed_cpv_code_matches_the_shared_scope(): void
    {
        $this->assertTrue(TedCpvScope::matches('45316110-9'));
        $this->assertTrue(TedCpvScope::matches('50232100-1'));
    }

    public function test_a_non_matching_cpv_code_is_rejected(): void
    {
        $this->assertFalse(TedCpvScope::matches('72000000-5'));
    }

    public function test_an_unsuffixed_code_still_matches(): void
    {
        $this->assertTrue(TedCpvScope::matches('34928510'));
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Jobs\FetchTenderNedNoticesJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Providers\OpportunitiesServiceProvider;
use Modules\Opportunities\Services\TenderNedClient;
use ReflectionClass;
use Tests\TestCase;

/**
 * CLA-413 Work Unit 3 — FetchTenderNedNoticesJob performs the real
 * fetch-and-map work for a given year end to end against fixtures. It is
 * dispatchable but provably not wired into any automatic trigger: no
 * scheduler entry, no boot-time dispatch. A single malformed record must not
 * lose the rest of the batch, and a non-matching CPV code must be excluded
 * client-side (TenderNed's dataset carries no server-side CPV filter).
 */
class FetchTenderNedNoticesJobTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/tenderned';

    private function fakeYearDownload(): void
    {
        $jsonl = file_get_contents(self::FIXTURES.'/tenderned-2016-sample.jsonl');

        Http::fake([
            'data.open-contracting.org/en/publication/133/download*' => Http::response(gzencode($jsonl), 200),
        ]);
    }

    public function test_dispatching_the_job_ingests_the_expected_opportunities(): void
    {
        $this->fakeYearDownload();

        (new FetchTenderNedNoticesJob(2016))->handle(app(TenderNedClient::class));

        $this->assertSame(3, Opportunity::count());
        $this->assertSame(3, OpportunityNotice::count());
        $this->assertTrue(OpportunitySource::where('namespace', 'tenderned')->exists());
    }

    public function test_a_single_malformed_record_does_not_lose_the_rest_of_the_batch(): void
    {
        $this->fakeYearDownload();

        (new FetchTenderNedNoticesJob(2016))->handle(app(TenderNedClient::class));

        $this->assertSame(3, OpportunityNotice::count());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'ocds-1l04xe-100100')->exists());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'ocds-1l04xe-100101')->exists());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'ocds-1l04xe-100103')->exists());
    }

    public function test_a_non_matching_cpv_code_is_excluded(): void
    {
        $this->fakeYearDownload();

        (new FetchTenderNedNoticesJob(2016))->handle(app(TenderNedClient::class));

        $this->assertFalse(OpportunityNotice::where('external_notice_id', 'ocds-1l04xe-100102')->exists());
    }

    public function test_the_job_does_not_appear_on_the_schedule(): void
    {
        $tenderNedEvents = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'FetchTenderNedNoticesJob'));

        $this->assertCount(0, $tenderNedEvents);
    }

    public function test_no_provider_code_dispatches_the_job(): void
    {
        $providerPath = (new ReflectionClass(OpportunitiesServiceProvider::class))->getFileName();
        $providerContents = File::get($providerPath);

        $this->assertStringNotContainsString('FetchTenderNedNoticesJob', $providerContents);
        $this->assertStringNotContainsString('::dispatch', $providerContents);
    }
}

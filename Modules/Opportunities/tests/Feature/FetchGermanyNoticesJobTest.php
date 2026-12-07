<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Jobs\FetchGermanyNoticesJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Providers\OpportunitiesServiceProvider;
use Modules\Opportunities\Services\GermanyClient;
use ReflectionClass;
use Tests\TestCase;

/**
 * CLA-426 Work Unit 3 — FetchGermanyNoticesJob performs the real
 * fetch-and-map work for a given year end to end against the real fixture.
 * It is dispatchable but provably not wired into any automatic trigger: no
 * scheduler entry, no boot-time dispatch. A single malformed record must
 * not lose the rest of the batch, and a non-matching CPV code must be
 * excluded client-side (this dataset carries no server-side CPV filter,
 * same as TenderNed).
 */
class FetchGermanyNoticesJobTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/germany';

    private function fakeYearDownload(): void
    {
        $jsonl = file_get_contents(self::FIXTURES.'/germany-2024-sample.jsonl');

        Http::fake([
            'data.open-contracting.org/en/publication/136/download*' => Http::response(gzencode($jsonl), 200),
        ]);
    }

    public function test_dispatching_the_job_ingests_only_the_in_scope_cpv_records(): void
    {
        $this->fakeYearDownload();

        (new FetchGermanyNoticesJob(2024))->handle(app(GermanyClient::class));

        $this->assertSame(2, Opportunity::count());
        $this->assertSame(2, OpportunityNotice::count());
        $this->assertTrue(OpportunitySource::where('namespace', 'germany')->exists());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'ocds-mnwr74-00b5be0f-64ff-4906-a55b-c8ea270cccea')->exists());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'ocds-mnwr74-018cf40f-3846-4496-a86a-ef9964fc98bb')->exists());
    }

    public function test_an_out_of_scope_cpv_record_is_excluded(): void
    {
        $this->fakeYearDownload();

        (new FetchGermanyNoticesJob(2024))->handle(app(GermanyClient::class));

        $this->assertFalse(OpportunityNotice::where('external_notice_id', 'ocds-mnwr74-001790fc-0751-47d5-a030-655885ab12c6')->exists());
    }

    public function test_the_job_does_not_appear_on_the_schedule(): void
    {
        $germanyEvents = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'FetchGermanyNoticesJob'));

        $this->assertCount(0, $germanyEvents);
    }

    public function test_no_provider_code_dispatches_the_job(): void
    {
        $providerPath = (new ReflectionClass(OpportunitiesServiceProvider::class))->getFileName();
        $providerContents = File::get($providerPath);

        $this->assertStringNotContainsString('FetchGermanyNoticesJob', $providerContents);
        $this->assertStringNotContainsString('::dispatch', $providerContents);
    }
}

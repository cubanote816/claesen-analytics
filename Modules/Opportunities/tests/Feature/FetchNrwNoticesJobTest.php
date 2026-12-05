<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Jobs\FetchNrwNoticesJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Providers\OpportunitiesServiceProvider;
use Modules\Opportunities\Services\NrwClient;
use ReflectionClass;
use Tests\TestCase;

/**
 * CLA-441 Work Unit 3 — FetchNrwNoticesJob performs the real fetch-and-map
 * work end to end against the fixture. It is dispatchable but provably not
 * wired into any automatic trigger: no scheduler entry, no boot-time
 * dispatch. Jobs/ is already an allowed operational directory (narrowed
 * once by CLA-412 for FetchTedNoticesJob) -- no further ModuleInertnessTest
 * change is needed for this second/third job living in it.
 */
class FetchNrwNoticesJobTest extends TestCase
{
    use RefreshDatabase;

    private function fixtureBytes(): string
    {
        return file_get_contents(__DIR__.'/../Fixtures/nrw/open-data-batch.zip');
    }

    public function test_dispatching_the_job_ingests_the_expected_opportunities(): void
    {
        Http::fake([
            'www.evergabe.nrw.de/*' => Http::response($this->fixtureBytes(), 200),
        ]);

        (new FetchNrwNoticesJob)->handle(app(NrwClient::class));

        $this->assertSame(3, Opportunity::count());
        $this->assertSame(3, OpportunityNotice::count());
        $this->assertTrue(OpportunitySource::where('namespace', 'nrw')->exists());
    }

    public function test_the_job_does_not_appear_on_the_schedule(): void
    {
        $nrwEvents = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'FetchNrwNoticesJob'));

        $this->assertCount(0, $nrwEvents);
    }

    public function test_no_provider_code_dispatches_the_job(): void
    {
        $providerPath = (new ReflectionClass(OpportunitiesServiceProvider::class))->getFileName();
        $providerContents = File::get($providerPath);

        $this->assertStringNotContainsString('FetchNrwNoticesJob', $providerContents);
    }
}

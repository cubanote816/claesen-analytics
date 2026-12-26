<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Jobs\FetchTedNoticesJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Providers\OpportunitiesServiceProvider;
use Modules\Opportunities\Services\TedClient;
use ReflectionClass;
use Tests\TestCase;

/**
 * CLA-412 Work Unit 3 — FetchTedNoticesJob performs the real fetch-and-map
 * work end to end against fixtures. It is dispatchable but provably not
 * wired into any automatic trigger: no scheduler entry, no boot-time
 * dispatch. A single malformed notice must not lose the rest of the batch.
 */
class FetchTedNoticesJobTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/ted';

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(self::FIXTURES."/{$name}.json"), true);
    }

    public function test_dispatching_the_job_ingests_the_expected_opportunities(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response($this->fixture('search-success'), 200),
        ]);

        (new FetchTedNoticesJob)->handle(app(TedClient::class));

        $this->assertSame(3, Opportunity::count());
        $this->assertSame(3, OpportunityNotice::count());
        $this->assertTrue(OpportunitySource::where('namespace', 'ted')->exists());
    }

    public function test_a_single_malformed_notice_does_not_lose_the_rest_of_the_batch(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response($this->fixture('search-mixed-failure'), 200),
        ]);

        (new FetchTedNoticesJob)->handle(app(TedClient::class));

        $this->assertSame(2, Opportunity::count());
        $this->assertSame(2, OpportunityNotice::count());
    }

    public function test_the_query_excludes_notices_whose_deadline_has_already_passed(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response($this->fixture('search-success'), 200),
        ]);

        (new FetchTedNoticesJob)->handle(app(TedClient::class));

        Http::assertSent(function ($request): bool {
            $query = (string) ($request->data()['query'] ?? '');

            return str_contains($query, 'deadline-receipt-tender-date-lot>=today()');
        });
    }

    public function test_the_query_is_restricted_to_the_countries_claesen_works_in(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response($this->fixture('search-success'), 200),
        ]);

        (new FetchTedNoticesJob)->handle(app(TedClient::class));

        Http::assertSent(function ($request): bool {
            $query = (string) ($request->data()['query'] ?? '');

            return str_contains($query, 'buyer-country IN (BEL NLD DEU)');
        });
    }

    public function test_the_job_does_not_appear_on_the_schedule(): void
    {
        $tedEvents = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'FetchTedNoticesJob'));

        $this->assertCount(0, $tedEvents);
    }

    public function test_no_provider_code_dispatches_the_job(): void
    {
        $providerPath = (new ReflectionClass(OpportunitiesServiceProvider::class))->getFileName();
        $providerContents = File::get($providerPath);

        $this->assertStringNotContainsString('FetchTedNoticesJob', $providerContents);
        $this->assertStringNotContainsString('::dispatch', $providerContents);
    }
}

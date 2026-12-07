<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Opportunities\Jobs\FetchTedAwardsJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Providers\OpportunitiesServiceProvider;
use Modules\Opportunities\Services\TedClient;
use ReflectionClass;
use Tests\TestCase;

/**
 * CLA-606 (OPP-019) — TED award ingestion. This is the only path that can
 * give a TED notice a winner: FetchTedNoticesJob filters on a submission
 * deadline that must still be in the future, and an open tender has no
 * winner yet (measured before this ticket: 0 of 100 real notices).
 *
 * Dispatchable but provably not wired into any automatic trigger, same as
 * the other connectors.
 */
class FetchTedAwardsJobTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/ted';

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(self::FIXTURES."/{$name}.json"), true);
    }

    private function fakeAwards(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response($this->fixture('search-awards'), 200),
        ]);
    }

    public function test_dispatching_the_job_ingests_every_award_with_its_winner(): void
    {
        $this->fakeAwards();

        (new FetchTedAwardsJob('20260101'))->handle(app(TedClient::class));

        $this->assertSame(4, Opportunity::count());
        $this->assertSame(4, OpportunityNotice::count());
        $this->assertSame(4, OpportunityNotice::whereNotNull('winner_name')->count());
        $this->assertSame(0, OpportunityNotice::whereNull('winner_name')->count());
        $this->assertTrue(OpportunitySource::where('namespace', 'ted')->exists());
    }

    public function test_the_query_asks_for_awards_since_the_given_date_and_never_for_a_deadline(): void
    {
        $this->fakeAwards();

        (new FetchTedAwardsJob('20260101'))->handle(app(TedClient::class));

        Http::assertSent(function ($request): bool {
            $query = (string) ($request->data()['query'] ?? '');

            return str_contains($query, 'form-type=result')
                && str_contains($query, 'publication-date>=20260101')
                && ! str_contains($query, 'deadline-receipt-tender-date-lot');
        });

        Http::assertSent(function ($request): bool {
            $fields = $request->data()['fields'] ?? [];

            return in_array('winner-name', $fields, true);
        });
    }

    public function test_the_job_reuses_the_shared_cpv_scope(): void
    {
        $this->fakeAwards();

        (new FetchTedAwardsJob('20260101'))->handle(app(TedClient::class));

        Http::assertSent(function ($request): bool {
            $query = (string) ($request->data()['query'] ?? '');

            return str_contains($query, 'classification-cpv=45316100');
        });
    }

    public function test_the_query_is_restricted_to_the_countries_claesen_works_in(): void
    {
        $this->fakeAwards();

        (new FetchTedAwardsJob('20260101'))->handle(app(TedClient::class));

        Http::assertSent(function ($request): bool {
            $query = (string) ($request->data()['query'] ?? '');

            return str_contains($query, 'buyer-country IN (BEL NLD DEU)');
        });
    }

    public function test_it_pages_through_the_window_instead_of_stopping_at_the_first_page(): void
    {
        // CLA-625 — this job asked for one page and stopped, so a `--limit` above
        // TED's 250 was cut silently. The works job had the identical bug (measured
        // there: one page fetched 15% of its window and reported success).
        $this->fakeAwards();

        // A page size of 2 against a 4-notice fixture forces a second request: a
        // page that comes back fuller than asked is not the last one.
        (new FetchTedAwardsJob('20260101', limit: 6, pageSize: 2))->handle(app(TedClient::class));

        Http::assertSentCount(2);

        $pages = collect(Http::recorded())
            ->map(static fn (array $pair): mixed => $pair[0]['page'])
            ->all();

        $this->assertSame([1, 2], $pages, 'The same page was requested twice.');
    }

    public function test_a_page_that_comes_back_short_ends_the_run(): void
    {
        Log::spy();

        $this->fakeAwards();

        (new FetchTedAwardsJob('20260101', limit: 600, pageSize: 250))->handle(app(TedClient::class));

        Http::assertSentCount(1);
        // A short page means the window was read to its end, which is the
        // opposite of being cut short.
        Log::shouldNotHaveReceived('warning');
    }

    public function test_it_says_so_when_its_ceiling_cuts_the_window_short(): void
    {
        Log::spy();

        $this->fakeAwards();

        (new FetchTedAwardsJob('20260101', limit: 4, pageSize: 4))->handle(app(TedClient::class));

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context = []): bool => str_contains($message, 'ceiling')
                && ($context['fetched'] ?? null) === 4
                // The fixture is a real capture and carries TED's own count.
                && ($context['window_total'] ?? null) === 195
                && ($context['limit'] ?? null) === 4)
            ->once();
    }

    public function test_a_malformed_since_is_rejected_before_any_request(): void
    {
        Http::fake();

        $rejected = false;

        try {
            new FetchTedAwardsJob('2026-01-01');
        } catch (InvalidArgumentException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, 'Expected a malformed since value to be rejected.');
        Http::assertNothingSent();
    }

    public function test_the_job_does_not_appear_on_the_schedule(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'FetchTedAwardsJob'));

        $this->assertCount(0, $events);
    }

    public function test_no_provider_code_dispatches_the_job(): void
    {
        $providerPath = (new ReflectionClass(OpportunitiesServiceProvider::class))->getFileName();
        $providerContents = File::get($providerPath);

        $this->assertStringNotContainsString('FetchTedAwardsJob', $providerContents);
    }
}

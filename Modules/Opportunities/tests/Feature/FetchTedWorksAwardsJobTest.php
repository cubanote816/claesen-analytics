<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Opportunities\Jobs\FetchTedWorksAwardsJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\WorksAward;
use Modules\Opportunities\Providers\OpportunitiesServiceProvider;
use Modules\Opportunities\Services\TedClient;
use ReflectionClass;
use Tests\TestCase;

/**
 * CLA-610 (OPP-021) — the works and design award ingestion. These notices are
 * not contracts Claesen could bid on; they are the answer to "who just won a
 * project that will need lighting", so a person can call them a step before
 * the lighting package is tendered.
 *
 * Dispatchable but provably not wired into any automatic trigger, same as
 * every other connector.
 */
class FetchTedWorksAwardsJobTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/ted';

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(self::FIXTURES."/{$name}.json"), true);
    }

    private function fakeWorks(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response($this->fixture('search-works-awards'), 200),
        ]);
    }

    public function test_dispatching_the_job_ingests_every_award_with_its_winner(): void
    {
        $this->fakeWorks();

        (new FetchTedWorksAwardsJob('20260101'))->handle(app(TedClient::class));

        $this->assertSame(3, Opportunity::count());
        $this->assertSame(3, OpportunityNotice::count());
        $this->assertSame(3, OpportunityNotice::whereNotNull('winner_name')->count());
        $this->assertTrue(OpportunitySource::where('namespace', 'ted')->exists());
    }

    public function test_the_ingested_winners_are_the_people_to_call(): void
    {
        $this->fakeWorks();

        (new FetchTedWorksAwardsJob('20260101'))->handle(app(TedClient::class));

        $this->assertSame(
            ['Josef Neite GmbH', 'Planungsbüro Westhauser GmbH & Co. KG', 'VORNDRAN Metallbau GmbH & Co. KG'],
            OpportunityNotice::orderBy('external_notice_id')->pluck('winner_name')->all(),
        );
    }

    public function test_the_query_asks_for_works_and_design_awards_since_the_given_date(): void
    {
        $this->fakeWorks();

        (new FetchTedWorksAwardsJob('20260101'))->handle(app(TedClient::class));

        Http::assertSent(function ($request): bool {
            $query = (string) ($request->data()['query'] ?? '');

            return str_contains($query, 'classification-cpv=45210000')
                && str_contains($query, 'classification-cpv=71300000')
                && str_contains($query, 'buyer-country IN (BEL NLD DEU)')
                && str_contains($query, 'form-type=result')
                && str_contains($query, 'publication-date>=20260101');
        });
    }

    public function test_the_query_does_not_reuse_the_lighting_scope(): void
    {
        // The whole point is that these are different families: works and
        // design contracts, not lighting contracts.
        $this->fakeWorks();

        (new FetchTedWorksAwardsJob('20260101'))->handle(app(TedClient::class));

        Http::assertSent(function ($request): bool {
            $query = (string) ($request->data()['query'] ?? '');

            return ! str_contains($query, 'classification-cpv=45316100')
                && ! str_contains($query, 'classification-cpv=45316110')
                && ! str_contains($query, 'classification-cpv=45000000');
        });
    }

    public function test_the_winner_identifier_is_stored_so_leads_can_be_deduplicated(): void
    {
        $this->fakeWorks();

        (new FetchTedWorksAwardsJob('20260101'))->handle(app(TedClient::class));

        $this->assertSame(
            ['5363 Paderborn', 't074618882', 'DE293317752'],
            OpportunityNotice::orderBy('external_notice_id')->pluck('winner_identifier')->all(),
        );
    }

    public function test_the_job_marks_every_notice_it_fetched_as_a_works_award(): void
    {
        // The marker is the only honest discriminator available: which awards
        // are works awards cannot be derived from the stored data.
        $this->fakeWorks();

        (new FetchTedWorksAwardsJob('20260101'))->handle(app(TedClient::class));

        $this->assertSame(3, WorksAward::count());
        $this->assertEqualsCanonicalizing(
            OpportunityNotice::pluck('id')->all(),
            WorksAward::pluck('opportunity_notice_id')->all(),
        );
    }

    public function test_running_the_job_twice_does_not_duplicate_the_marker(): void
    {
        $this->fakeWorks();

        (new FetchTedWorksAwardsJob('20260101'))->handle(app(TedClient::class));
        (new FetchTedWorksAwardsJob('20260101'))->handle(app(TedClient::class));

        $this->assertSame(3, OpportunityNotice::count());
        $this->assertSame(3, WorksAward::count());
    }

    public function test_a_malformed_since_is_rejected_before_any_request(): void
    {
        Http::fake();

        $rejected = false;

        try {
            new FetchTedWorksAwardsJob('2026-01-01');
        } catch (InvalidArgumentException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, 'Expected a malformed since value to be rejected.');
        Http::assertNothingSent();
    }

    public function test_it_pages_through_the_window_instead_of_stopping_at_the_first_page(): void
    {
        // CLA-622 (OPP-031) — measured against the live API: a 30-day window
        // holds **1,666** award notices and one page is 250, so reading a single
        // page fetched 15% of the window and reported success.
        $this->fakeWorks();

        // A page size of 2 against a 3-notice fixture forces a second request: a
        // page that comes back fuller than asked is not the last one.
        (new FetchTedWorksAwardsJob('20260101', limit: 6, pageSize: 2))->handle(app(TedClient::class));

        Http::assertSentCount(2);

        $pages = collect(Http::recorded())
            ->map(static fn (array $pair): mixed => $pair[0]['page'])
            ->all();

        $this->assertSame([1, 2], $pages, 'The same page was requested twice.');
    }

    public function test_a_page_that_comes_back_short_ends_the_run(): void
    {
        // The ceiling must not turn into a second, quieter bug: paging past the
        // end of a window would keep asking TED for pages that do not exist. And
        // a short page must NOT be reported as a truncation — it means the window
        // was read to its end, which is the opposite of being cut short.
        Log::spy();

        $this->fakeWorks();

        (new FetchTedWorksAwardsJob('20260101', limit: 600, pageSize: 250))->handle(app(TedClient::class));

        Http::assertSentCount(1);
        Log::shouldNotHaveReceived('warning');
    }

    public function test_it_says_so_when_its_ceiling_cuts_the_window_short(): void
    {
        // A ceiling that truncates silently is how the first version of this job
        // reported success while fetching 15% of what it was asked for.
        Log::spy();

        $this->fakeWorks();

        (new FetchTedWorksAwardsJob('20260101', limit: 3, pageSize: 3))->handle(app(TedClient::class));

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context = []): bool => str_contains($message, 'ceiling')
                && ($context['fetched'] ?? null) === 3
                // The fixture is a real capture, and it carries TED's own count.
                && ($context['window_total'] ?? null) === 6027
                && ($context['limit'] ?? null) === 3)
            ->once();
    }

    public function test_the_job_does_not_appear_on_the_schedule(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'FetchTedWorksAwardsJob'));

        $this->assertCount(0, $events);
    }

    public function test_no_provider_code_dispatches_the_job(): void
    {
        $providerPath = (new ReflectionClass(OpportunitiesServiceProvider::class))->getFileName();
        $providerContents = File::get($providerPath);

        $this->assertStringNotContainsString('FetchTedWorksAwardsJob', $providerContents);
    }
}

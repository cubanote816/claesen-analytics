<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Jobs\FetchBosaNoticesJob;
use Modules\Opportunities\Jobs\FetchGermanyNoticesJob;
use Modules\Opportunities\Jobs\FetchNrwNoticesJob;
use Modules\Opportunities\Jobs\FetchTedAwardsJob;
use Modules\Opportunities\Jobs\FetchTedNoticesJob;
use Modules\Opportunities\Jobs\FetchTedWorksAwardsJob;
use Modules\Opportunities\Jobs\FetchTenderNedNoticesJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunitySource;
use ReflectionProperty;
use Tests\TestCase;

/**
 * CLA-605 (OPP-018) — the module's first orchestrator and its first scheduled
 * task. The command only routes to the jobs that already own each source, so
 * these tests assert routing and the schedule, not connector behaviour: the
 * connectors keep their own suites.
 */
class FetchOpportunityNoticesCommandTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/ted';

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(self::FIXTURES."/{$name}.json"), true);
    }

    public function test_the_two_scheduled_ingestions_are_lighting_and_works_followed_by_the_ted_evaluation(): void
    {
        // CLA-622 (OPP-031) — there used to be exactly one scheduled ingestion,
        // and this test said so. That is why adding the second had to be a
        // deliberate act: the call list only grows if something feeds it, and it
        // never did on its own.
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'opportunities'))
            ->values();

        // CLA-804: the third entry is the daily TED evaluation.
        $this->assertCount(3, $events);

        // Lighting: the cheap, public, deterministic source, twice a day's work
        // ahead of the works run.
        $this->assertStringContainsString('--source=ted ', (string) $events[0]->command.' ');
        $this->assertSame('0 6 * * *', $events[0]->expression);

        // Works: the answer to "who just won a project", with the window and the
        // ceiling the user chose and measured against the live API.
        $this->assertStringContainsString('--source=ted-works', (string) $events[1]->command);
        $this->assertStringContainsString('--since-days=30', (string) $events[1]->command);
        $this->assertSame('30 6 * * *', $events[1]->expression);

        $this->assertStringContainsString('opportunities:evaluate --source=ted --limit=100 --only-pending', (string) $events[2]->command);
        $this->assertSame('30 7 * * *', $events[2]->expression);
    }

    public function test_the_default_source_ingests_ted_notices_end_to_end(): void
    {
        Http::fake([
            'api.ted.europa.eu/*' => Http::response($this->fixture('search-success'), 200),
        ]);

        $this->artisan('opportunities:fetch-notices')->assertSuccessful();

        $this->assertSame(3, Opportunity::count());
        $this->assertTrue(OpportunitySource::where('namespace', 'ted')->exists());
    }

    public function test_every_supported_source_routes_to_its_own_job(): void
    {
        Bus::fake();

        $expected = [
            'ted' => FetchTedNoticesJob::class,
            'ted-awards' => FetchTedAwardsJob::class,
            'ted-works' => FetchTedWorksAwardsJob::class,
            'nrw' => FetchNrwNoticesJob::class,
            'tenderned' => FetchTenderNedNoticesJob::class,
            'germany' => FetchGermanyNoticesJob::class,
            'bosa' => FetchBosaNoticesJob::class,
        ];

        foreach ($expected as $source => $job) {
            $this->artisan('opportunities:fetch-notices', [
                '--source' => $source,
                '--year' => '2024',
                '--since' => '20260101',
            ])->assertSuccessful();

            Bus::assertDispatched($job);
        }

        Bus::assertDispatchedTimes(FetchTedNoticesJob::class, 1);
        Bus::assertDispatchedTimes(FetchNrwNoticesJob::class, 1);
    }

    public function test_ted_receives_the_requested_limit(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'ted', '--limit' => '7'])
            ->assertSuccessful();

        Bus::assertDispatched(
            FetchTedNoticesJob::class,
            fn (FetchTedNoticesJob $job): bool => $this->property($job, 'limit') === 7,
        );
    }

    public function test_year_only_sources_default_to_the_current_year(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'tenderned'])->assertSuccessful();
        $this->artisan('opportunities:fetch-notices', ['--source' => 'germany'])->assertSuccessful();

        $currentYear = (int) now()->year;

        Bus::assertDispatched(
            FetchTenderNedNoticesJob::class,
            fn (FetchTenderNedNoticesJob $job): bool => $this->property($job, 'year') === $currentYear,
        );

        Bus::assertDispatched(
            FetchGermanyNoticesJob::class,
            fn (FetchGermanyNoticesJob $job): bool => $this->property($job, 'year') === $currentYear,
        );
    }

    public function test_an_explicit_year_is_forwarded_to_the_dataset_connectors(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'germany', '--year' => '2024'])
            ->assertSuccessful();

        Bus::assertDispatched(
            FetchGermanyNoticesJob::class,
            fn (FetchGermanyNoticesJob $job): bool => $this->property($job, 'year') === 2024,
        );
    }

    public function test_ted_awards_forwards_its_window_and_limit(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', [
            '--source' => 'ted-awards',
            '--since' => '20260101',
            '--limit' => '25',
        ])->assertSuccessful();

        Bus::assertDispatched(
            FetchTedAwardsJob::class,
            fn (FetchTedAwardsJob $job): bool => $this->property($job, 'since') === '20260101'
                && $this->property($job, 'limit') === 25,
        );
    }

    public function test_ted_awards_refuses_to_run_without_a_window(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'ted-awards'])
            ->assertFailed();

        Bus::assertNothingDispatched();
    }

    public function test_ted_awards_refuses_a_malformed_window(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'ted-awards', '--since' => '2026-01-01'])
            ->assertFailed();

        Bus::assertNothingDispatched();
    }

    public function test_bosa_forwards_its_window_and_only_a_limit_the_caller_passed(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'bosa', '--since' => '20260901'])
            ->assertSuccessful();
        $this->artisan('opportunities:fetch-notices', ['--source' => 'bosa', '--since' => '20260902', '--limit' => '25'])
            ->assertSuccessful();

        Bus::assertDispatched(
            FetchBosaNoticesJob::class,
            fn (FetchBosaNoticesJob $job): bool => $this->property($job, 'since')->format('Y-m-d') === '2026-09-01'
                && $this->property($job, 'limit') === null,
        );
        Bus::assertDispatched(
            FetchBosaNoticesJob::class,
            fn (FetchBosaNoticesJob $job): bool => $this->property($job, 'since')->format('Y-m-d') === '2026-09-02'
                && $this->property($job, 'limit') === 25,
        );
    }

    public function test_bosa_refuses_to_run_without_a_window(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'bosa'])
            ->assertFailed();

        Bus::assertNothingDispatched();
    }

    public function test_bosa_requires_an_absolute_since_date(): void
    {
        Bus::fake();
        $this->artisan('opportunities:fetch-notices', ['--source' => 'bosa', '--since-days' => '30'])->assertFailed();
        Bus::assertNothingDispatched();
    }

    public function test_bosa_rejects_an_empty_since_days_option(): void
    {
        Bus::fake();
        $this->artisan('opportunities:fetch-notices', ['--source' => 'bosa', '--since' => '20260101', '--since-days' => ''])->assertFailed();
        Bus::assertNothingDispatched();
    }

    public function test_bosa_rejects_a_bare_since_days_flag(): void
    {
        Bus::fake();
        $this->artisan('opportunities:fetch-notices --source=bosa --since=20260101 --since-days')->assertFailed();
        Bus::assertNothingDispatched();
    }

    public function test_bosa_rejects_since_days_even_when_since_is_given(): void
    {
        Bus::fake();
        $this->artisan('opportunities:fetch-notices', ['--source' => 'bosa', '--since' => '20260901', '--since-days' => '30'])->assertFailed();
        Bus::assertNothingDispatched();
    }

    public function test_bosa_refuses_a_malformed_window(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'bosa', '--since' => '2026-09-01'])
            ->assertFailed();

        Bus::assertNothingDispatched();
    }

    public function test_ted_works_requires_a_window_too(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'ted-works'])
            ->assertFailed();

        Bus::assertNothingDispatched();
    }

    public function test_since_days_is_resolved_when_the_command_runs(): void
    {
        // CLA-622 (OPP-031) — a fixed `--since` cannot be scheduled: it would
        // re-read from that date every day and the query would grow forever. The
        // window still belongs to the caller, but it is computed at run time, not
        // when the schedule is registered.
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', [
            '--source' => 'ted-works',
            '--since-days' => '30',
        ])->assertSuccessful();

        $expected = now()->subDays(30)->format('Ymd');

        Bus::assertDispatched(
            FetchTedWorksAwardsJob::class,
            fn (FetchTedWorksAwardsJob $job): bool => $this->property($job, 'since') === $expected,
        );
    }

    public function test_an_explicit_window_still_wins_over_since_days(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', [
            '--source' => 'ted-works',
            '--since' => '20260101',
            '--since-days' => '30',
        ])->assertSuccessful();

        Bus::assertDispatched(
            FetchTedWorksAwardsJob::class,
            fn (FetchTedWorksAwardsJob $job): bool => $this->property($job, 'since') === '20260101',
        );
    }

    public function test_since_days_refuses_a_meaningless_number(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'ted-works', '--since-days' => '0'])
            ->assertFailed();

        Bus::assertNothingDispatched();
    }

    public function test_an_unknown_source_fails_without_dispatching_anything(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'mercell'])
            ->assertFailed();

        Bus::assertNothingDispatched();
    }

    public function test_a_malformed_year_fails_without_dispatching_anything(): void
    {
        Bus::fake();

        $this->artisan('opportunities:fetch-notices', ['--source' => 'germany', '--year' => '24x'])
            ->assertFailed();

        Bus::assertNothingDispatched();
    }

    private function property(object $job, string $name): mixed
    {
        return (new ReflectionProperty($job, $name))->getValue($job);
    }
}

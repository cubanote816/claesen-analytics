<?php

declare(strict_types=1);

namespace Modules\Opportunities\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldQueue;
use InvalidArgumentException;
use Modules\Opportunities\Jobs\FetchBosaNoticesJob;
use Modules\Opportunities\Jobs\FetchGermanyNoticesJob;
use Modules\Opportunities\Jobs\FetchNrwNoticesJob;
use Modules\Opportunities\Jobs\FetchTedAwardsJob;
use Modules\Opportunities\Jobs\FetchTedNoticesJob;
use Modules\Opportunities\Jobs\FetchTedWorksAwardsJob;
use Modules\Opportunities\Jobs\FetchTenderNedNoticesJob;

/**
 * CLA-605 (OPP-018) — the module's first orchestrator. Until this command
 * existed there was no way to run an ingestion without reaching for a job
 * class by hand (CLA-570 and CLA-582 both did exactly that), and therefore
 * nothing to schedule. It only routes: it never duplicates connector logic,
 * it dispatches the job that already owns each source.
 *
 * Execution is deliberately synchronous. The scheduled run must not depend
 * on a queue worker being alive: a daily ingestion that silently enqueues
 * into nothing is worse than no schedule at all. The jobs stay queueable for
 * anyone dispatching them directly.
 *
 * TenderNed and Germany download a whole yearly dataset, so they demand
 * `--year` semantics; TED and NRW always fetch their current batch. Only TED
 * is on the scheduler (see OpportunitiesServiceProvider) — the heavier
 * sources stay manually triggered on purpose.
 *
 * CLA-606 (OPP-019) adds `ted-awards`: the same TED source namespace, but
 * asking for contract *award* notices (form-type=result), which is the only
 * place TED publishes the winner. It demands `--since` because, unlike a
 * competition, an award window is a business choice with no correctness rule
 * behind it — see FetchTedAwardsJob.
 *
 * CLA-610 (OPP-021) adds `ted-works`: award notices for the works and design
 * scope (`TedWorksScope`), which are not contracts to bid on but the answer to
 * "who just won a project that will need lighting, so we can call them".
 *
 * CLA-727 adds `bosa`: a DEMO-ONLY, manual connector for Belgium's BOSA portal.
 * It demands an absolute `--since` (no default window, `--since-days` rejected), honours `--limit`
 * when given explicitly, and is never scheduled.
 *
 * CLA-622 (OPP-031) schedules `ted-works` and adds `--since-days`, so the call
 * list grows by itself instead of only when somebody runs this by hand.
 */
class FetchOpportunityNoticesCommand extends Command
{
    /**
     * @var array<int, string>
     */
    private const SOURCES = ['ted', 'ted-awards', 'ted-works', 'tenderned', 'germany', 'nrw', 'bosa'];

    protected $signature = 'opportunities:fetch-notices
        {--source=ted : Source to ingest: ted, ted-awards, ted-works, tenderned, germany, nrw or bosa}
        {--limit=50 : Maximum notices per run (ted, ted-awards and ted-works; bosa only when passed explicitly)}
        {--year= : Dataset year (tenderned and germany only; defaults to the current year)}
        {--since= : First publication date as YYYYMMDD (ted-awards, ted-works and bosa; required for bosa; for ted-awards and ted-works unless --since-days is given)}
        {--since-days= : Alternative to --since for ted-awards and ted-works (rejected for bosa): look back N days from today}';

    protected $description = 'Run a single opportunity-notice ingestion for one source.';

    public function handle(): int
    {
        $source = strtolower((string) $this->option('source'));

        if (! in_array($source, self::SOURCES, true)) {
            $this->error('Unknown source ['.$source.']. Expected one of: '.implode(', ', self::SOURCES).'.');

            return self::FAILURE;
        }

        try {
            $job = $this->makeJob($source);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Ingesting opportunities from ['.$source.']...');

        dispatch_sync($job);

        $this->info('Ingestion from ['.$source.'] finished.');

        return self::SUCCESS;
    }

    private function makeJob(string $source): ShouldQueue
    {
        return match ($source) {
            'ted' => new FetchTedNoticesJob((int) $this->option('limit')),
            'ted-awards' => new FetchTedAwardsJob($this->resolveSince($source), (int) $this->option('limit')),
            'ted-works' => new FetchTedWorksAwardsJob($this->resolveSince($source), (int) $this->option('limit')),
            'nrw' => new FetchNrwNoticesJob,
            'tenderned' => new FetchTenderNedNoticesJob($this->resolveYear($source)),
            'germany' => new FetchGermanyNoticesJob($this->resolveYear($source)),
            'bosa' => new FetchBosaNoticesJob(
                CarbonImmutable::createFromFormat('!Ymd', $this->resolveAbsoluteSince($source)),
                null,
                $this->input->hasParameterOption('--limit') ? (int) $this->option('limit') : null,
            ),
        };
    }

    /**
     * `ted-awards` and `ted-works` have no default window on purpose: unlike a
     * competition (where CLA-574's deadline rule is a hard correctness
     * constraint), how far back to look over awards is a business choice, so
     * the caller states it rather than the code inventing one.
     *
     * CLA-622 — `--since-days` is the same business choice expressed so that a
     * *recurring* run is possible. A fixed date cannot be scheduled: `--since=
     * 20260101` would re-read everything since January every single day and the
     * query would grow forever. The caller still states the window — the
     * schedule says "30 days", the code does not invent it — but it is resolved
     * when the command RUNS and not when the schedule is registered, because the
     * provider boots once and a date computed there would freeze at boot.
     */
    private function resolveSince(string $source): string
    {
        $since = $this->option('since');
        $days = $this->option('since-days');

        if (($since === null || $since === '') && $days !== null && $days !== '') {
            if (preg_match('/^\d+$/', (string) $days) !== 1 || (int) $days < 1) {
                throw new InvalidArgumentException(
                    'Option --since-days must be a positive number of days, got ['.$days.'].'
                );
            }

            return now()->subDays((int) $days)->format('Ymd');
        }

        if ($since === null || $since === '') {
            throw new InvalidArgumentException(
                'Option --since (or --since-days) is required for source ['.$source.']: the first publication date to include, as YYYYMMDD (e.g. --since=20260101).'
            );
        }

        if (! is_string($since) || preg_match('/^\d{8}$/', $since) !== 1) {
            throw new InvalidArgumentException(
                'Option --since must be a YYYYMMDD date, got ['.$since.'].'
            );
        }

        return $since;
    }

    /**
     * BOSA is a measured demo with an approved access window: the date is
     * absolute and mandatory, a relative `--since-days` is never accepted.
     */
    private function resolveAbsoluteSince(string $source): string
    {
        $days = $this->option('since-days');

        // Presence alone is enough: neither an empty `--since-days=` nor a bare
        // `--since-days` flag (which Symfony reads as null) is silently ignored.
        if ($days !== null || $this->input->hasParameterOption('--since-days')) {
            throw new InvalidArgumentException(
                'Option --since-days is not accepted for source ['.$source.']: pass an absolute --since=YYYYMMDD.'
            );
        }

        $since = $this->option('since');

        if ($since === null || $since === '') {
            throw new InvalidArgumentException(
                'Option --since is required for source ['.$source.']: the first publication date to include, as YYYYMMDD (e.g. --since=20260901).'
            );
        }

        return $this->resolveSince($source);
    }

    private function resolveYear(string $source): int
    {
        $year = $this->option('year');

        if ($year === null || $year === '') {
            return (int) now()->year;
        }

        if (! is_string($year) || strlen($year) !== 4 || ! ctype_digit($year)) {
            throw new InvalidArgumentException(
                'Option --year must be a four-digit year, got ['.$year.'] for source ['.$source.'].'
            );
        }

        return (int) $year;
    }
}

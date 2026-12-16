<?php

declare(strict_types=1);

namespace Modules\Opportunities\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Opportunities\Console\Commands\EvaluateOpportunitiesCommand;
use Modules\Opportunities\Console\Commands\FetchOpportunityNoticesCommand;
use Modules\Opportunities\Console\Commands\SendWeeklyPipelineDigestCommand;
use Modules\Opportunities\Scoring\Extraction\GeminiNoticeEvidenceExtractor;
use Modules\Opportunities\Scoring\Extraction\NoticeEvidenceExtractor;

class OpportunitiesServiceProvider extends ServiceProvider
{
    protected string $name = 'Opportunities';

    protected string $nameLower = 'opportunities';

    public function register(): void
    {
        $this->app->bind(NoticeEvidenceExtractor::class, GeminiNoticeEvidenceExtractor::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Opportunities', 'database/migrations'));
        $this->loadViewsFrom(module_path('Opportunities', 'resources/views'), 'opportunities');
        $this->registerTranslations();

        if ($this->app->runningInConsole()) {
            $this->commands([
                SendWeeklyPipelineDigestCommand::class,
                FetchOpportunityNoticesCommand::class,
                EvaluateOpportunitiesCommand::class,
            ]);
        }

        $this->registerCommandSchedules();
    }

    /**
     * CLA-605 (OPP-018) — the module's first scheduled task. Exactly the cheap,
     * public, deterministic sources are automated; everything heavier stays
     * manually triggered until its own decision is taken (see the non-goals in
     * the ticket).
     *
     * CLA-622 (OPP-031) adds the second: `ted-works`, the source behind the call
     * list of who just won a project. It stayed manual and the list only grew
     * when somebody ran it by hand, which is not a list that feeds itself.
     *
     * Registered as a command rather than as a job so that the per-connector
     * "this job is not on the scheduler" tests keep guarding against anyone
     * scheduling a job class directly and double-running an ingestion.
     */
    private function registerCommandSchedules(): void
    {
        $this->app->booted(function (): void {
            $schedule = $this->app->make(Schedule::class);

            $schedule->command('opportunities:fetch-notices --source=ted')
                ->dailyAt('06:00')
                ->withoutOverlapping();

            // 30 days is the window the user chose. Measured live against TED, a
            // 30-day window holds **1,666** award notices — one page is 250, so
            // this only works because the job now pages. The ceiling carries
            // headroom for a busier month and the job logs if it stops short.
            //
            // A fixed `--since` could not be scheduled at all: it would re-read
            // from that date every day and the query would grow forever.
            $schedule->command('opportunities:fetch-notices --source=ted-works --since-days=30 --limit=2500')
                ->dailyAt('06:30')
                ->withoutOverlapping();

            // CLA-804 — evaluation was manual only, so new tenders stayed
            // unscored. After the loads (06:00, 06:30, works leads 07:15); the
            // cap bounds the Gemini cost (~0.0024 USD each); expired tenders
            // are skipped by the command before any call. BOSA: CLA-794.
            $schedule->command('opportunities:evaluate --source=ted --limit=100 --only-pending')
                ->dailyAt('07:30')
                ->withoutOverlapping();
        });
    }

    /**
     * CLA-618 (OPP-027) — this was missing, and its absence was invisible.
     *
     * Every other module registers its own translations; this one did not, so
     * the whole `opportunities::` namespace never resolved and all 78 keys the
     * Filament surface uses rendered as raw keys
     * (`opportunities::resource.opportunities.navigation` and so on). The
     * translations were written and complete — nothing loaded them.
     *
     * Same shape as the sibling modules on purpose, including the override path:
     * a translation published into `resources/lang/modules/opportunities` wins
     * over the one shipped inside the module.
     */
    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/'.$this->nameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->nameLower);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->name, 'lang'), $this->nameLower);
            $this->loadJsonTranslationsFrom(module_path($this->name, 'lang'));
        }
    }

    public function provides(): array
    {
        return [];
    }
}

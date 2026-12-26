<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Modules\Opportunities\Filament\Pages\BelgianMarketPage;
use Modules\Opportunities\Filament\Pages\OpportunitiesDocumentation;
use Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages\CreateCommercialPreference;
use Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages\EditCommercialPreference;
use Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages\ListCommercialPreferences;
use Modules\Opportunities\Filament\Resources\Opportunities\Pages\ListOpportunities;
use Modules\Opportunities\Filament\Resources\Opportunities\Pages\ViewOpportunity;
use Modules\Opportunities\Filament\Resources\WorksAwards\Pages\ListWorksAwards;
use Modules\Opportunities\Filament\Resources\WorksAwards\Pages\ViewWorksAward;
use Modules\Opportunities\Providers\OpportunitiesServiceProvider;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * CLA-410 Work Unit 1 — Opportunities must be enabled and discoverable while
 * contributing zero operational surface (routes, Filament resources, console
 * commands, jobs, mailables, notifications, schedules, connectors).
 *
 * CLA-418 (Work Unit 3) deliberately narrows this a second time: the module
 * gains its first Filament resource (OpportunityResource, read-only). The
 * former test_opportunities_contributes_no_filament_resources() is retired
 * -- same precedent as CLA-412 narrowing the operational-directories list
 * below to allow Jobs/. A Filament resource necessarily registers routes for
 * its pages, so test_opportunities_registers_no_routes() below is narrowed
 * from "zero" to "exactly OpportunityResource's own index/view pages, never
 * anything else" rather than retired outright.
 *
 * CLA-419 (Work Unit 3) narrows this a third time: the module gains its
 * first Mailable/Blade view (weekly digest) and its first console command
 * (`opportunities:send-weekly-digest`, registered but never scheduled --
 * see test_opportunities_registers_no_scheduled_tasks(), unchanged).
 * Mail/ and Console/Commands/ are removed from the forbidden operational
 * directories below; test_opportunities_registers_no_console_commands() is
 * narrowed the same way the routes test was for CLA-418. Notifications,
 * Policies, and Http remain forbidden.
 *
 * CLA-415 (Work Unit 2) adds the module's second Filament resource
 * (CommercialPreferenceResource, real Create/Edit -- CommercialPreference
 * is mutable config, not append-only history, but still never delete).
 * Its three pages (index/create/edit) extend the same routes-test
 * narrowing already established for OpportunityResource.
 *
 * CLA-605 (OPP-018) narrows this a fourth time: the module gains its first
 * scheduled task -- the daily TED ingestion, registered through the new
 * `opportunities:fetch-notices` orchestrator command. It is registered as a
 * command and not as a job class on purpose, so the per-connector "this job
 * is not on the schedule" tests keep guarding against double-running an
 * ingestion by scheduling the job directly. Everything else (TenderNed,
 * Germany, NRW, document manifests, Gemini evaluation, weekly digest) stays
 * off the scheduler by design.
 */
class ModuleInertnessTest extends TestCase
{
    public function test_opportunities_module_is_enabled_and_discovered(): void
    {
        $enabled = array_map('strtolower', array_keys(Module::allEnabled()));

        $this->assertContains('opportunities', $enabled);
    }

    public function test_opportunities_registers_no_routes_beyond_the_review_workspace_pages(): void
    {
        $opportunityRoutes = collect(Route::getRoutes())
            ->filter(static fn ($route): bool => str_starts_with($route->getActionName(), 'Modules\\Opportunities\\'))
            ->map(static fn ($route): string => $route->getActionName())
            ->values();

        $this->assertEqualsCanonicalizing(
            [
                ListOpportunities::class,
                ViewOpportunity::class,
                ListCommercialPreferences::class,
                CreateCommercialPreference::class,
                EditCommercialPreference::class,
                // CLA-623 (OPP-032) — the works awards, and the point of this
                // guard is visible here: two pages, read-only. No create and no
                // edit, because a works award is a snapshot of what TED
                // published and nobody edits it on screen.
                ListWorksAwards::class,
                ViewWorksAward::class,
                // CLA-753 (OPP-039) — the read-only management page
                // "Belgische markt": one page, no form, no action.
                BelgianMarketPage::class,
                // CLA-796 — the in-app user guide: one read-only page, same
                // access as the opportunities (super admins and admins).
                OpportunitiesDocumentation::class,
            ],
            $opportunityRoutes->all(),
        );
    }

    public function test_opportunities_registers_no_console_commands_beyond_the_digest_the_ingestion_orchestrator_and_the_manual_evaluator(): void
    {
        $opportunityCommands = array_filter(
            array_keys(Artisan::all()),
            static fn (string $name): bool => str_starts_with($name, 'opportunities:'),
        );

        $this->assertEqualsCanonicalizing(
            [
                'opportunities:send-weekly-digest',
                'opportunities:fetch-notices',
                // CLA-727 (T3) — the only evaluation trigger: manual, bounded by a
                // mandatory --limit, EU-guarded, and not on the scheduler (the
                // schedule test below still pins exactly the two TED entries).
                'opportunities:evaluate',
            ],
            array_values($opportunityCommands),
        );
    }

    public function test_opportunities_provider_is_loaded_and_registers_its_migration_path(): void
    {
        $this->assertTrue($this->app->providerIsLoaded(OpportunitiesServiceProvider::class));
        $this->assertDirectoryExists(module_path('Opportunities', 'database/migrations'));
    }

    public function test_opportunities_registers_its_two_ted_ingestion_schedules_and_the_daily_ted_evaluation(): void
    {
        // CLA-622 (OPP-031) — this guard used to assert there was exactly **one**
        // scheduled task, and that is precisely why adding the second had to be a
        // deliberate act. The call list of who just won a project does not grow
        // unless something feeds it, and until now only a person running the
        // command by hand did.
        $opportunityEvents = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'opportunities'))
            ->map(static fn ($event): string => (string) $event->command)
            ->values();

        // CLA-804 (S1) — the third entry: the daily TED evaluation.
        $this->assertCount(3, $opportunityEvents);

        $this->assertStringContainsString('opportunities:fetch-notices', $opportunityEvents->first());
        $this->assertStringContainsString('--source=ted ', $opportunityEvents->first().' ');
        $this->assertStringContainsString('--source=ted-works', $opportunityEvents[1]);
        $this->assertStringContainsString('opportunities:evaluate --source=ted --limit=100 --only-pending', $opportunityEvents->last());
    }

    /**
     * CLA-412 deliberately introduces Modules/Opportunities/Jobs/ (the TED
     * connector's FetchTedNoticesJob) -- the module's first real operational
     * surface. It remains dispatchable-but-not-automatic: not on the
     * scheduler and not dispatched from any boot/provider code (see
     * FetchTedNoticesJobTest). Mail, Notifications, Console, Policies, and
     * Http remain forbidden.
     */
    public function test_opportunities_defines_no_operational_directories(): void
    {
        $moduleRoot = base_path('Modules/Opportunities');

        foreach (['Notifications', 'Policies', 'Http'] as $operationalDirectory) {
            $this->assertFalse(
                File::isDirectory($moduleRoot.DIRECTORY_SEPARATOR.$operationalDirectory),
                "Expected no operational directory: {$operationalDirectory}",
            );
        }
    }

    public function test_previously_enabled_modules_remain_discoverable(): void
    {
        $enabled = array_map('strtolower', array_keys(Module::allEnabled()));

        foreach (['analytics', 'cafca', 'core', 'employee', 'fieldops', 'intelligence', 'mailing', 'performance', 'prospects', 'safety', 'website'] as $previouslyEnabled) {
            $this->assertContains($previouslyEnabled, $enabled);
        }
    }
}

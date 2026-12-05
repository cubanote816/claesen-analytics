<?php

namespace Modules\Prospects\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Modules\Prospects\Models\ContactLog;
use Modules\Prospects\Policies\ContactLogPolicy;
use Illuminate\Support\ServiceProvider;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\View\TablesRenderHook;
use Modules\Prospects\Console\Commands\SyncAftClubsCommand;
use Modules\Prospects\Console\Commands\SyncBrusselsClubsCommand;
use Modules\Prospects\Console\Commands\SyncRbfaGraphqlCommand;
use Modules\Prospects\DataSource\AfttPdfSource;
use Modules\Prospects\DataSource\BrusselsCadastreSource;
use Modules\Prospects\DataSource\RbfaGraphqlSource;
use Modules\Prospects\Filament\Resources\Prospects\Pages\ManageProspects;


class ProspectsServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Prospects';

    protected string $nameLower = 'prospects';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->name, 'database/migrations'));

        Gate::policy(ContactLog::class, ContactLogPolicy::class);
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        $this->app->when(SyncRbfaGraphqlCommand::class)
            ->needs(RbfaGraphqlSource::class)
            ->give(fn () => new RbfaGraphqlSource);

        $this->app->when(SyncAftClubsCommand::class)
            ->needs(AfttPdfSource::class)
            ->give(fn () => new AfttPdfSource);

        $this->app->when(SyncBrusselsClubsCommand::class)
            ->needs(BrusselsCadastreSource::class)
            ->give(fn () => new BrusselsCadastreSource);
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            \Modules\Prospects\Console\Commands\SyncValClubsCommand::class,
            \Modules\Prospects\Console\Commands\SyncLbfaClubsCommand::class,
            \Modules\Prospects\Console\Commands\SyncAftClubsCommand::class,
            \Modules\Prospects\Console\Commands\SyncTpvClubsCommand::class,
            \Modules\Prospects\Console\Commands\SyncHockeyClubsCommand::class,
            \Modules\Prospects\Console\Commands\SyncRbfaGraphqlCommand::class,
            \Modules\Prospects\Console\Commands\SyncBrusselsClubsCommand::class,
            \Modules\Prospects\Console\Commands\SyncMasterCommand::class,
            \Modules\Prospects\Console\Commands\ImportWorksLeadsCommand::class,
        ]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
         $this->app->booted(function () {
             $schedule = $this->app->make(\Illuminate\Console\Scheduling\Schedule::class);
             
             // Production scheduled jobs for syncing sports clubs
             $schedule->command('prospects:sync-val-clubs')->monthlyOn(1, '01:00');
             $schedule->command('prospects:sync-lbfa-clubs')->monthlyOn(1, '01:30');
             $schedule->command('prospects:sync-aft-clubs')->monthlyOn(1, '02:00');
             $schedule->command('prospects:sync-tpv-clubs')->monthlyOn(1, '02:30');
             $schedule->command('prospects:sync-hockey-clubs')->monthlyOn(1, '03:00');
             $schedule->command('prospects:sync-rbfa-graphql')->monthlyOn(1, '03:30');
             $schedule->command('prospects:sync-brussels-clubs')->monthlyOn(1, '04:00');

             // CLA-622 (OPP-031) — the second half of the call list's chain, and
             // the half that did not exist: the works ingestion marks award
             // notices, and only this turns them into leads.
             //
             // 45 minutes after the ingestion starts, and the importer is
             // idempotent and skips awards that already produced a lead, so
             // running it too early costs nothing: the next day catches up.
             $schedule->command('prospects:import-works-leads')->dailyAt('07:15');
         });
    }

    /**
     * Register translations.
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

    /**
     * Register config.
     */
    protected function registerConfig(): void
    {
        if ($this->app->configurationIsCached()) {
            return;
        }

        $configPath = module_path($this->name, config('modules.paths.generator.config.path'));

        if (is_dir($configPath)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($configPath));

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $config = str_replace($configPath.DIRECTORY_SEPARATOR, '', $file->getPathname());
                    $config_key = str_replace([DIRECTORY_SEPARATOR, '.php'], ['.', ''], $config);
                    $segments = explode('.', $this->nameLower.'.'.$config_key);

                    // Remove duplicated adjacent segments
                    $normalized = [];
                    foreach ($segments as $segment) {
                        if (end($normalized) !== $segment) {
                            $normalized[] = $segment;
                        }
                    }

                    $key = ($config === 'config.php') ? $this->nameLower : implode('.', $normalized);

                    $this->publishes([$file->getPathname() => config_path($config)], 'config');
                    $this->merge_config_from($file->getPathname(), $key);
                }
            }
        }
    }

    /**
     * Merge config from the given path recursively.
     */
    protected function merge_config_from(string $path, string $key): void
    {
        $existing = config($key, []);
        $module_config = require $path;

        config([$key => array_replace_recursive($existing, $module_config)]);
    }

    /**
     * Register views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/'.$this->nameLower);
        $sourcePath = module_path($this->name, 'resources/views');

        $this->publishes([$sourcePath => $viewPath], ['views', $this->nameLower.'-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->nameLower);

        Blade::componentNamespace(config('modules.namespace').'\\' . $this->name . '\\View\\Components', $this->nameLower);
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (config('view.paths') as $path) {
            if (is_dir($path.'/modules/'.$this->nameLower)) {
                $paths[] = $path.'/modules/'.$this->nameLower;
            }
        }

        return $paths;
    }
}

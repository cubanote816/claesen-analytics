<?php

namespace Modules\Intelligence\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class IntelligenceServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Intelligence';

    protected string $nameLower = 'intelligence';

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
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        $this->app->singleton(
            \Modules\Intelligence\Services\BiConfigService::class,
            \Modules\Intelligence\Services\BiConfigService::class
        );

        // CLA-714: AI provider and model per task: the screen setting, then config.
        $this->app->singleton(\Modules\Intelligence\TextGeneration\Drivers\FakeTextGenerationDriver::class);
        $this->app->singleton(
            \Modules\Intelligence\TextGeneration\TextGenerationManager::class,
            fn ($app) => new \Modules\Intelligence\TextGeneration\TextGenerationManager($app, [
                new \Modules\Intelligence\TextGeneration\ScreenTaskSettingsSource,    // per-task (most specific)
                new \Modules\Intelligence\TextGeneration\ScreenModuleSettingsSource,  // per-module (CLA-805)
                new \Modules\Intelligence\TextGeneration\ScreenGlobalSettingsSource,  // global (CLA-805)
                new \Modules\Intelligence\TextGeneration\ConfigTaskSettingsSource,    // task config from code
            ])
        );
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            \Modules\Intelligence\Console\Commands\SyncMirrorCommand::class,
            \Modules\Intelligence\Console\Commands\MapWarehouseCategoriesCommand::class,
            \Modules\Intelligence\Console\Commands\BuildMaterialBrain::class,
            \Modules\Intelligence\Console\Commands\BillingGuardianCommand::class,
            \Modules\Intelligence\Console\Commands\DismissPartialPaymentAlerts::class,
            \Modules\Intelligence\Console\Commands\TranslatePendingTranslationsCommand::class,
            \Modules\Intelligence\Console\Commands\RepriceAiUsageCommand::class,
            \Modules\Intelligence\Console\Commands\AiBalanceCommand::class,
            \Modules\Intelligence\Console\Commands\SendAiAlertsCommand::class,
        ]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(\Illuminate\Console\Scheduling\Schedule::class);
            // CLA-439 — el bridge FieldOps (MirrorRelation -> FoClient, FO-012;
            // MirrorRelationDelivery -> Complex, FO-013) nunca estuvo en ningún
            // schedule, solo se corría a mano. Encadenado acá con onSuccess() (no
            // after(), que corre incluso si el mirror falla) para que nunca lea
            // datos parciales/viejos del mirror. Orden importa: clients primero,
            // porque el sync de complexes solo importa deliveries cuyo relation_id
            // ya resolvió a un FoClient sincronizado (ver FO-013).
            $schedule->command('intelligence:sync-mirror')
                ->dailyAt('04:00')
                ->onSuccess(function () {
                    \Illuminate\Support\Facades\Artisan::call('fieldops:sync-clients-from-relations');
                    \Illuminate\Support\Facades\Artisan::call('fieldops:sync-complexes-from-relation-deliveries');
                });
            // Monthly Billing Guardian: day 2 of each month at 07:00 Brussels time.
            // Analyses the previous month so all data has settled.
            $schedule->command('intelligence:billing-guardian --previous-month')
                ->monthlyOn(2, '07:00')
                ->timezone('Europe/Brussels')
                ->withoutOverlapping();
            // CLA-746: daily AI alert (budget 80/100%, expiring credit, failing credentials)
            // to the active super_admin users, once per threshold, provider and period.
            $schedule->command('intelligence:ai-alerts')
                ->dailyAt('07:30')
                ->timezone('Europe/Brussels')
                ->withoutOverlapping();
            // CLA-780 S7: retry the `failed` translation states every night (they were never
            // retried). Capped at 200 provider calls per run so a provider outage cannot turn
            // into an unbounded bill; the next night continues with what is left.
            $schedule->command('intelligence:translate-pending --only-failed --max-calls=200')
                ->dailyAt('03:15')
                ->timezone('Europe/Brussels')
                ->withoutOverlapping();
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

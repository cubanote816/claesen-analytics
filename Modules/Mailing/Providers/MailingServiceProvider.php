<?php

namespace Modules\Mailing\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Mailing\Models\Campaign;
use Modules\Mailing\Policies\CampaignPolicy;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class MailingServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Mailing';

    protected string $nameLower = 'mailing';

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

        Gate::policy(Campaign::class, CampaignPolicy::class);

        \Livewire\Livewire::component('campaign-progress-watcher', \Modules\Mailing\Livewire\CampaignProgressWatcher::class);

        // Register Microsoft Graph Mail Driver
        \Illuminate\Support\Facades\Mail::extend('microsoft-graph', function (array $config) {
            return new \Modules\Mailing\Mail\Transport\MicrosoftGraphTransport(
                new \Modules\Mailing\Services\MicrosoftGraphService()
            );
        });

        // CLA-532: Mail::alwaysTo() only affects the default mailer instance;
        // MailManager keeps a separate instance per name, so the 'microsoft-graph'
        // mailer must be redirected explicitly. Applied whenever
        // config('mail.always_to') is non-empty (regardless of environment) —
        // in production it is expected to be [] so this branch is skipped.
        // Resolving the mailer builds the service + transport but makes no
        // external call.
        if ($globalTo = config('mail.always_to')) {
            \Illuminate\Support\Facades\Mail::mailer('microsoft-graph')->alwaysTo($globalTo);
        }
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            \Modules\Mailing\Console\ParseNdrBouncesCommand::class,
            \Modules\Mailing\Console\DispatchScheduledCampaignsCommand::class,
            \Modules\Mailing\Console\SelectAbWinnerCommand::class,
            \Modules\Mailing\Console\DispatchFollowUpsCommand::class,
            \Modules\Mailing\Console\CheckDeliverabilityAlertsCommand::class,
            \Modules\Mailing\Console\BackfillPreferenceSnapshotsCommand::class,
            \Modules\Mailing\Console\ScoreEngagementCommand::class,
        ]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(\Illuminate\Console\Scheduling\Schedule::class);
            $schedule->command('mailing:parse-bounces')->everyThirtyMinutes();
            $schedule->command('mailing:dispatch-scheduled')->everyMinute()->withoutOverlapping();
            $schedule->command('mailing:ab-select-winner')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('mailing:dispatch-followups')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('mailing:check-deliverability-alerts')->everyThirtyMinutes()->withoutOverlapping();
            // CLA-712: daily engagement scores for the hot leads list.
            $schedule->command('mailing:score-engagement')->dailyAt('06:00')->withoutOverlapping();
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

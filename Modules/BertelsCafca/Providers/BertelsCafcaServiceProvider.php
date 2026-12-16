<?php

namespace Modules\BertelsCafca\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\BertelsCafca\Console\Commands\SyncBertelsCafcaMirrorCommand;

/**
 * CLA-838 — Electro Bertels' own CAFCA mirror (daily at 04:30, after Claesen's 04:00 sync).
 */
class BertelsCafcaServiceProvider extends ServiceProvider
{
    protected string $name = 'BertelsCafca';

    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->loadMigrationsFrom(module_path($this->name, 'database/migrations'));
    }

    public function register(): void
    {
        //
    }

    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            // S10: after Claesen's `intelligence:sync-mirror` (04:00) so the two syncs never overlap.
            $schedule->command('bertels:sync-cafca-mirror')
                ->dailyAt('04:30')
                ->withoutOverlapping();
        });
    }

    protected function registerCommands(): void
    {
        $this->commands([
            SyncBertelsCafcaMirrorCommand::class,
        ]);
    }
}

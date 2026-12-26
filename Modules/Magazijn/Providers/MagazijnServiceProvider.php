<?php

namespace Modules\Magazijn\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Modules\Magazijn\Ai\IntelligenceProductPhotoReader;
use Modules\Magazijn\Ai\ProductPhotoReader;
use Modules\Magazijn\Cafca\CafcaProductSource;
use Modules\Magazijn\Cafca\SqlServerCafcaProductSource;
use Modules\Magazijn\Console\ImportCandidates;
use Modules\Magazijn\Console\ImportInventaris;
use Modules\Magazijn\Console\SyncCafca;

/**
 * KNX-77 — warehouse stock counting for Electro Bertels: CAFCA Bertels (read-only) to MySQL.
 */
class MagazijnServiceProvider extends ServiceProvider
{
    /** The module's own copy of the CAFCA connection; the SELECT-only guard lives on it. */
    public const CAFCA_CONNECTION = 'magazijn_cafca';

    /** KNX-85: the connection CafcaWriteBack writes through, created only when the kill switch is on. */
    public const CAFCA_WRITE_CONNECTION = 'magazijn_cafca_write';

    protected string $name = 'Magazijn';

    protected string $nameLower = 'magazijn';

    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->loadMigrationsFrom(module_path($this->name, 'database/migrations'));
    }

    public function register(): void
    {
        $this->registerConfig();
        $this->app->register(RouteServiceProvider::class);

        // MAG-15 S3: the AI provider behind "Invullen met AI"; another provider = another implementation or Intelligence config
        $this->app->bind(ProductPhotoReader::class, IntelligenceProductPhotoReader::class);

        $this->app->singleton(CafcaProductSource::class, function () {
            $connection = self::cafcaConnectionConfig();

            // An exact copy under another name, no database override: the guard below must
            // not reach the shared connection BertelsCafca also uses.
            config(['database.connections.'.self::CAFCA_CONNECTION => $connection]);
            DB::purge(self::CAFCA_CONNECTION);

            return new SqlServerCafcaProductSource(DB::connection(self::CAFCA_CONNECTION), config('magazijn.barcode_column'));
        });
    }

    /**
     * The configured CAFCA connection, to be copied under another name.
     *
     * @return array<string, mixed>
     */
    public static function cafcaConnectionConfig(): array
    {
        $base = config('magazijn.cafca_connection');
        $connection = config("database.connections.$base");

        if (! is_array($connection)) {
            throw new \RuntimeException("Magazijn: database connection [$base] is not configured (MAGAZIJN_CAFCA_CONNECTION).");
        }

        return $connection;
    }

    /** KNX-85: the SELECT-only connection (its guard is installed by resolving the source). */
    public static function readConnection(): Connection
    {
        app(CafcaProductSource::class);

        return DB::connection(self::CAFCA_CONNECTION);
    }

    protected function registerConfig(): void
    {
        if ($this->app->configurationIsCached()) {
            return;
        }

        $this->mergeConfigFrom(module_path($this->name, 'config/config.php'), $this->nameLower);
    }

    protected function registerCommands(): void
    {
        $this->commands([
            SyncCafca::class,
            ImportCandidates::class,
            ImportInventaris::class,
        ]);
    }

    protected function registerCommandSchedules(): void
    {
        $this->app->booted(fn () => self::schedule($this->app->make(Schedule::class)));
    }

    /**
     * README: every hour, from 6:00 to 19:00 (warehouse hours). `between()` reads the clock
     * when the event is registered, which `schedule:run` does every minute.
     */
    public static function schedule(Schedule $schedule): void
    {
        $schedule->command('magazijn:sync')
            ->hourly()
            ->between('6:00', '19:00')
            ->withoutOverlapping();
    }
}

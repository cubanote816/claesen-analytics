<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Cafca\CafcaProductSource;
use Modules\Magazijn\Providers\MagazijnServiceProvider;
use Tests\TestCase;

/** KNX-77 S2/S3: CAFCA connection and schedule as installed in this backoffice. */
class MagazijnModuleTest extends TestCase
{
    public function test_it_reads_the_bertels_cafca_database_by_default(): void
    {
        $this->assertSame('sqlsrv_bertels', config('magazijn.cafca_connection'));
        $this->assertArrayNotHasKey('cafca_database', config('magazijn'));
    }

    public function test_the_read_only_guard_stays_on_its_own_copy_of_the_connection(): void
    {
        FakeCafca::use();
        app(CafcaProductSource::class);

        $this->assertSame(config('database.connections.fake_cafca'), config('database.connections.magazijn_cafca'));
        // The shared connection still accepts writes; only the module's copy is SELECT-only.
        DB::connection('fake_cafca')->table('vendor')->insert(['id' => 9, 'vendor' => 'Test']);
        $this->assertSame(1, DB::connection('fake_cafca')->table('vendor')->where('id', 9)->count());
    }

    public function test_a_missing_connection_fails_with_a_clear_message(): void
    {
        config(['magazijn.cafca_connection' => 'does_not_exist']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Magazijn: database connection [does_not_exist] is not configured');
        app(CafcaProductSource::class);
    }

    public function test_sync_runs_every_hour_from_6_to_19(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event) => str_contains((string) $event->command, 'magazijn:sync'));
        $this->assertCount(1, $events);
        $event = $events->first();

        $this->assertSame('0 * * * *', $event->expression);
        $this->assertSame('Europe/Brussels', (string) $event->timezone);
        $this->assertTrue($event->withoutOverlapping);

        // The window is warehouse time, and between() reads the clock when the event is
        // registered: register it again at each moment, as schedule:run does every minute.
        $runsAt = function (string $time) use ($event): bool {
            Carbon::setTestNow(Carbon::parse("2026-12-22 $time", $event->timezone));
            $schedule = new Schedule($event->timezone);
            MagazijnServiceProvider::schedule($schedule);

            return $schedule->events()[0]->filtersPass($this->app);
        };
        $this->assertFalse($runsAt('05:00'));
        $this->assertTrue($runsAt('06:00'));
        $this->assertTrue($runsAt('19:00'));
        $this->assertFalse($runsAt('20:00'));
        Carbon::setTestNow();
    }
}

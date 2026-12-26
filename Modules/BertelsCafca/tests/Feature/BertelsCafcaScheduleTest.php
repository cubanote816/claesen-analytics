<?php

declare(strict_types=1);

namespace Modules\BertelsCafca\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * CLA-838 S10 — the Bertels CAFCA mirror runs daily at 04:30 (after Claesen's 04:00 sync)
 * and never overlaps itself.
 */
final class BertelsCafcaScheduleTest extends TestCase
{
    public function test_mirror_sync_is_scheduled_once_daily_at_0430_without_overlap(): void
    {
        $events = array_values(array_filter(
            app(Schedule::class)->events(),
            fn ($e): bool => str_contains((string) $e->command, 'bertels:sync-cafca-mirror'),
        ));

        $this->assertCount(1, $events);
        $this->assertSame('30 4 * * *', $events[0]->expression);
        $this->assertTrue($events[0]->withoutOverlapping);
    }

    public function test_claesen_mirror_sync_schedule_is_unchanged(): void
    {
        $events = array_values(array_filter(
            app(Schedule::class)->events(),
            fn ($e): bool => str_contains((string) $e->command, 'intelligence:sync-mirror'),
        ));

        $this->assertCount(1, $events);
        $this->assertSame('0 4 * * *', $events[0]->expression);
    }
}

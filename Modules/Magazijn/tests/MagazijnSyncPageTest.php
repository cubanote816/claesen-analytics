<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Pages\CafcaSyncPage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Magazijn\Models\SyncRun;
use Modules\Magazijn\Providers\MagazijnServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** KNX-78 S6: the CAFCA sync status and "Sync now". MAG-18 (ticket C): the runs as a sortable Filament table, summary and next sync. */
class MagazijnSyncPageTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel(); // runs one sync
        $this->signIn($this->officeUser());
    }

    public function test_the_page_lists_the_latest_runs_with_status_counts_and_error(): void
    {
        SyncRun::create(['started_at' => now()->subHour(), 'finished_at' => now()->subHour(), 'status' => 'failed', 'error' => 'Connection refused by CAFCA']);

        $this->get('/bertels/magazijn-sync')
            ->assertOk()
            ->assertSee('Connection refused by CAFCA')
            ->assertSee(__('magazijn.sync.status.ok'))
            ->assertSee(__('magazijn.sync.status.failed'));

        $ok = SyncRun::where('status', 'ok')->firstOrFail();
        Livewire::test(CafcaSyncPage::class)
            ->assertSee((string) $ok->products_read)
            ->assertViewHas('runs', fn ($runs) => $runs->count() === 2);
    }

    public function test_only_the_latest_twenty_runs_are_listed(): void
    {
        foreach (range(1, 25) as $i) {
            SyncRun::create(['started_at' => now()->subMinutes($i), 'status' => 'ok']);
        }

        Livewire::test(CafcaSyncPage::class)->assertViewHas('runs', fn ($runs) => $runs->count() === 20);
    }

    public function test_sync_now_queues_the_command(): void
    {
        Queue::fake();

        Livewire::test(CafcaSyncPage::class)
            ->callAction('sync_now')
            ->assertNotified(__('magazijn.notifications.sync_queued_title'));

        Queue::assertPushed(QueuedCommand::class, 1);
    }

    public function test_sync_now_is_disabled_while_a_run_is_running(): void
    {
        Queue::fake();
        SyncRun::create(['started_at' => now(), 'status' => 'running']);

        Livewire::test(CafcaSyncPage::class)
            ->assertActionDisabled('sync_now')
            ->callAction('sync_now');

        Queue::assertNothingPushed();
    }

    public function test_sync_now_is_disabled_while_the_sync_lock_is_taken(): void
    {
        Queue::fake();
        $lock = Cache::lock('magazijn-sync', 60);
        $this->assertTrue($lock->get());

        try {
            Livewire::test(CafcaSyncPage::class)
                ->assertActionDisabled('sync_now')
                ->callAction('sync_now');
            Queue::assertNothingPushed();
        } finally {
            $lock->release();
        }

        Livewire::test(CafcaSyncPage::class)->assertActionEnabled('sync_now');
    }

    public function test_a_crashed_run_does_not_block_sync_now_forever(): void
    {
        SyncRun::create(['started_at' => now()->subHours(3), 'status' => 'running']);

        Livewire::test(CafcaSyncPage::class)->assertActionEnabled('sync_now');
    }

    // ---- MAG-18 (ticket C): table, summary, next sync ----

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{running: SyncRun, failed: SyncRun, partial: SyncRun, ok: SyncRun} one run per status, oldest first */
    private function runsPerStatus(): array
    {
        SyncRun::query()->delete();
        $base = now()->startOfHour();

        return [
            'running' => SyncRun::create(['started_at' => $base->copy()->subHours(4), 'status' => 'running']),
            'failed' => SyncRun::create(['started_at' => $base->copy()->subHours(3), 'finished_at' => $base->copy()->subHours(3)->addMinute(), 'status' => 'failed', 'products_read' => 10, 'products_deactivated' => 1, 'error' => 'Boom']),
            'partial' => SyncRun::create(['started_at' => $base->copy()->subHours(2), 'finished_at' => $base->copy()->subHours(2)->addMinutes(2), 'status' => 'partial', 'products_read' => 50, 'products_deactivated' => 2, 'error' => 'Partial copy']),
            'ok' => SyncRun::create(['started_at' => $base->copy()->subHour(), 'finished_at' => $base->copy()->subHour()->addMinutes(3), 'status' => 'ok', 'products_read' => 100, 'products_deactivated' => 5, 'error' => 'Zed']),
        ];
    }

    public function test_every_column_sorts_both_ways_with_the_empty_values_last(): void
    {
        $r = $this->runsPerStatus();

        // Empty values stay last in both directions: the running run has no end and no error. The counts are
        // never empty (the columns default to 0), so the running run is simply the lowest.
        $expected = [
            'status' => [['running', 'failed', 'partial', 'ok'], ['ok', 'partial', 'failed', 'running']], // logical: running, failed, partial, ok
            'started_at' => [['running', 'failed', 'partial', 'ok'], ['ok', 'partial', 'failed', 'running']],
            'finished_at' => [['failed', 'partial', 'ok', 'running'], ['ok', 'partial', 'failed', 'running']],
            'products_read' => [['running', 'failed', 'partial', 'ok'], ['ok', 'partial', 'failed', 'running']],
            'products_deactivated' => [['running', 'failed', 'partial', 'ok'], ['ok', 'partial', 'failed', 'running']],
            'error' => [['failed', 'partial', 'ok', 'running'], ['ok', 'partial', 'failed', 'running']],
        ];

        foreach ($expected as $column => [$asc, $desc]) {
            $component = Livewire::test(CafcaSyncPage::class);
            $component->sortTable($column, 'asc')->assertCanSeeTableRecords(array_map(fn ($k) => $r[$k], $asc), inOrder: true);
            $component->sortTable($column, 'desc')->assertCanSeeTableRecords(array_map(fn ($k) => $r[$k], $desc), inOrder: true);
        }
    }

    public function test_every_data_column_of_the_table_is_sortable(): void
    {
        $columns = Livewire::test(CafcaSyncPage::class)->instance()->getTable()->getColumns();

        $this->assertSame(['status', 'started_at', 'finished_at', 'products_read', 'products_deactivated', 'error'], array_keys($columns));
        foreach ($columns as $name => $column) {
            $this->assertTrue($column->isSortable(), "$name must be sortable");
        }
    }

    public function test_the_table_starts_with_the_latest_run_and_shows_it_as_the_active_sort(): void
    {
        $r = $this->runsPerStatus();

        Livewire::test(CafcaSyncPage::class)
            ->assertCanSeeTableRecords([$r['ok'], $r['partial'], $r['failed'], $r['running']], inOrder: true)
            ->assertSee(__('magazijn.table.sorted_by', ['column' => __('magazijn.sync.columns.started_at'), 'direction' => __('magazijn.table.descending')]));
    }

    public function test_the_status_filter_narrows_the_runs(): void
    {
        $r = $this->runsPerStatus();

        Livewire::test(CafcaSyncPage::class)
            ->filterTable('status', 'failed')
            ->assertCanSeeTableRecords([$r['failed']])
            ->assertCanNotSeeTableRecords([$r['running'], $r['partial'], $r['ok']])
            ->filterTable('status', null)
            ->assertCanSeeTableRecords(array_values($r));
    }

    public function test_sorting_and_filtering_only_see_the_latest_twenty_runs(): void
    {
        SyncRun::query()->delete();
        // products_read grows with age: the five oldest runs would come first when ascending if the limit were applied after the sort
        $runs = collect(range(1, 25))->map(fn (int $i) => SyncRun::create(['started_at' => now()->subMinutes($i), 'finished_at' => now()->subMinutes($i), 'status' => $i > 22 ? 'failed' : 'ok', 'products_read' => 1000 - $i]));
        $hidden = $runs->slice(20);
        $shown = $runs->take(20);

        Livewire::test(CafcaSyncPage::class)
            ->sortTable('products_read', 'asc')
            ->assertCanSeeTableRecords($shown->sortBy('products_read')->values(), inOrder: true)
            ->assertCanNotSeeTableRecords($hidden)
            ->sortTable('started_at', 'asc')
            ->assertCountTableRecords(20)
            ->filterTable('status', 'failed')
            ->assertCountTableRecords(0); // the three failed runs are among the five hidden ones
    }

    public function test_the_difference_with_the_previous_ok_run_ignores_failed_runs_and_the_visible_order(): void
    {
        SyncRun::query()->delete();
        $t = now()->startOfHour();
        SyncRun::create(['started_at' => $t->copy()->subHours(4), 'finished_at' => $t->copy()->subHours(4), 'status' => 'ok', 'products_read' => 5000]);
        SyncRun::create(['started_at' => $t->copy()->subHours(3), 'finished_at' => $t->copy()->subHours(3), 'status' => 'failed', 'products_read' => 9999, 'error' => 'No luck']);
        SyncRun::create(['started_at' => $t->copy()->subHours(2), 'finished_at' => $t->copy()->subHours(2), 'status' => 'ok', 'products_read' => 5037]);
        SyncRun::create(['started_at' => $t->copy()->subHour(), 'finished_at' => $t->copy()->subHour(), 'status' => 'ok', 'products_read' => 5037]);
        SyncRun::create(['started_at' => $t, 'finished_at' => $t, 'status' => 'ok', 'products_read' => 5011]);

        foreach ([['started_at', 'asc'], ['started_at', 'desc'], ['products_read', 'desc']] as [$column, $direction]) {
            Livewire::test(CafcaSyncPage::class)
                ->sortTable($column, $direction)
                ->assertSee('+37') // against the ok run before the failed one
                ->assertSee("\u{2212}26")
                ->assertDontSee('+9999')
                ->assertDontSee('+0');
        }
    }

    public function test_the_difference_of_the_oldest_visible_run_uses_the_ok_run_before_the_twenty(): void
    {
        SyncRun::query()->delete();
        foreach (range(1, 21) as $i) {
            SyncRun::create(['started_at' => now()->subMinutes($i), 'finished_at' => now()->subMinutes($i), 'status' => 'ok', 'products_read' => $i === 21 ? 4000 : 4213]);
        }

        Livewire::test(CafcaSyncPage::class)->assertSee('+213');
    }

    public function test_the_summary_shows_the_last_finished_run_and_the_products_of_the_last_ok_run(): void
    {
        SyncRun::query()->delete();
        $ok = SyncRun::create(['started_at' => '2026-12-24 12:00:00', 'finished_at' => '2026-12-24 12:04:00', 'status' => 'ok', 'products_read' => 5298]);
        SyncRun::create(['started_at' => '2026-12-24 13:00:00', 'finished_at' => '2026-12-24 13:07:00', 'status' => 'failed', 'error' => 'Connection refused']);
        SyncRun::create(['started_at' => '2026-12-24 14:00:00', 'status' => 'running']);

        $page = Livewire::test(CafcaSyncPage::class);

        $page->assertSee(__('magazijn.sync.summary.last_sync'))
            ->assertSee('13:07')
            ->assertSee('24/12/2026')
            ->assertSee(__('magazijn.sync.status.failed'))
            ->assertSee(__('magazijn.sync.summary.products_read'))
            ->assertSee('5298')
            ->assertSee(__('magazijn.sync.summary.in_last_run'))
            ->assertSee(__('magazijn.sync.summary.next_sync'))
            ->assertSee(__('magazijn.sync.summary.schedule'));

        $ok->update(['started_at' => '2026-12-24 15:00:00', 'finished_at' => '2026-12-24 15:03:00']);
        Livewire::test(CafcaSyncPage::class)
            ->assertSee('15:03')
            ->assertSee(__('magazijn.sync.summary.finished_ok'));
    }

    public function test_the_summary_without_runs_shows_dashes_and_the_never_text(): void
    {
        SyncRun::query()->delete();

        Livewire::test(CafcaSyncPage::class)
            ->assertSee(__('magazijn.sync.summary.last_sync'))
            ->assertSee(__('magazijn.sync.never'))
            ->assertSeeHtml('class="bertels-summary-value">—<')
            ->assertDontSee(__('magazijn.sync.summary.finished_ok'))
            ->assertDontSee(__('magazijn.sync.summary.in_last_run'));
    }

    /** @return array<string, array{string, string}> */
    public static function nextSyncProvider(): array
    {
        return [
            'before the first run' => ['2026-12-24 05:30:00', '06:00'],
            'in the afternoon' => ['2026-12-24 14:26:00', '15:00'],
            'just after the last run of the day' => ['2026-12-24 18:30:00', 'tomorrow 06:00'],
            'at night' => ['2026-12-24 23:00:00', 'tomorrow 06:00'],
            'the 18:00 run itself is now, not next' => ['2026-12-24 18:00:00', 'tomorrow 06:00'],
            'the 6:00 run itself is now, not next' => ['2026-12-24 06:00:00', '07:00'],
            'between 17:00 and 18:00' => ['2026-12-24 17:59:00', '18:00'],
        ];
    }

    #[DataProvider('nextSyncProvider')]
    public function test_the_next_sync_is_the_next_hour_the_scheduler_really_runs(string $now, string $expected): void
    {
        Carbon::setTestNow(Carbon::parse($now));
        $text = str_starts_with($expected, 'tomorrow ') ? __('magazijn.sync.summary.tomorrow').' '.substr($expected, 9) : $expected;

        Livewire::test(CafcaSyncPage::class)
            ->assertSeeHtml('class="bertels-summary-value">'.$text.'<');
    }

    public function test_the_next_sync_follows_the_hours_the_scheduler_really_runs(): void
    {
        // Every hour of the day against the real schedule() (not a copy of its hours): 19:00 does NOT run,
        // because `between()` captures the clock a few milliseconds after :00, past the end bound 19:00:00.000.
        $due = [];
        foreach (range(0, 23) as $hour) {
            Carbon::setTestNow(Carbon::parse(sprintf('2026-12-24 %02d:00:00.250', $hour)));
            $schedule = new Schedule;
            MagazijnServiceProvider::schedule($schedule);
            $event = $schedule->events()[0];
            if ($event->isDue($this->app) && $event->filtersPass($this->app)) {
                $due[] = $hour;
            }
        }
        $this->assertSame(range(6, 18), $due);

        $page = Livewire::test(CafcaSyncPage::class)->instance();
        foreach ($due as $hour) {
            $this->assertSame($hour === 18 ? '2026-12-25 06:00' : sprintf('2026-12-24 %02d:00', $hour + 1), $page->nextSyncAt(Carbon::parse(sprintf('2026-12-24 %02d:00:00', $hour)))->format('Y-m-d H:i'));
        }
    }

    public function test_sync_now_reads_syncing_while_a_run_is_running(): void
    {
        SyncRun::create(['started_at' => now(), 'status' => 'running']);

        Livewire::test(CafcaSyncPage::class)
            ->assertSee(__('magazijn.sync.syncing'))
            ->assertSeeHtml('bertels-syncing');
    }

    public function test_sync_now_reads_sync_now_when_idle(): void
    {
        Livewire::test(CafcaSyncPage::class)
            ->assertSee(__('magazijn.actions.sync_now'))
            ->assertDontSee(__('magazijn.sync.syncing'))
            ->assertDontSeeHtml('bertels-syncing');
    }

    public function test_the_page_polls_and_the_breadcrumb_is_warehouse_then_the_page(): void
    {
        $this->get('/bertels/magazijn-sync')
            ->assertOk()
            ->assertSee('wire:poll.10s', false)
            ->assertSee('bertels-table-sync', false)
            ->assertSeeInOrder([__('navigation.groups.magazijn'), __('magazijn.sync.navigation_label')]);
    }
}

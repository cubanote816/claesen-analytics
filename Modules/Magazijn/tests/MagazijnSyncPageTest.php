<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Pages\CafcaSyncPage;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Magazijn\Models\SyncRun;
use Tests\TestCase;

/** KNX-78 S6: the CAFCA sync status and "Sync now". */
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
}

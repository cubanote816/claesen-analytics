<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ViewStock;
use App\Filament\Bertels\Magazijn\Resources\StockResource\RelationManagers\CafcaWritesRelationManager;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Modules\Magazijn\Models\CafcaWrite;
use Modules\Magazijn\Services\AppLocation;
use Modules\Magazijn\Services\CafcaWriteBack;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;

/** KNX-85 S6.8: "Naar CAFCA" in the Voorraad list (single and bulk) and the write history of the detail page. */
class CafcaWritePanelTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->switchOn();
        $this->user = $this->signIn($this->writer());
        $this->at('2026-12-24 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function action(string $reference = 'ARM-LED-400'): TestAction
    {
        return TestAction::make('send_to_cafca')->table($this->product($reference));
    }

    /** @return array{title: string, body: string} the last notification */
    private function lastNotification(): array
    {
        app(NotificationMailbox::class)->flush();
        $component = new Notifications;
        $component->mount();
        $component->pullNotifications();
        $last = $component->notifications->last();

        return ['title' => (string) $last->getTitle(), 'body' => (string) $last->getBody()];
    }

    public function test_the_actions_are_hidden_with_the_switch_off_or_without_the_permission(): void
    {
        $this->counted('ARM-LED-400', '8', $this->user);

        Livewire::test(ListStock::class)->assertActionVisible($this->action());

        config(['magazijn.cafca_writeback.enabled' => false]);
        Livewire::test(ListStock::class)->assertActionHidden($this->action());
        Livewire::test(ViewStock::class, ['record' => $this->product('ARM-LED-400')->id])->assertActionHidden('send_to_cafca');

        $this->switchOn();
        $this->signIn($this->officeUser(['email' => 'zonder@bertels.test']));
        Livewire::test(ListStock::class)->assertActionHidden($this->action());
    }

    public function test_the_action_only_shows_on_counted_products(): void
    {
        $this->counted('ARM-LED-400', '8', $this->user);

        Livewire::test(ListStock::class)->assertActionVisible($this->action())->assertActionHidden($this->action('KAB-EXVB-4X16'));
    }

    public function test_the_confirmation_shows_before_and_after_per_product(): void
    {
        $this->counted('ARM-LED-400', '8', $this->user);
        $this->at('2026-12-24 10:05:00');

        $html = Livewire::test(ListStock::class)->mountAction($this->action())->instance()->getMountedAction()->getModalDescription();

        $this->assertStringContainsString('ARM-LED-400', (string) $html);
        $this->assertStringContainsString('5', (string) $html);
        $this->assertStringContainsString('8', (string) $html);
        $this->assertStringContainsString('HG', (string) $html);
        $this->assertSame(0, CafcaWrite::count());
        $this->assertFalse($this->writeConnectionWasCreated());
    }

    public function test_the_single_action_sends_and_says_so(): void
    {
        $product = $this->counted('ARM-LED-400', '8', $this->user);
        $this->at('2026-12-24 10:05:00');

        Livewire::test(ListStock::class)->callAction($this->action(), ['force' => false])->assertHasNoActionErrors()->assertNotified();

        $this->assertCount(3, $this->snapshot()['stock_history']);
        $this->assertEquals(8.0, $this->cafca()->table('stock_location')->where('art_id', 10001)->value('qty_on_stock'));
        $this->assertSame('done', CafcaWrite::sole()->status);
        $this->assertSame($product->id, CafcaWrite::sole()->product_id);
    }

    public function test_the_single_action_on_the_detail_page(): void
    {
        $this->counted('ARM-LED-400', '8', $this->user);
        $this->at('2026-12-24 10:05:00');

        Livewire::test(ViewStock::class, ['record' => $this->product('ARM-LED-400')->id])->callAction('send_to_cafca', ['force' => false])->assertHasNoActionErrors();

        $this->assertSame('done', CafcaWrite::sole()->status);
    }

    public function test_the_bulk_action_summarises_sent_changed_and_failed(): void
    {
        $this->at('2026-12-01 08:00:00');
        $moved = $this->counted('KAB-EXVB-4X16', '10', $this->user);
        $this->at('2026-12-24 09:00:00');
        $led = $this->counted('ARM-LED-400', '8', $this->user);
        $multi = $this->counted('KAB-XVB-3G25', '1', $this->user);
        $changed = $this->counted('KAB-SCH-16', '9', $this->user);
        $this->cafca()->table('stock_location')->where('art_id', 10100)->where('art_type', 1)->update(['qty_on_stock' => 99]);
        $this->at('2026-12-24 10:05:00');

        $page = Livewire::test(ListStock::class)
            ->callTableBulkAction('send_to_cafca', [$led, $moved, $multi, $changed], ['force' => false])
            ->assertHasNoTableBulkActionErrors();

        $notification = $this->lastNotification();
        $this->assertSame(__('magazijn.cafca.summary.title'), $notification['title']);
        $this->assertStringContainsString(__('magazijn.cafca.summary.sent').': 1', $notification['body']);
        $this->assertStringContainsString(__('magazijn.cafca.summary.changed').': 2', $notification['body']);
        $this->assertStringContainsString(__('magazijn.cafca.summary.no_signature').': 0', $notification['body']);
        $this->assertStringContainsString(__('magazijn.cafca.summary.failed').': 1', $notification['body']);
        // Only the first one was written
        $this->assertCount(3, $this->snapshot()['stock_history']);
        $this->assertSame(['done', 'failed', 'failed'], CafcaWrite::orderBy('id')->pluck('status')->all());
    }

    public function test_the_bulk_action_with_force_sends_a_product_that_moved(): void
    {
        $this->at('2026-12-01 08:00:00');
        $moved = $this->counted('KAB-EXVB-4X16', '10', $this->user);
        $this->at('2026-12-24 10:05:00');

        Livewire::test(ListStock::class)->callTableBulkAction('send_to_cafca', [$moved], ['force' => true]);

        $this->assertTrue(CafcaWrite::sole()->forced);
        $this->assertStringContainsString(__('magazijn.cafca.summary.sent').': 1', $this->lastNotification()['body']);
    }

    public function test_the_bulk_summary_counts_a_user_without_cafca_login(): void
    {
        $this->signIn($this->writer(['email' => 'nobody@bertels.test', 'cafca_login' => null]));
        $led = $this->counted('ARM-LED-400', '8', $this->user);
        $before = $this->snapshot();

        Livewire::test(ListStock::class)->callTableBulkAction('send_to_cafca', [$led], ['force' => false]);

        $this->assertStringContainsString(__('magazijn.cafca.summary.no_signature').': 1', $this->lastNotification()['body']);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_user_without_the_permission_cannot_call_the_bulk_action(): void
    {
        $led = $this->counted('ARM-LED-400', '8', $this->user);
        $before = $this->snapshot();
        $this->signIn($this->officeUser(['email' => 'zonder@bertels.test']));

        Livewire::test(ListStock::class)->assertTableBulkActionHidden('send_to_cafca');

        $this->expectException(AssertionFailedError::class);
        try {
            Livewire::test(ListStock::class)->callTableBulkAction('send_to_cafca', [$led], ['force' => false]);
        } finally {
            $this->assertSame($before, $this->snapshot());
            $this->assertSame(0, CafcaWrite::count());
        }
    }

    public function test_the_detail_shows_the_write_history_read_only(): void
    {
        $product = $this->counted('ARM-LED-400', '8', $this->user);
        $this->at('2026-12-24 10:05:00');
        app(CafcaWriteBack::class)->send($product, $this->user);
        $audit = CafcaWrite::sole();

        Livewire::test(CafcaWritesRelationManager::class, ['ownerRecord' => $product, 'pageClass' => ViewStock::class])
            ->assertCanSeeTableRecords([$audit])
            ->assertTableColumnStateSet('cafca_login', 'HG', $audit)
            ->assertTableColumnStateSet('user.name', 'Lien Smet', $audit)
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete');
        $this->get("/bertels/magazijn-stock/{$product->id}")->assertOk()->assertSee(__('magazijn.cafca.history.heading'));
    }

    public function test_the_location_operation_is_offered_for_an_article_without_a_location_row(): void
    {
        $product = $this->counted('MOF-GIET-16', '4', $this->user);
        app(AppLocation::class)->assign($product, $this->user, 'Magazijn', 'B1');
        $this->at('2026-12-24 10:05:00');

        $html = (string) Livewire::test(ListStock::class)->mountAction($this->action('MOF-GIET-16'))->instance()->getMountedAction()->getModalDescription();

        $this->assertStringContainsString('B1', $html);
        $this->assertSame(0, CafcaWrite::count());
    }
}

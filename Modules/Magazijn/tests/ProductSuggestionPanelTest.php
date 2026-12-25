<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\ProductSuggestionResource;
use App\Filament\Bertels\Magazijn\Resources\ProductSuggestionResource\Pages\ListProductSuggestions;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Columns\Column;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Exceptions\SuggestionNotPendingException;
use Modules\Magazijn\Models\ProductSuggestion;
use Modules\Magazijn\Services\ProductSuggestions;
use Tests\TestCase;

/** MAG-21 S7: the "Aanvullingen" screen of the Bertels panel — what the warehouse found, for the office to enter in CAFCA. */
class ProductSuggestionPanelTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private User $office;

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        Storage::fake('public');
        $this->reporter = $this->officeUser(['name' => 'Jan Peeters']);
        $this->office = $this->signIn($this->officeUser(['name' => 'Lien Smet']));
    }

    private function suggestion(string $reference, string $field = 'barcode', array $attributes = []): ProductSuggestion
    {
        return ProductSuggestion::create($attributes + [
            'product_id' => $this->product($reference)->id, 'field' => $field, 'value' => $field === 'barcode' ? '4006381333931' : 'Philips',
            'source' => 'scan', 'status' => 'pending', 'suggested_by' => $this->reporter->id, 'client_uuid' => (string) Str::uuid(),
        ]);
    }

    /** @param  list<int>  $ids */
    private function assertOrder(Testable $table, array $ids, string $message): void
    {
        $records = $table->instance()->getTableRecords();
        $actual = collect($records instanceof Paginator ? $records->items() : $records)->pluck('id')->all();
        $this->assertSame($ids, $actual, $message);
    }

    // S7 — access
    public function test_a_bertels_user_opens_the_screen_and_a_claesen_admin_does_not(): void
    {
        $this->assertTrue(ProductSuggestionResource::canAccess());
        $this->get('/bertels/magazijn-aanvullingen')->assertOk();

        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['admin']));
        $this->assertFalse(ProductSuggestionResource::canAccess());
        $this->get('/bertels/magazijn-aanvullingen')->assertForbidden();
    }

    public function test_a_guest_is_sent_to_the_login_and_a_claesen_super_admin_gets_in(): void
    {
        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['super_admin']));
        $this->get('/bertels/magazijn-aanvullingen')->assertOk();

        auth()->logout();
        $this->get('/bertels/magazijn-aanvullingen')->assertRedirect();
    }

    public function test_suggestions_are_never_created_edited_or_deleted_by_hand(): void
    {
        $row = $this->suggestion('GEREED-100');

        $this->assertFalse(ProductSuggestionResource::canCreate());
        $this->assertFalse(ProductSuggestionResource::canEdit($row));
        $this->assertFalse(ProductSuggestionResource::canDelete($row));
        $this->assertFalse(ProductSuggestionResource::canDeleteAny());
        $this->assertSame(['index'], array_keys(ProductSuggestionResource::getPages()));
    }

    // S7 — menu
    public function test_the_menu_label_and_position(): void
    {
        $this->assertSame('Missing data', ProductSuggestionResource::getNavigationLabel());
        $this->assertSame('Warehouse', ProductSuggestionResource::getNavigationGroup());
        $this->assertSame(4, ProductSuggestionResource::getNavigationSort());
        app()->setLocale('nl');
        $this->assertSame('Aanvullingen', ProductSuggestionResource::getNavigationLabel());
    }

    // S7 — tabs
    public function test_the_tabs_are_waiting_entered_rejected_filled_by_sync_and_all_with_waiting_the_default(): void
    {
        $page = Livewire::test(ListProductSuggestions::class);

        $this->assertSame(['pending', 'entered', 'rejected', 'filled_by_sync', 'all'], array_keys($page->instance()->getCachedTabs()));
        $this->assertSame(['Waiting', 'Entered in CAFCA', 'Rejected', 'Filled by sync', 'All'], array_values(array_map(fn ($tab) => $tab->getLabel(), $page->instance()->getCachedTabs())));
        $this->assertSame('pending', $page->get('activeTab'));
    }

    public function test_every_tab_shows_only_its_status_and_all_shows_everything(): void
    {
        $records = collect(ProductSuggestion::STATUSES)->mapWithKeys(fn (string $status) => [$status => $this->suggestion('GEREED-100', 'brand', ['status' => $status])]);

        foreach (ProductSuggestion::STATUSES as $status) {
            Livewire::test(ListProductSuggestions::class)->set('activeTab', $status)
                ->assertCanSeeTableRecords([$records[$status]])->assertCanNotSeeTableRecords($records->except($status)->values());
        }
        Livewire::test(ListProductSuggestions::class)->set('activeTab', 'all')->assertCanSeeTableRecords($records->values());
        Livewire::test(ListProductSuggestions::class)->assertCanSeeTableRecords([$records['pending']])->assertCanNotSeeTableRecords([$records['entered']]);
    }

    // S7 — the list
    public function test_the_list_shows_the_product_the_cafca_value_the_suggestion_the_source_and_who(): void
    {
        $barcode = $this->suggestion('ARM-LED-400', 'barcode', ['source' => 'ai']);
        $brand = $this->suggestion('GEREED-100', 'brand', ['source' => 'manual']);

        Livewire::test(ListProductSuggestions::class)
            ->assertCanSeeTableRecords([$barcode, $brand])
            ->assertTableColumnExists('photo')
            ->assertTableColumnStateSet('product.reference', 'ARM-LED-400', $barcode)
            ->assertTableColumnStateSet('product.name', 'Led-armatuur sportveld 400 W', $barcode)
            ->assertTableColumnStateSet('field', 'barcode', $barcode)
            ->assertTableColumnStateSet('cafca_value', '2900000001015', $barcode)
            ->assertTableColumnStateSet('cafca_value', null, $brand)
            ->assertTableColumnStateSet('value', '4006381333931', $barcode)
            ->assertTableColumnStateSet('value', 'Philips', $brand)
            ->assertTableColumnStateSet('source', 'ai', $barcode)
            ->assertTableColumnStateSet('suggester.name', 'Jan Peeters', $barcode)
            ->assertTableColumnStateSet('status', 'pending', $barcode)
            ->assertTableColumnExists('suggested_at');
    }

    public function test_the_cafca_value_of_a_brand_row_is_the_brand_of_the_product(): void
    {
        $brand = $this->suggestion('ARM-LED-400', 'brand');

        Livewire::test(ListProductSuggestions::class)->assertTableColumnStateSet('cafca_value', 'Lumtec', $brand);
    }

    public function test_a_guest_suggestion_says_who_the_guest_was(): void
    {
        $this->mirrorCafcaUsers();
        $guest = $this->suggestion('GEREED-100', 'brand', ['guest_cafca_user_id' => 6, 'guest_cafca_login' => 'JP']);

        Livewire::test(ListProductSuggestions::class)->assertTableColumnFormattedStateSet('suggester.name', 'Guest of Jan Peeters (JP)', $guest);
    }

    public function test_the_photo_cell_shows_the_product_photo_or_the_empty_box(): void
    {
        $with = $this->suggestion('ARM-LED-400');
        $this->product('ARM-LED-400')->addMedia(UploadedFile::fake()->image('a.jpg', 40, 40))->toMediaCollection('photos');

        Livewire::test(ListProductSuggestions::class)->assertSeeHtml('class="bertels-photo"')->assertDontSeeHtml('bertels-photo-empty');

        $with->delete();
        $this->suggestion('GEREED-100');
        Livewire::test(ListProductSuggestions::class)->assertSeeHtml('bertels-photo bertels-photo-empty')->assertSee('No photo');
    }

    public function test_search_finds_reference_description_and_suggested_value(): void
    {
        $arm = $this->suggestion('ARM-LED-400');
        $bare = $this->suggestion('GEREED-100', 'brand');

        Livewire::test(ListProductSuggestions::class)
            ->searchTable('ARM-LED')->assertCanSeeTableRecords([$arm])->assertCanNotSeeTableRecords([$bare])
            ->searchTable('Kabelschaar')->assertCanSeeTableRecords([$bare])->assertCanNotSeeTableRecords([$arm])
            ->searchTable('Philips')->assertCanSeeTableRecords([$bare])->assertCanNotSeeTableRecords([$arm])
            ->searchTable('4006381333931')->assertCanSeeTableRecords([$arm])->assertCanNotSeeTableRecords([$bare]);
    }

    public function test_the_filters_field_and_source(): void
    {
        $barcode = $this->suggestion('ARM-LED-400', 'barcode', ['source' => 'scan']);
        $brand = $this->suggestion('GEREED-100', 'brand', ['source' => 'ai']);

        Livewire::test(ListProductSuggestions::class)
            ->filterTable('field', 'brand')->assertCanSeeTableRecords([$brand])->assertCanNotSeeTableRecords([$barcode])
            ->removeTableFilters()
            ->filterTable('source', 'scan')->assertCanSeeTableRecords([$barcode])->assertCanNotSeeTableRecords([$brand]);
    }

    // S7 — sorting, empties last
    public function test_every_column_sorts(): void
    {
        $columns = Livewire::test(ListProductSuggestions::class)->instance()->getTable()->getColumns();

        $this->assertSame([], collect($columns)->filter(fn (Column $column): bool => ! $column->isSortable())->keys()->all());
    }

    public function test_it_sorts_by_the_cafca_value_with_empty_last_in_both_directions(): void
    {
        $zed = $this->suggestion('KAB-SCH-16', 'brand');        // CAFCA brand Kabelpro
        $lum = $this->suggestion('ARM-LED-400', 'brand');       // CAFCA brand Lumtec
        $empty = $this->suggestion('GEREED-100', 'brand');      // no brand in CAFCA

        $this->assertOrder(Livewire::test(ListProductSuggestions::class)->sortTable('cafca_value', 'asc'), [$zed->id, $lum->id, $empty->id], 'asc');
        $this->assertOrder(Livewire::test(ListProductSuggestions::class)->sortTable('cafca_value', 'desc'), [$lum->id, $zed->id, $empty->id], 'desc');
    }

    public function test_it_sorts_by_photo_reference_value_who_and_status(): void
    {
        $arm = $this->suggestion('ARM-LED-400', 'barcode', ['value' => '5901234123457']);
        $bare = $this->suggestion('GEREED-100', 'brand', ['value' => 'Albert', 'suggested_by' => $this->office->id]);
        $this->product('ARM-LED-400')->addMedia(UploadedFile::fake()->image('a.jpg', 40, 40))->toMediaCollection('photos');

        $sorts = fn (string $column, string $direction) => Livewire::test(ListProductSuggestions::class)->set('activeTab', 'all')->sortTable($column, $direction);
        $this->assertOrder($sorts('photo', 'asc'), [$bare->id, $arm->id], 'photo asc: without first');
        $this->assertOrder($sorts('photo', 'desc'), [$arm->id, $bare->id], 'photo desc');
        $this->assertOrder($sorts('product.reference', 'asc'), [$arm->id, $bare->id], 'reference asc');
        $this->assertOrder($sorts('value', 'asc'), [$arm->id, $bare->id], 'value asc: digits before letters');
        $this->assertOrder($sorts('value', 'desc'), [$bare->id, $arm->id], 'value desc');
        $this->assertOrder($sorts('suggester.name', 'asc'), [$arm->id, $bare->id], 'Jan before Lien');
        $this->assertOrder($sorts('suggester.name', 'desc'), [$bare->id, $arm->id], 'Lien before Jan');

        $arm->update(['status' => 'rejected', 'reason' => 'x']);
        $this->assertOrder($sorts('status', 'asc'), [$bare->id, $arm->id], 'waiting before rejected');
        $this->assertOrder($sorts('status', 'desc'), [$arm->id, $bare->id], 'rejected before waiting');
    }

    public function test_the_default_order_is_the_newest_suggestion_first(): void
    {
        $old = $this->suggestion('ARM-LED-400', 'barcode', ['suggested_at' => now()->subDay()]);
        $new = $this->suggestion('GEREED-100', 'brand', ['suggested_at' => now()]);

        $this->assertOrder(Livewire::test(ListProductSuggestions::class), [$new->id, $old->id], 'newest first');
    }

    // S7 — actions
    public function test_the_row_actions_are_icons_in_the_resolve_column_and_only_for_waiting_rows(): void
    {
        $row = $this->suggestion('GEREED-100');
        $table = Livewire::test(ListProductSuggestions::class)->instance()->getTable();

        $this->assertSame('Resolve', (string) $table->getRecordActionsColumnLabel());
        $actions = collect($table->getRecordActions())->flatMap(fn ($action) => [$action->getName() => $action->record($row)])->filter(fn (Action $a) => $a->isVisible());
        $this->assertSame(['mark_entered', 'reject'], $actions->keys()->all());
        foreach ($actions as $name => $action) {
            $this->assertTrue($action->isIconButton(), "$name is icon only");
            $this->assertSame($action->getLabel(), $action->getTooltip());
        }
        $this->assertSame(['Entered in CAFCA', 'Reject'], $actions->map(fn (Action $a) => $a->getLabel())->values()->all());

        $done = $this->suggestion('GEREED-100', 'brand', ['status' => 'entered']);
        Livewire::test(ListProductSuggestions::class)->set('activeTab', 'entered')
            ->assertActionHidden(TestAction::make('mark_entered')->table($done))
            ->assertActionHidden(TestAction::make('reject')->table($done));
    }

    public function test_entered_in_cafca_closes_the_suggestion_with_who_and_when_and_changes_nothing_else(): void
    {
        $row = $this->suggestion('GEREED-100');
        $product = $this->product('GEREED-100');
        $before = $product->getAttributes();

        Livewire::test(ListProductSuggestions::class)
            ->callAction(TestAction::make('mark_entered')->table($row))
            ->assertHasNoActionErrors()->assertNotified('Marked as entered in CAFCA');

        $row->refresh();
        $this->assertSame('entered', $row->status);
        $this->assertSame($this->office->id, $row->resolved_by);
        $this->assertNotNull($row->resolved_at);
        $this->assertSame('4006381333931', $row->value);
        $this->assertSame($before, $product->fresh()->getAttributes(), 'the product itself is not touched: CAFCA brings it with the next copy');
    }

    public function test_reject_needs_a_reason_and_keeps_it(): void
    {
        $row = $this->suggestion('GEREED-100');

        foreach ([['reason' => null], ['reason' => str_repeat('x', 501)]] as $data) {
            Livewire::test(ListProductSuggestions::class)->callAction(TestAction::make('reject')->table($row), $data)->assertHasActionErrors(['reason']);
        }
        $this->assertSame('pending', $row->fresh()->status);

        Livewire::test(ListProductSuggestions::class)->callAction(TestAction::make('reject')->table($row), ['reason' => '  Verkeerd artikel  '])
            ->assertHasNoActionErrors()->assertNotified('Rejected');

        $row->refresh();
        $this->assertSame(['rejected', 'Verkeerd artikel', $this->office->id], [$row->status, $row->reason, $row->resolved_by]);
        $this->assertNotNull($row->resolved_at);
    }

    public function test_a_row_that_was_handled_meanwhile_cannot_be_handled_again_and_the_action_is_gone(): void
    {
        $row = $this->suggestion('GEREED-100');
        $stale = ProductSuggestion::find($row->id);
        $row->update(['status' => 'filled_by_sync', 'resolved_at' => now()]);

        try {
            app(ProductSuggestions::class)->markEntered($stale, $this->office);
            $this->fail('A handled suggestion cannot be handled again.');
        } catch (SuggestionNotPendingException) {
            // expected: the CAFCA copy closed it first
        }
        $this->assertSame(['filled_by_sync', null], [$row->fresh()->status, $row->fresh()->resolved_by]);

        Livewire::test(ListProductSuggestions::class)->set('activeTab', 'all')->assertActionHidden(TestAction::make('mark_entered')->table($row));
    }

    // MAG-22 — Stock
    public function test_stock_shows_the_product_photo_thumbnail_when_present_and_sorts_by_it(): void
    {
        $with = $this->product('ARM-LED-400');
        $with->addMedia(UploadedFile::fake()->image('a.jpg', 40, 40))->toMediaCollection('photos');
        $without = $this->product('KAB-SCH-16');

        $page = Livewire::test(ListStock::class)->assertTableColumnExists('photo');
        $page->assertSeeHtml('class="bertels-photo"');
        $page->assertSeeHtml($with->getMedia('photos')->last()->getUrl());

        $this->assertTrue(Livewire::test(ListStock::class)->instance()->getTable()->getColumn('photo')->isSortable());
        $ids = fn (string $direction) => collect(Livewire::test(ListStock::class)->sortTable('photo', $direction)->instance()->getTableRecords()->items())->pluck('id');
        $this->assertSame($with->id, $ids('desc')->first(), 'with a photo first when descending');
        $this->assertNotSame($with->id, $ids('asc')->first(), 'without a photo first when ascending');
    }
}

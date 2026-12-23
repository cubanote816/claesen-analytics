<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ViewStock;
use App\Filament\Bertels\Magazijn\Resources\StockResource\RelationManagers\LocationChangesRelationManager;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\LocationChange;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\AppLocation;
use Tests\TestCase;

/** KNX-83 S5, S6: badge, filter, actions and history of app-assigned locations in the Bertels panel. */
class AppLocationPanelTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    private User $office;

    private Product $free;

    private Product $appProduct;

    private Product $placed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->office = $this->signIn($this->officeUser(['name' => 'Lien Smet']));
        $this->placed = $this->product('ARM-LED-400');
        $this->free = $this->make('FREE-1');
        $this->appProduct = $this->make('APP-1');
        app(AppLocation::class)->assign($this->appProduct, $this->office, 'Magazijn', 'B-12');
        $this->appProduct->refresh();
    }

    private function make(string $reference): Product
    {
        return Product::create([
            'cafca_id' => "$reference-1", 'reference' => $reference, 'name' => "Artikel $reference", 'unit' => 'st',
            'warehouse' => 'Magazijn', 'location' => 'Magazijn', 'is_active' => true,
        ]);
    }

    public function test_an_app_location_is_a_warning_badge_and_a_cafca_one_is_plain_text(): void
    {
        $page = Livewire::test(ListStock::class)
            ->assertTableColumnStateSet('location', 'B-12', $this->appProduct)
            ->assertTableColumnStateSet('location', 'A-01-3', $this->placed)
            ->assertTableColumnStateSet('location', 'Magazijn', $this->free);

        $column = $page->instance()->getTable()->getColumn('location');
        $column->record($this->appProduct);
        $this->assertTrue($column->isBadge());
        $this->assertSame('warning', $column->getColor('B-12'));
        $this->assertStringContainsString('Lien Smet', (string) $column->getTooltip('B-12'));

        foreach ([$this->placed, $this->free] as $plain) {
            $column->record($plain);
            $this->assertFalse($column->isBadge());
            $this->assertNull($column->getTooltip('x'));
        }
    }

    public function test_the_filter_shows_only_products_with_an_app_location(): void
    {
        Livewire::test(ListStock::class)
            ->assertTableFilterExists('app_location')
            ->filterTable('app_location', true)
            ->assertCanSeeTableRecords([$this->appProduct])
            ->assertCanNotSeeTableRecords([$this->free, $this->placed]);
    }

    public function test_search_finds_the_app_position(): void
    {
        Livewire::test(ListStock::class)->searchTable('B-12')
            ->assertCanSeeTableRecords([$this->appProduct])->assertCanNotSeeTableRecords([$this->free]);
    }

    public function test_assign_creates_the_location_under_the_office_user_with_history(): void
    {
        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('assign_location')->table($this->free), ['warehouse' => 'Magazijn', 'position' => ' C-4 '])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $fresh = $this->free->fresh();
        $this->assertSame(['Magazijn', 'C-4', $this->office->id], [$fresh->app_warehouse, $fresh->app_position, $fresh->app_location_by]);
        $change = LocationChange::where('product_id', $this->free->id)->sole();
        $this->assertSame(['set', $this->office->id], [$change->action, $change->user_id]);
    }

    public function test_the_modal_opens_with_the_current_app_location_and_offers_the_cafca_warehouses(): void
    {
        Livewire::test(ListStock::class)
            ->mountAction(TestAction::make('assign_location')->table($this->appProduct))
            ->assertActionDataSet(['warehouse' => 'Magazijn', 'position' => 'B-12']);
    }

    public function test_changing_a_location_writes_a_change_row(): void
    {
        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('assign_location')->table($this->appProduct), ['warehouse' => 'Magazijn', 'position' => 'D-1'])
            ->assertHasNoActionErrors();

        $this->assertSame('D-1', $this->appProduct->fresh()->app_position);
        $this->assertSame(['set', 'change'], LocationChange::where('product_id', $this->appProduct->id)->orderBy('id')->pluck('action')->all());
    }

    public function test_invalid_input_is_rejected_and_nothing_is_stored(): void
    {
        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('assign_location')->table($this->free), ['warehouse' => 'Nergens', 'position' => ''])
            ->assertHasActionErrors(['warehouse', 'position']);
        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('assign_location')->table($this->free), ['warehouse' => 'Magazijn', 'position' => str_repeat('a', 101)])
            ->assertHasActionErrors(['position']);

        $this->assertNull($this->free->fresh()->app_position);
        $this->assertSame(0, LocationChange::where('product_id', $this->free->id)->count());
    }

    public function test_remove_clears_the_app_location_and_writes_history(): void
    {
        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('remove_location')->table($this->appProduct))
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertNull($this->appProduct->fresh()->app_position);
        $this->assertSame(['set', 'remove'], LocationChange::where('product_id', $this->appProduct->id)->orderBy('id')->pluck('action')->all());
    }

    public function test_the_actions_only_show_where_they_apply(): void
    {
        Livewire::test(ListStock::class)
            ->assertActionVisible(TestAction::make('assign_location')->table($this->free))
            ->assertActionVisible(TestAction::make('assign_location')->table($this->appProduct))
            ->assertActionHidden(TestAction::make('assign_location')->table($this->placed))
            ->assertActionHidden(TestAction::make('remove_location')->table($this->free))
            ->assertActionHidden(TestAction::make('remove_location')->table($this->placed))
            ->assertActionVisible(TestAction::make('remove_location')->table($this->appProduct));
    }

    public function test_the_label_says_assign_or_change(): void
    {
        $list = Livewire::test(ListStock::class);
        $assign = $list->instance()->getTable()->getAction('assign_location');

        $this->assertSame(__('magazijn.actions.assign_location'), $assign->record($this->free)->getLabel());
        $this->assertSame(__('magazijn.actions.change_location'), $assign->record($this->appProduct)->getLabel());
    }

    public function test_the_actions_work_from_the_detail_page_and_refresh_it(): void
    {
        $page = Livewire::test(ViewStock::class, ['record' => $this->free->getKey()])
            ->callAction('assign_location', ['warehouse' => 'Magazijn', 'position' => 'E-5'])
            ->assertHasNoActionErrors();
        $this->assertSame('E-5', $page->instance()->getRecord()->app_position);

        $page->callAction('remove_location')->assertHasNoActionErrors();
        $this->assertNull($page->instance()->getRecord()->app_position);
        $this->assertSame(['set', 'remove'], LocationChange::where('product_id', $this->free->id)->orderBy('id')->pluck('action')->all());
    }

    public function test_the_detail_page_shows_the_app_location(): void
    {
        $this->get("/bertels/magazijn-stock/{$this->appProduct->id}")->assertOk()->assertSee('B-12')->assertSee('Lien Smet');
    }

    public function test_the_detail_shows_the_location_history_read_only(): void
    {
        $sync = LocationChange::create(['product_id' => $this->appProduct->id, 'user_id' => null, 'action' => 'cafca_override', 'warehouse_before' => 'Magazijn', 'position_before' => 'B-12']);
        $other = LocationChange::where('product_id', '!=', $this->appProduct->id)->first()
            ?? app(AppLocation::class)->assign($this->free, $this->office, 'Magazijn', 'Q-1') && LocationChange::where('product_id', $this->free->id)->first();
        $mine = LocationChange::where('product_id', $this->appProduct->id)->where('action', 'set')->sole();

        Livewire::test(LocationChangesRelationManager::class, ['ownerRecord' => $this->appProduct, 'pageClass' => ViewStock::class])
            ->assertCanSeeTableRecords([$mine, $sync])
            ->assertCanNotSeeTableRecords([$other])
            ->assertTableColumnStateSet('user.name', 'Lien Smet', $mine)
            ->assertTableColumnStateSet('position_after', 'B-12', $mine)
            ->assertTableColumnStateSet('position_before', 'B-12', $sync)
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete');
        $this->get("/bertels/magazijn-stock/{$this->appProduct->id}")->assertOk();
    }
}

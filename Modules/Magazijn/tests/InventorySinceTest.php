<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Pages\ZonesPage;
use App\Filament\Bertels\Magazijn\Resources\StockResource;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\Zone;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Services\InventorySince;
use Modules\Magazijn\Services\LastCounted;
use Tests\TestCase;

/**
 * MAG-25 S3/S5: one central «Inventory since» date (set by the office on Warehouse > Zones, audited) is the default of the
 * «Counted since» filter of Stock and Zones, a zone row opens Stock filtered by that zone, and Stock has the zone filter.
 */
class InventorySinceTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private User $office;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->mirrorCafcaUsers();
        Product::query()->update(['is_active' => false]);
        $this->office = $this->signIn($this->officeUser(['name' => 'Lien Smet']));
        $this->at('2026-12-24 10:00:00');

        foreach ([['M1-A', 'Magazijn 1'], ['M1-B', 'Magazijn 1'], ['VAN-A', 'Bestelwagen']] as [$reference, $warehouse]) {
            $this->make($reference, $warehouse);
        }
        $this->make('HAL-A', 'Magazijn 1', ['app_warehouse' => 'Hal 3', 'app_position' => 'R-1']);
        Zone::create(['name' => 'Hal 3', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function make(string $reference, string $warehouse, array $extra = []): Product
    {
        return Product::create($extra + [
            'cafca_id' => "$reference-1", 'reference' => $reference, 'name' => "Artikel $reference", 'unit' => 'st',
            'warehouse' => $warehouse, 'location' => $warehouse, 'cafca_position' => null, 'is_active' => true,
        ]);
    }

    /** @return list<string> the references of the rows of Stock */
    private function stockRefs($page): array
    {
        $records = $page->instance()->getTableRecords();

        return collect($records instanceof Paginator ? $records->items() : $records)->pluck('reference')->sort()->values()->all();
    }

    /** The day of the «Counted since» filter of a page (the date picker hydrates it as a datetime). */
    private function sinceOf($page): ?string
    {
        return LastCounted::date($page->get('tableFilters.counted_since.counted_since'));
    }

    private function zoneRows(): Collection
    {
        return collect(Livewire::test(ZonesPage::class)->instance()->getTableRecords())->keyBy('name');
    }

    // ---- the setting
    public function test_nothing_is_set_by_default(): void
    {
        $this->assertNull(app(InventorySince::class)->get());
        Livewire::test(ZonesPage::class)->assertSet('tableFilters.counted_since.counted_since', null);
    }

    public function test_the_office_sets_the_date_in_the_panel_and_it_is_audited_and_shown(): void
    {
        $this->at('2026-12-26 09:30:00');

        Livewire::test(ZonesPage::class)
            ->assertActionVisible('inventory_since')
            ->callAction('inventory_since', ['inventory_since' => '2026-01-12'])
            ->assertHasNoActionErrors()
            ->assertNotified(__('magazijn.inventory_since.saved'));

        $this->assertSame('2026-01-12', app(InventorySince::class)->get());
        $info = app(InventorySince::class)->info();
        $this->assertSame($this->office->id, $info['by']->id);
        $this->assertSame('2026-12-26 09:30:00', $info['at']->format('Y-m-d H:i:s'));

        Livewire::test(ZonesPage::class)->assertSee('12/01/2026')->assertSee('Lien Smet');
    }

    public function test_the_datetime_of_the_date_picker_is_accepted_and_stored_as_a_day(): void
    {
        Livewire::test(ZonesPage::class)->callAction('inventory_since', ['inventory_since' => '2026-01-12 00:00:00'])->assertHasNoActionErrors();

        $this->assertSame('2026-01-12', app(InventorySince::class)->get());
    }

    public function test_an_empty_value_clears_the_date_and_audits_who_cleared_it(): void
    {
        app(InventorySince::class)->set('2026-01-12', $this->office);
        $jan = $this->signIn($this->officeUser(['name' => 'Jan']));
        $this->at('2026-12-27 08:00:00');

        Livewire::test(ZonesPage::class)
            ->callAction('inventory_since', ['inventory_since' => null])
            ->assertHasNoActionErrors()
            ->assertNotified(__('magazijn.inventory_since.cleared'));

        $this->assertNull(app(InventorySince::class)->get());
        $this->assertSame($jan->id, app(InventorySince::class)->info()['by']->id);
        $this->assertSame('2026-12-27 08:00:00', app(InventorySince::class)->info()['at']->format('Y-m-d H:i:s'));
    }

    public function test_a_value_that_is_not_a_date_is_refused_and_the_setting_stays(): void
    {
        app(InventorySince::class)->set('2026-01-12', $this->office);

        Livewire::test(ZonesPage::class)->callAction('inventory_since', ['inventory_since' => 'not-a-date']);

        $this->assertSame('2026-01-12', app(InventorySince::class)->get());
    }

    public function test_only_people_with_magazijn_access_can_set_it(): void
    {
        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['admin']));

        $this->get('/bertels/magazijn-zones')->assertForbidden();
        $this->assertNull(app(InventorySince::class)->get());
    }

    // ---- /me
    public function test_me_exposes_the_inventory_since_date_or_null(): void
    {
        $this->actingAs($this->office)->getJson('/api/v1/magazijn/me')->assertOk()->assertJsonPath('inventory_since', null);

        app(InventorySince::class)->set('2026-01-12', $this->office);

        $this->actingAs($this->office)->getJson('/api/v1/magazijn/me')->assertOk()->assertJsonPath('inventory_since', '2026-01-12');
    }

    // ---- presets
    public function test_stock_and_zones_start_with_the_central_date_and_the_user_can_change_or_clear_it(): void
    {
        $this->at('2026-12-20 09:00:00');
        $this->counted('M1-A', '1', $this->office);
        $this->at('2026-12-24 09:00:00');
        $this->counted('M1-B', '1', $this->office);
        app(InventorySince::class)->set('2026-12-22', $this->office);

        $stock = Livewire::test(ListStock::class);
        $this->assertSame('2026-12-22', $this->sinceOf($stock));
        $this->assertSame(['M1-B'], $this->stockRefs($stock->set('activeTab', 'counted')));

        $zones = Livewire::test(ZonesPage::class);
        $this->assertSame('2026-12-22', $this->sinceOf($zones));
        $this->assertSame(1, collect($zones->instance()->getTableRecords())->keyBy('name')['Magazijn 1']['counted']);

        // the user picks another day, then empties it: all time
        $zones->set('tableFilters.counted_since.counted_since', '2026-12-10');
        $this->assertSame(2, collect($zones->instance()->getTableRecords())->keyBy('name')['Magazijn 1']['counted']);
        $zones->set('tableFilters.counted_since.counted_since', null);
        $this->assertSame(2, collect($zones->instance()->getTableRecords())->keyBy('name')['Magazijn 1']['counted']);

        $stock->set('tableFilters.counted_since.counted_since', null);
        $this->assertSame(['M1-A', 'M1-B'], $this->stockRefs($stock));
    }

    public function test_without_the_setting_the_filters_start_empty_as_before(): void
    {
        Livewire::test(ListStock::class)->assertSet('tableFilters.counted_since.counted_since', null);
    }

    // ---- S5: zone row → Stock
    // Browser check (MAG-25): setting the date and clicking a row without reloading lost the date
    public function test_setting_the_date_applies_it_to_the_page_filter_at_once(): void
    {
        $page = Livewire::test(ZonesPage::class)->callAction('inventory_since', ['inventory_since' => '2026-12-01']);

        $this->assertSame('2026-12-01', LastCounted::date($page->instance()->getTableFilterState('counted_since')['counted_since'] ?? null));
        $row = collect($page->instance()->getTableRecords())->first(fn (array $r) => $r['name'] === 'Magazijn 1');
        parse_str((string) parse_url($page->instance()->getTable()->getRecordUrl($row), PHP_URL_QUERY), $query);
        $this->assertSame('2026-12-01', $query['filters']['counted_since']['counted_since']);
    }

    // Browser check (MAG-25): the name column was 30px at 1500px and the badge covered the name
    public function test_the_zone_name_column_has_a_minimum_width(): void
    {
        $width = Livewire::test(ZonesPage::class)->instance()->getTable()->getColumn('name')->getWidth();

        $this->assertNotNull($width);
        $this->assertGreaterThanOrEqual(200, (int) $width);
    }

    public function test_a_zone_row_links_to_stock_filtered_by_the_zone_keeping_counted_since(): void
    {
        $page = Livewire::test(ZonesPage::class)->set('tableFilters.counted_since.counted_since', '2026-12-02 00:00:00');
        $row = collect($page->instance()->getTableRecords())->first(fn (array $r) => $r['name'] === 'Magazijn 1');

        $url = $page->instance()->getTable()->getRecordUrl($row);

        $this->assertStringStartsWith(StockResource::getUrl('index'), $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('Magazijn 1', $query['filters']['zone']['value']);
        $this->assertSame('2026-12-02', $query['filters']['counted_since']['counted_since']);
    }

    public function test_the_link_carries_an_empty_date_when_the_user_cleared_it_so_stock_does_not_fall_back_to_the_central_one(): void
    {
        app(InventorySince::class)->set('2026-12-22', $this->office);
        $page = Livewire::test(ZonesPage::class)->set('tableFilters.counted_since.counted_since', null);
        $row = collect($page->instance()->getTableRecords())->first(fn (array $r) => $r['name'] === 'Bestelwagen');

        parse_str((string) parse_url($page->instance()->getTable()->getRecordUrl($row), PHP_URL_QUERY), $query);

        $this->assertSame('Bestelwagen', $query['filters']['zone']['value']);
        $this->assertSame('', $query['filters']['counted_since']['counted_since'] ?? 'missing');
    }

    public function test_following_the_link_shows_stock_with_the_zone_and_the_date_and_the_zone_indicator(): void
    {
        $this->at('2026-12-20 09:00:00');
        $this->counted('M1-A', '1', $this->office);
        $this->at('2026-12-24 09:00:00');
        $this->counted('M1-B', '1', $this->office);
        app(InventorySince::class)->set('2026-01-01', $this->office);

        $stock = Livewire::withQueryParams(['filters' => ['zone' => ['value' => 'Magazijn 1'], 'counted_since' => ['counted_since' => '2026-12-22']]])->test(ListStock::class);

        $this->assertSame('2026-12-22', $this->sinceOf($stock));
        $stock->assertSet('tableFilters.zone.value', 'Magazijn 1');
        $this->assertSame(['M1-B'], $this->stockRefs($stock));
        $this->assertContains(__('magazijn.filters.zone').': Magazijn 1', collect($stock->instance()->getTable()->getFilterIndicators())->map->getLabel()->all());
    }

    public function test_an_empty_date_in_the_link_keeps_stock_unfiltered_by_date_even_with_a_central_date(): void
    {
        $this->at('2026-12-20 09:00:00');
        $this->counted('M1-A', '1', $this->office);
        app(InventorySince::class)->set('2026-12-22', $this->office);

        $stock = Livewire::withQueryParams(['filters' => ['zone' => ['value' => 'Magazijn 1'], 'counted_since' => ['counted_since' => '']]])->test(ListStock::class)
            ->set('activeTab', 'counted');

        $this->assertNull($this->sinceOf($stock));
        $this->assertSame(['M1-A'], $this->stockRefs($stock));
    }

    // ---- S5: Stock zone filter
    public function test_the_zone_filter_follows_the_shown_warehouse_rule_and_has_the_own_zones(): void
    {
        $stock = Livewire::test(ListStock::class)->assertTableFilterExists('zone');

        $this->assertSame(['M1-A', 'M1-B'], $this->stockRefs($stock->filterTable('zone', 'Magazijn 1')));
        $this->assertSame(['HAL-A'], $this->stockRefs($stock->filterTable('zone', 'Hal 3')), 'the app location puts it in the own zone');
        $this->assertSame(['VAN-A'], $this->stockRefs($stock->filterTable('zone', 'Bestelwagen')));
        $this->assertSame(['HAL-A', 'M1-A', 'M1-B', 'VAN-A'], $this->stockRefs($stock->removeTableFilter('zone')));

        $options = collect(Livewire::test(ListStock::class)->instance()->getTable()->getFilter('zone')->getOptions());
        $this->assertSame(['Bestelwagen', 'Hal 3', 'Magazijn 1'], $options->values()->all());
    }

    // ---- S4: the short guest label
    public function test_the_guest_label_is_short_and_per_locale(): void
    {
        $guest = app(GuestMode::class);
        $record = new StockCount(['guest_cafca_user_id' => 6, 'guest_cafca_login' => 'JP']);

        foreach (['en' => 'Guest (JP)', 'nl' => 'Gast (JP)', 'fr' => 'Invité (JP)', 'de' => 'Gast (JP)'] as $locale => $expected) {
            app()->setLocale($locale);
            $this->assertSame($expected, $guest->label($record), $locale);
        }
    }
}

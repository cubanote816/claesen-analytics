<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Pages\CafcaSyncPage;
use App\Filament\Bertels\Magazijn\Pages\ZonesPage;
use App\Filament\Bertels\Magazijn\Resources\ArchiveResource;
use App\Filament\Bertels\Magazijn\Resources\ArchiveResource\Pages\ListArchive;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ListCandidates;
use App\Filament\Bertels\Magazijn\Resources\ProductSuggestionResource;
use App\Filament\Bertels\Magazijn\Resources\StockResource;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use App\Filament\Bertels\Magazijn\Support\BertelsTablePage;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\InventoryArchiveLine;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\CandidateMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** MAG-17 B1/B3/B4/B5: the common pattern of the warehouse tables (tabs, filters in sight, no group by, icon actions, footer). */
class BertelsTablePatternTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    private User $office;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        Storage::fake('public');
        $this->office = $this->signIn($this->officeUser(['name' => 'Lien Smet']));
    }

    private function candidate(array $attributes = []): Candidate
    {
        return Candidate::create($attributes + ['description' => 'Spot buiten 20W zwart', 'status' => 'pending', 'reported_by' => $this->office->id, 'source' => 'app']);
    }

    /** @param  class-string  $page */
    private function table(string $page)
    {
        return Livewire::test($page)->instance()->getTable();
    }

    // ---- Warehouse order: Stock, CAFCA sync, New products, Missing data, Zones, Archive never depend on registration order
    public function test_the_warehouse_pages_have_distinct_navigation_sorts_in_the_reference_order(): void
    {
        $sorts = [
            'stock' => StockResource::getNavigationSort(),
            'sync' => CafcaSyncPage::getNavigationSort(),
            'products' => CandidateResource::getNavigationSort(),
            'suggestions' => ProductSuggestionResource::getNavigationSort(),
            'zones' => ZonesPage::getNavigationSort(),
            'archive' => ArchiveResource::getNavigationSort(),
        ];

        $this->assertSame(['stock', 'sync', 'products', 'suggestions', 'zones', 'archive'], array_keys($sorts));
        $this->assertCount(6, array_unique($sorts), 'every warehouse page has its own sort value');
        $this->assertSame($sorts, collect($sorts)->sort()->all(), 'ascending in the reference order');
    }

    // ---- B1 common pattern
    public static function pages(): array
    {
        return ['new products' => [ListCandidates::class], 'stock' => [ListStock::class], 'archive' => [ListArchive::class]];
    }

    #[DataProvider('pages')]
    public function test_filters_are_in_sight_search_has_its_placeholder_and_there_is_no_group_by(string $page): void
    {
        $table = $this->table($page);

        $this->assertSame(FiltersLayout::AboveContent, $table->getFiltersLayout());
        $this->assertFalse($table->hasDeferredFilters());
        $this->assertSame('Search in this table', $table->getSearchPlaceholder());
        $this->assertSame('Nothing matches these filters.', (string) $table->getEmptyStateHeading());
        $this->assertSame([], $table->getGroups(), 'no «Group by»');
        $this->assertStringContainsString('bertels-table', $table->getExtraAttributeBag()->get('class'));
    }

    #[DataProvider('pages')]
    public function test_the_breadcrumb_is_warehouse_then_the_page(string $page): void
    {
        $crumbs = Livewire::test($page)->instance()->getBreadcrumbs();

        $this->assertSame([__('navigation.groups.magazijn'), $page::getResource()::getNavigationLabel()], $crumbs);
        $this->assertSame('Warehouse', $crumbs[0]);
    }

    #[DataProvider('pages')]
    public function test_the_empty_table_says_nothing_matches_and_has_no_sorted_by_note(string $page): void
    {
        Product::query()->delete();

        Livewire::test($page)
            ->assertSee('Nothing matches these filters.')
            ->assertDontSee('Sorted by');
    }

    public function test_the_table_footer_says_how_it_is_sorted_and_the_default_counts(): void
    {
        $this->candidate();
        $this->candidate(['description' => 'Andere']);

        Livewire::test(ListCandidates::class)
            ->assertSee('Sorted by Reported on, descending')
            ->sortTable('description', 'asc')
            ->assertSee('Sorted by Description, ascending')
            ->sortTable('description', 'desc')
            ->assertSee('Sorted by Description, descending');

        Livewire::test(ListStock::class)->assertSee('Sorted by Reference, ascending');
        $this->line();
        Livewire::test(ListArchive::class)->assertSee('Sorted by Sheet row, ascending');
    }

    private function line(): InventoryArchiveLine
    {
        return InventoryArchiveLine::create(['year' => 2025, 'sheet_row' => 1, 'block' => 'cafca', 'imported_by' => $this->office->id, 'imported_at' => now()]);
    }

    public function test_the_default_sort_is_the_active_one_and_the_first_click_sorts_it_ascending(): void
    {
        $page = Livewire::test(ListCandidates::class);

        $this->assertSame('created_at', $page->instance()->getTableSortColumn());
        $this->assertSame('desc', $page->instance()->getTableSortDirection());

        $page->call('sortTable', 'created_at');
        $this->assertSame('created_at:asc', $page->get('tableSort'));
        $page->call('sortTable', 'created_at');
        $this->assertSame('created_at:desc', $page->get('tableSort'));
        $page->call('sortTable', 'created_at');
        $this->assertNull($page->get('tableSort'), 'the third click is back to the default order');
        $this->assertSame('created_at', $page->instance()->getTableSortColumn());
    }

    public function test_clear_filters_shows_only_with_a_filter_or_a_search_and_clears_both(): void
    {
        $page = Livewire::test(ListCandidates::class)->assertDontSee('Clear filters');

        $page->filterTable('source', 'app')->assertSee('Clear filters');
        $page->call('resetTableFiltersForm')->assertDontSee('Clear filters');

        $page->searchTable('spot')->assertSee('Clear filters');
        $page->searchTable('')->assertDontSee('Clear filters');
    }

    // ---- B3 New products
    public function test_new_products_has_the_six_tabs_waiting_first_and_no_status_filter(): void
    {
        $page = Livewire::test(ListCandidates::class);

        // MAG-32: the status `duplicate` gets its tab before All
        $this->assertSame(['pending', 'existing', 'created_in_cafca', 'rejected', 'duplicate', 'all'], array_keys($page->instance()->getCachedTabs()));
        $this->assertSame(['Waiting', 'Existing article', 'Created in CAFCA', 'Rejected', 'Duplicate', 'All'], array_values(array_map(fn ($tab) => $tab->getLabel(), $page->instance()->getCachedTabs())));
        $this->assertSame('pending', $page->get('activeTab'));
        $page->assertTableFilterExists('source')->assertTableFilterExists('has_suggestion');
        $this->assertNull($page->instance()->getTable()->getFilter('status'), 'the tabs replace the status filter');
    }

    public function test_every_candidate_tab_shows_only_its_status_and_all_shows_everything(): void
    {
        $records = collect(Candidate::STATUSES)->mapWithKeys(fn (string $status) => [$status => $this->candidate(['status' => $status, 'reason' => 'x'])]);

        foreach (Candidate::STATUSES as $status) {
            $page = Livewire::test(ListCandidates::class)->set('activeTab', $status)->assertCanSeeTableRecords([$records[$status]]);
            $page->assertCanNotSeeTableRecords($records->except($status)->values());
        }
        Livewire::test(ListCandidates::class)->set('activeTab', 'all')->assertCanSeeTableRecords($records->values());
    }

    public function test_the_candidate_row_actions_are_icons_with_tooltip_in_the_resolve_column(): void
    {
        $candidate = $this->candidate();
        $table = $this->table(ListCandidates::class);

        $this->assertSame('Resolve', (string) $table->getRecordActionsColumnLabel());
        $this->assertRowActions($table, $candidate, ['mark_existing' => 'Is existing article', 'mark_created_in_cafca' => 'Created in CAFCA', 'mark_duplicate' => 'Duplicate of candidate…', 'reject' => 'Reject']);
    }

    /** @param  array<string, string>  $expected  name => label, in order */
    private function assertRowActions($table, $record, array $expected): void
    {
        $actions = collect($table->getRecordActions())->flatMap(fn ($action) => [$action->getName() => $action->record($record)])->filter(fn (Action $a) => $a->isVisible());

        $this->assertSame(array_keys($expected), $actions->keys()->all(), 'order of the row actions');
        foreach ($actions as $name => $action) {
            $this->assertTrue($action->isIconButton(), "$name is icon only");
            $this->assertSame($expected[$name], $action->getLabel());
            $this->assertSame($expected[$name], $action->getTooltip(), "$name has a tooltip");
            $this->assertSame($expected[$name], $action->getExtraAttributeBag()->get('aria-label'), "$name has an accessible name");
        }
    }

    public function test_the_candidate_photo_cell_shows_a_thumbnail_or_the_empty_box(): void
    {
        $with = $this->candidate(['description' => 'Met foto']);
        $with->addMedia(UploadedFile::fake()->image('a.jpg', 40, 40))->toMediaCollection('photos');
        $without = $this->candidate(['description' => 'Zonder foto']);

        Livewire::test(ListCandidates::class)
            ->assertSeeHtml('class="bertels-photo"')
            ->assertSeeHtml('bertels-photo bertels-photo-empty')
            ->assertSee('No photo');
        $this->assertNotNull($with->getFirstMedia('photos'));
        $this->assertNull($without->getFirstMedia('photos'));
    }

    public function test_the_candidate_suggestion_cell_has_two_lines_the_article_and_the_reason(): void
    {
        $candidate = $this->candidate(['description' => 'Led armatuur', 'barcode' => '2900000001015']);
        app(CandidateMatcher::class)->refresh($candidate);

        Livewire::test(ListCandidates::class)
            ->assertSee('ARM-LED-400 — Led-armatuur sportveld 400 W (99%)')
            ->assertSee('Same EAN');
    }

    // ---- B4 Stock
    public function test_stock_has_the_three_tabs_and_the_warehouse_and_app_location_filters(): void
    {
        $page = Livewire::test(ListStock::class);

        $this->assertSame(['all', 'counted', 'pending'], array_keys($page->instance()->getCachedTabs()));
        $this->assertSame(['All', 'Counted', 'Not counted yet'], array_values(array_map(fn ($tab) => $tab->getLabel(), $page->instance()->getCachedTabs())));
        $this->assertSame('all', $page->get('activeTab'));
        $page->assertTableFilterExists('warehouse')->assertTableFilterExists('app_location');
        $this->assertNull($page->instance()->getTable()->getFilter('status'));
    }

    public function test_the_app_location_filter_is_a_select_with_all_yes_and_no(): void
    {
        $app = $this->product('ARM-LED-400');
        $app->update(['cafca_position' => null, 'app_warehouse' => 'Magazijn', 'app_position' => 'B-12']);
        $cafca = $this->product('KAB-XVB-3G25');
        $cafca->update(['cafca_position' => 'C-01-1']);
        $none = $this->product('MOF-GIET-16');
        $none->update(['cafca_position' => null, 'app_position' => null]);

        $filter = $this->table(ListStock::class)->getFilter('app_location');
        $this->assertSame('Yes', $filter->getTrueLabel());
        $this->assertSame('No', $filter->getFalseLabel());
        $this->assertSame('All', $filter->getPlaceholder());

        Livewire::test(ListStock::class)
            ->assertCanSeeTableRecords([$app, $cafca, $none])
            ->filterTable('app_location', true)->assertCanSeeTableRecords([$app])->assertCanNotSeeTableRecords([$cafca, $none])
            ->filterTable('app_location', false)->assertCanSeeTableRecords([$cafca, $none])->assertCanNotSeeTableRecords([$app]);
    }

    public function test_the_app_location_badge_has_the_map_pin_icon_and_the_stock_row_actions_are_icons_in_order(): void
    {
        $product = $this->product('ARM-LED-400');
        $product->update(['cafca_position' => null, 'cafca_location_rows' => 0, 'app_warehouse' => 'Magazijn', 'app_position' => 'B-12']);
        $product->refresh();
        $table = $this->table(ListStock::class);

        $location = $table->getColumn('location')->record($product);
        $this->assertSame(Heroicon::MapPin, $location->getIcon('B-12'));
        $this->assertNull($table->getColumn('location')->record($this->product('KAB-EXVB-4X16'))->getIcon('C-02-1'));
        $this->assertSame('Actions', (string) $table->getRecordActionsColumnLabel());

        $this->assertRowActions($table, $this->product('KAB-EXVB-4X16'), ['correct_count' => 'Correct count']);
    }

    // ---- B5 Archive
    public function test_archive_has_no_tabs_selection_or_row_actions_and_matched_is_a_yes_no_badge(): void
    {
        $matched = InventoryArchiveLine::create(['year' => 2025, 'sheet_row' => 1, 'block' => 'cafca', 'product_id' => $this->product('ARM-LED-400')->id, 'imported_by' => $this->office->id, 'imported_at' => now()]);
        $outside = InventoryArchiveLine::create(['year' => 2025, 'sheet_row' => 2, 'block' => 'outside', 'imported_by' => $this->office->id, 'imported_at' => now()]);

        $page = Livewire::test(ListArchive::class);
        $table = $page->instance()->getTable();

        $this->assertSame([], $page->instance()->getCachedTabs());
        $this->assertSame([], $table->getRecordActions());
        $this->assertSame([], $table->getToolbarActions());
        $this->assertSame(['year', 'block', 'warehouse', 'matched'], array_keys($table->getFilters()));

        $match = $table->getColumn('product_id');
        $this->assertTrue($match->isBadge());
        $this->assertSame('Yes', $match->record($matched)->formatState(true));
        $this->assertSame('No', $match->record($outside)->formatState(false));
        $this->assertSame('success', $match->record($matched)->getColor(true));
        $this->assertSame('gray', $match->record($outside)->getColor(false));

        $block = $table->getColumn('block');
        $this->assertSame('success', $block->record($matched)->getColor('cafca'));
        $this->assertSame('gray', $block->record($outside)->getColor('outside'), 'Outside CAFCA is neutral, not a warning');
    }

    // ---- The text lives in the four languages
    public function test_the_new_texts_exist_in_the_four_languages(): void
    {
        $keys = ['table.search', 'table.clear_filters', 'table.empty', 'table.sorted_by', 'table.ascending', 'table.descending', 'table.yes', 'table.no', 'table.all', 'table.actions', 'candidates.fields.resolve', 'candidates.no_photo'];

        foreach (['en', 'nl', 'fr', 'de'] as $locale) {
            foreach ($keys as $key) {
                $this->assertNotSame("magazijn.$key", __("magazijn.$key", [], $locale), "$locale lacks magazijn.$key");
            }
        }
        $this->assertSame(
            collect(['en', 'nl', 'fr', 'de'])->map(fn ($l) => substr_count(__('magazijn.table.sorted_by', [], $l), ':'))->unique()->all(),
            [2],
        );
    }

    public function test_the_page_trait_is_used_by_the_three_list_pages(): void
    {
        foreach ([ListCandidates::class, ListStock::class, ListArchive::class] as $page) {
            $this->assertContains(BertelsTablePage::class, class_uses($page));
        }
    }

    // User choice on review: "Columna de 136 px (recomendado)" — badges wrap only between words, never cut;
    // long words in text cells wrap instead of being clipped.
    public function test_table_badges_wrap_between_words_and_are_never_cut(): void
    {
        $css = file_get_contents(resource_path('views/filament/bertels/content-theme.blade.php'));

        $this->assertSame(1, preg_match('/body\.fi-panel-bertels \.bertels-table \.fi-ta-cell \.fi-badge\s*\{([^}]*)\}/', $css, $rule));
        $this->assertStringContainsString('white-space: normal;', $rule[1]);
        $this->assertStringContainsString('word-break: normal;', $rule[1]);
        $this->assertStringNotContainsString('text-overflow', $rule[1]);
        $this->assertStringNotContainsString('overflow: hidden', $rule[1]);
        $this->assertSame(1, preg_match('/body\.fi-panel-bertels \.bertels-table \.fi-ta-text-item\s*\{[^}]*overflow-wrap: anywhere;/', $css));
    }

    /** One width for every locale: 136px fits all statuses but «Aangemaakt in CAFCA», which wraps between words. */
    #[DataProvider('statusColumnWidths')]
    public function test_the_status_and_block_columns_are_wide_enough_for_the_longest_label_of_the_locale(string $locale, string $status, string $block): void
    {
        app()->setLocale($locale);
        $this->actingAs($this->office);

        $products = Livewire::test(ListCandidates::class)->instance()->getTable();
        $archive = Livewire::test(ListArchive::class)->instance()->getTable();

        $this->assertSame($status, $products->getColumn('status')->getWidth());
        $this->assertSame($block, $archive->getColumn('block')->getWidth());
    }

    /** @return array<string, array{string, string, string}> */
    public static function statusColumnWidths(): array
    {
        return [
            'nl' => ['nl', '136px', '138px'],
            'en' => ['en', '136px', '138px'],
        ];
    }
}

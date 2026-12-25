<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Magazijn\Services\LastCounted;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\CafcaActivity;
use Modules\Magazijn\Models\CafcaWrite;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockLevel;
use Tests\TestCase;

/**
 * MAG-23 S7: Voorraad — tabs Counted / Not counted yet use the combined last count, the filter «Geteld sinds»,
 * the columns «Laatst geteld» (date + origin badge) and «Laatste beweging», both sortable with the empty ones last.
 * The fake CAFCA has the stock-take of ARM-LED-400 by HG on 2026-12-01 09:00.
 */
class LastCountedPanelTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    private User $office;

    protected function setUp(): void
    {
        parent::setUp();
        config(['magazijn.history.enabled' => true]); // MAG-23: the history read is off by default
        $this->bootMagazijnPanel();
        $this->office = $this->signIn($this->officeUser(['name' => 'Lien Smet']));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function appCount(Product $product, string $at): void
    {
        StockLevel::create(['product_id' => $product->id, 'quantity' => 1, 'version' => 1, 'counted_by' => $this->office->id, 'counted_at' => $at]);
    }

    /** @return list<int> */
    private function order(Testable $table): array
    {
        $records = $table->instance()->getTableRecords();

        return collect($records instanceof Paginator ? $records->items() : $records)->pluck('id')->all();
    }

    public function test_the_tabs_use_the_combined_last_count(): void
    {
        $cafcaOnly = $this->product('ARM-LED-400');
        $appOnly = $this->product('KAB-XVB-3G25');
        $this->appCount($appOnly, '2026-12-10 10:00:00');
        $neither = $this->product('GEREED-100');

        Livewire::test(ListStock::class)
            ->set('activeTab', 'counted')
            ->assertCanSeeTableRecords([$cafcaOnly, $appOnly])
            ->assertCanNotSeeTableRecords([$neither])
            ->set('activeTab', 'pending')
            ->assertCanSeeTableRecords([$neither])
            ->assertCanNotSeeTableRecords([$cafcaOnly, $appOnly]);
    }

    public function test_the_counted_since_filter_sits_above_the_table_and_keeps_all_products_when_empty(): void
    {
        $page = Livewire::test(ListStock::class)->assertTableFilterExists('counted_since');

        $this->assertSame(Product::where('is_active', true)->count(), count($this->order($page)));
        $this->assertSame(__('magazijn.filters.counted_since'), $page->instance()->getTable()->getFilter('counted_since')->getLabel());
    }

    public function test_the_counted_since_filter_keeps_the_products_whose_last_count_is_that_day_or_later(): void
    {
        $cafcaOnly = $this->product('ARM-LED-400');
        $appOnly = $this->product('KAB-XVB-3G25');
        $this->appCount($appOnly, '2026-12-10 10:00:00');

        Livewire::test(ListStock::class)
            ->filterTable('counted_since', ['counted_since' => '2026-12-01'])
            ->assertCanSeeTableRecords([$cafcaOnly, $appOnly])
            ->filterTable('counted_since', ['counted_since' => '2026-12-02'])
            ->assertCanSeeTableRecords([$appOnly])
            ->assertCanNotSeeTableRecords([$cafcaOnly])
            ->filterTable('counted_since', ['counted_since' => '2026-12-11'])
            ->assertCanNotSeeTableRecords([$cafcaOnly, $appOnly]);
    }

    // Production (2026-12-26): Filament's date picker sends "2026-12-02 00:00:00" (see the URL), which threw
    // "Trailing data" and broke the page; a datetime counts as its day, and garbage is ignored, never a 500.
    public function test_the_counted_since_filter_accepts_the_date_pickers_datetime_and_ignores_garbage(): void
    {
        $cafcaOnly = $this->product('ARM-LED-400');
        $appOnly = $this->product('KAB-XVB-3G25');
        $this->appCount($appOnly, '2026-12-10 10:00:00');

        Livewire::test(ListStock::class)
            ->filterTable('counted_since', ['counted_since' => '2026-12-02 00:00:00'])
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$appOnly])
            ->assertCanNotSeeTableRecords([$cafcaOnly])
            ->filterTable('counted_since', ['counted_since' => 'not a date'])
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$cafcaOnly, $appOnly]);

        $this->assertSame('2026-12-02', LastCounted::date('2026-12-02 00:00:00'));
        $this->assertSame('2026-12-02', LastCounted::date('2026-12-02T00:00:00'));
        $this->assertNull(LastCounted::date('2026-02-30'));
        $this->assertNull(LastCounted::date('02/12/2026'));
    }

    public function test_the_tabs_follow_the_counted_since_date(): void
    {
        $cafcaOnly = $this->product('ARM-LED-400');
        $appOnly = $this->product('KAB-XVB-3G25');
        $this->appCount($appOnly, '2026-12-10 10:00:00');

        Livewire::test(ListStock::class)
            ->filterTable('counted_since', ['counted_since' => '2026-12-02'])
            ->set('activeTab', 'counted')
            ->assertCanSeeTableRecords([$appOnly])
            ->assertCanNotSeeTableRecords([$cafcaOnly])
            ->set('activeTab', 'pending')
            ->assertCanSeeTableRecords([$cafcaOnly])
            ->assertCanNotSeeTableRecords([$appOnly]);
    }

    public function test_the_last_counted_column_shows_the_date_and_the_origin(): void
    {
        $cafcaOnly = $this->product('ARM-LED-400');
        $appNewer = $this->product('KAB-XVB-3G25');
        $this->appCount($appNewer, '2026-12-10 10:00:00');
        $never = $this->product('GEREED-100');

        $page = Livewire::test(ListStock::class)
            ->assertTableColumnExists('last_counted')
            ->assertTableColumnExists('last_movement')
            ->assertTableColumnDoesNotExist('stock.counted_at')
            ->assertSee('01/12/2026')
            ->assertSee('10/12/2026')
            ->assertSee(__('magazijn.origin.cafca'))
            ->assertSee(__('magazijn.origin.app'));

        $column = fn (Product $product) => $page->instance()->getTable()->getColumn('last_counted')->record($product)->getState();
        $this->assertSame(['cafca', 'HG'], [$column($cafcaOnly)['source'], $column($cafcaOnly)['by']]);
        $this->assertSame(['app', 'Lien Smet'], [$column($appNewer)['source'], $column($appNewer)['by']]);
        $this->assertNull($column($never));
    }

    public function test_the_last_movement_column_shows_the_date_of_the_last_history_row(): void
    {
        $cable = $this->product('KAB-EXVB-4X16');

        $page = Livewire::test(ListStock::class)->assertSee('02/12/2026');

        $this->assertSame('2026-12-02 10:00:00', $page->instance()->getTable()->getColumn('last_movement')->record($cable)->getState()->format('Y-m-d H:i:s'));
    }

    public function test_last_counted_sorts_by_the_combined_date_with_the_empty_ones_last_both_ways(): void
    {
        Product::query()->delete();
        $cafcaOld = $this->stockProduct('S1', '2026-12-01 09:00:00', null);
        $appNew = $this->stockProduct('S2', null, null);
        $this->appCount($appNew, '2026-12-10 10:00:00');
        $bothAppWins = $this->stockProduct('S3', '2026-12-03 09:00:00', null);
        $this->appCount($bothAppWins, '2026-12-05 10:00:00');
        $none = $this->stockProduct('S4', null, '2026-12-01 09:00:00');

        $this->assertSame([$cafcaOld->id, $bothAppWins->id, $appNew->id, $none->id], $this->order(Livewire::test(ListStock::class)->sortTable('last_counted', 'asc')));
        $this->assertSame([$appNew->id, $bothAppWins->id, $cafcaOld->id, $none->id], $this->order(Livewire::test(ListStock::class)->sortTable('last_counted', 'desc')));
    }

    public function test_last_movement_sorts_with_the_empty_ones_last_both_ways(): void
    {
        Product::query()->delete();
        $old = $this->stockProduct('M1', null, '2026-11-01 09:00:00');
        $new = $this->stockProduct('M2', null, '2026-12-20 09:00:00');
        $none = $this->stockProduct('M3', null, null);

        $this->assertSame([$old->id, $new->id, $none->id], $this->order(Livewire::test(ListStock::class)->sortTable('last_movement', 'asc')));
        $this->assertSame([$new->id, $old->id, $none->id], $this->order(Livewire::test(ListStock::class)->sortTable('last_movement', 'desc')));
    }

    public function test_the_count_made_by_our_own_write_back_is_not_a_cafca_count_in_the_panel(): void
    {
        Product::query()->delete();
        $product = $this->stockProduct('W1', '2026-12-24 10:05:00', '2026-12-24 10:05:00', 121);
        $this->appCount($product, '2026-12-24 09:00:00');
        CafcaWrite::create([
            'product_id' => $product->id, 'user_id' => $this->office->id, 'cafca_login' => 'HG', 'operation' => 'stock', 'quantity_after' => 1,
            'status' => 'done', 'cafca_history_id' => 121, 'created_at' => now(),
        ]);

        $page = Livewire::test(ListStock::class);

        $this->assertSame('app', $page->instance()->getTable()->getColumn('last_counted')->record($product)->getState()['source']);
    }

    private function stockProduct(string $reference, ?string $cafcaCountAt, ?string $movementAt, ?int $historyId = null): Product
    {
        $product = Product::create(['cafca_id' => "T-$reference", 'reference' => $reference, 'name' => "Artikel $reference", 'is_active' => true]);
        if ($cafcaCountAt !== null || $movementAt !== null) {
            CafcaActivity::create([
                'cafca_id' => $product->cafca_id, 'counted_at' => $cafcaCountAt, 'counted_by' => $cafcaCountAt ? 'HG' : null,
                'counted_history_id' => $cafcaCountAt ? ($historyId ?? random_int(1000, 9999)) : null, 'last_movement_at' => $movementAt ?? $cafcaCountAt,
            ]);
        }

        return $product;
    }
}

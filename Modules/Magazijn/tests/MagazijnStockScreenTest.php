<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\StockResource;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ViewStock;
use App\Filament\Bertels\Magazijn\Resources\StockResource\RelationManagers\CountsRelationManager;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\StockCounter;
use Modules\Magazijn\Services\StockExport;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** KNX-78 S3, S4, S5: the stock list, the detail with history, the export and the correction. */
class MagazijnStockScreenTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    private User $office;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->office = $this->signIn($this->officeUser(['name' => 'Lien Smet']));
    }

    private function counted(string $reference, string $quantity, ?User $by = null): StockCount
    {
        $product = $this->product($reference);
        $version = StockLevel::firstWhere('product_id', $product->id)?->version ?? 0;

        return app(StockCounter::class)->record($product, $by ?? $this->office, $quantity, $version, (string) Str::uuid());
    }

    // S3
    public function test_the_list_shows_active_products_only(): void
    {
        $inactive = $this->product('KAB-SCH-16');
        $inactive->update(['is_active' => false]);

        Livewire::test(ListStock::class)
            ->assertCanSeeTableRecords(Product::where('is_active', true)->get())
            ->assertCanNotSeeTableRecords([$inactive]);
    }

    // S3
    public function test_the_list_shows_barcode_reference_name_location_quantity_counter_and_date(): void
    {
        $this->counted('ARM-LED-400', '12.5');

        Livewire::test(ListStock::class)
            ->assertTableColumnStateSet('barcode', '2900000001015', $this->product('ARM-LED-400'))
            ->assertTableColumnStateSet('reference', 'ARM-LED-400', $this->product('ARM-LED-400'))
            ->assertTableColumnStateSet('name', 'Led-armatuur sportveld 400 W', $this->product('ARM-LED-400'))
            ->assertTableColumnStateSet('location', 'A-01-3', $this->product('ARM-LED-400'))
            ->assertTableColumnFormattedStateSet('stock.quantity', '12.5', $this->product('ARM-LED-400'))
            ->assertTableColumnStateSet('stock.user.name', 'Lien Smet', $this->product('ARM-LED-400'))
            ->assertTableColumnExists('last_counted')
            ->assertTableColumnExists('last_movement');
    }

    // S3
    public function test_the_tabs_all_counted_and_pending(): void
    {
        $this->counted('ARM-LED-400', '3');
        $counted = $this->product('ARM-LED-400');
        $pending = $this->product('KAB-XVB-3G25');

        Livewire::test(ListStock::class)
            ->assertCanSeeTableRecords([$counted, $pending])
            ->set('activeTab', 'counted')
            ->assertCanSeeTableRecords([$counted])
            ->assertCanNotSeeTableRecords([$pending])
            ->set('activeTab', 'pending')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$counted]);
    }

    // S3
    public function test_the_warehouse_filter(): void
    {
        $inWarehouse = $this->product('ARM-LED-400');
        $this->assertNotNull($inWarehouse->warehouse);
        $other = $this->product('KAB-XVB-3G25');
        $other->update(['warehouse' => 'Bestelwagen 1']);

        Livewire::test(ListStock::class)
            ->filterTable('warehouse', 'Bestelwagen 1')
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$inWarehouse]);
    }

    // S3
    public function test_search_by_reference_barcode_name_and_location(): void
    {
        $led = $this->product('ARM-LED-400');
        $cable = $this->product('KAB-XVB-3G25');

        foreach (['ARM-LED', '2900000001015', 'sportveld', 'A-01-3'] as $term) {
            Livewire::test(ListStock::class)
                ->searchTable($term)
                ->assertCanSeeTableRecords([$led])
                ->assertCanNotSeeTableRecords([$cable]);
        }
    }

    // S3
    public function test_the_detail_shows_the_history_of_counts_read_only(): void
    {
        $product = $this->product('ARM-LED-400');
        $other = $this->officeUser(['name' => 'Jan Peeters']);
        $first = $this->counted('ARM-LED-400', '10', $other);
        $second = $this->counted('ARM-LED-400', '7.5');
        $this->get("/bertels/magazijn-stock/{$product->id}")->assertOk();

        Livewire::test(CountsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => ViewStock::class])
            ->assertCanSeeTableRecords([$first, $second])
            ->assertTableColumnStateSet('user.name', 'Jan Peeters', $first)
            ->assertTableColumnStateSet('user.name', 'Lien Smet', $second)
            ->assertTableColumnFormattedStateSet('previous_quantity', '10', $second)
            ->assertTableColumnFormattedStateSet('quantity', '7.5', $second)
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete');

        $this->assertFalse(StockResource::canCreate());
        $this->assertFalse(StockResource::canEdit($product));
        $this->assertFalse(StockResource::canDelete($product));
        $this->assertFalse(StockResource::canDeleteAny());
    }

    // S3
    public function test_the_history_of_one_product_does_not_show_another_products_counts(): void
    {
        $mine = $this->counted('ARM-LED-400', '1');
        $theirs = $this->counted('KAB-XVB-3G25', '2');

        Livewire::test(CountsRelationManager::class, ['ownerRecord' => $this->product('ARM-LED-400'), 'pageClass' => ViewStock::class])
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);
    }

    // S4
    public function test_export_downloads_an_xlsx_named_with_the_date(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 22)->setTime(14, 5));
        $this->counted('ARM-LED-400', '3');

        Livewire::test(ListStock::class)
            ->callAction('export', ['scope' => 'all'])
            ->assertFileDownloaded('bertels-voorraad-2026-12-22-1405.xlsx');
    }

    // S4
    public function test_export_scope_counted_and_all_use_the_stock_export_service(): void
    {
        $this->counted('ARM-LED-400', '3');
        $seen = new \ArrayObject;
        $this->app->bind(StockExport::class, fn () => new class($seen) extends StockExport
        {
            public function __construct(public \ArrayObject $seen) {}

            public function write(string $path, bool $onlyCounted): void
            {
                $this->seen->append($onlyCounted);
                parent::write($path, $onlyCounted);
            }
        });

        Livewire::test(ListStock::class)->callAction('export', ['scope' => 'counted'])->assertHasNoActionErrors();
        Livewire::test(ListStock::class)->callAction('export', ['scope' => 'all'])->assertHasNoActionErrors();

        $this->assertSame([true, false], $seen->getArrayCopy());
    }

    // S4
    public function test_export_requires_a_valid_scope(): void
    {
        Livewire::test(ListStock::class)
            ->callAction('export', ['scope' => 'nonsense'])
            ->assertHasActionErrors(['scope']);
    }

    // S5
    public function test_correct_count_records_a_count_under_the_office_user_and_bumps_the_version(): void
    {
        $product = $this->product('ARM-LED-400');
        $before = StockLevel::firstWhere('product_id', $product->id);
        $this->assertNull($before);

        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('correct_count')->table($product), ['quantity' => '42.25', 'expected_version' => 0])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $level = StockLevel::firstWhere('product_id', $product->id);
        $this->assertSame(1, $level->version);
        $this->assertSame('42.250', $level->quantity);
        $this->assertSame($this->office->id, $level->counted_by);
        $count = StockCount::where('product_id', $product->id)->sole();
        $this->assertSame($this->office->id, $count->user_id);
        $this->assertNull($count->previous_quantity);
        $this->assertTrue(Str::isUuid($count->client_uuid));

        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('correct_count')->table($product), ['quantity' => '40', 'expected_version' => 1])
            ->assertHasNoActionErrors();
        $this->assertSame(2, $level->fresh()->version);
        $this->assertSame(2, StockCount::where('product_id', $product->id)->count());
        $this->assertSame('42.250', StockCount::where('product_id', $product->id)->latest('id')->first()->previous_quantity);
    }

    // S5
    public function test_the_modal_opens_with_the_current_version_and_quantity(): void
    {
        $this->counted('ARM-LED-400', '5');
        $product = $this->product('ARM-LED-400');

        Livewire::test(ListStock::class)
            ->mountAction(TestAction::make('correct_count')->table($product))
            ->assertActionDataSet(['quantity' => '5', 'expected_version' => 1]);
    }

    // S5
    public function test_correct_count_works_from_the_detail_page(): void
    {
        $product = $this->product('ARM-LED-400');

        Livewire::test(ViewStock::class, ['record' => $product->getKey()])
            ->callAction('correct_count', ['quantity' => '9', 'expected_version' => 0])
            ->assertHasNoActionErrors();

        $this->assertSame(1, StockCount::where('product_id', $product->id)->count());
    }

    // S5
    public function test_a_stale_version_saves_nothing_and_warns(): void
    {
        $product = $this->product('ARM-LED-400');
        $this->counted('ARM-LED-400', '5', $this->officeUser(['name' => 'Jan Peeters']));

        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('correct_count')->table($product), ['quantity' => '99', 'expected_version' => 0])
            ->assertNotified(__('magazijn.notifications.stock_changed_title'));

        $this->assertSame(1, StockCount::count());
        $level = StockLevel::firstWhere('product_id', $product->id);
        $this->assertSame(1, $level->version);
        $this->assertSame('5.000', $level->quantity);
    }

    // S5
    public static function invalidQuantities(): array
    {
        return [
            'empty' => [''],
            'text' => ['abc'],
            'negative' => ['-1'],
            'four decimals' => ['1.2345'],
            'too large' => ['1000000'],
        ];
    }

    #[DataProvider('invalidQuantities')]
    public function test_invalid_quantities_are_rejected_and_nothing_is_saved(string $quantity): void
    {
        $product = $this->product('ARM-LED-400');

        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('correct_count')->table($product), ['quantity' => $quantity, 'expected_version' => 0])
            ->assertHasActionErrors(['quantity']);

        $this->assertSame(0, StockCount::count());
        $this->assertNull(StockLevel::firstWhere('product_id', $product->id));
    }

    // S5
    public function test_the_boundaries_zero_and_999999_with_three_decimals_are_accepted(): void
    {
        $product = $this->product('ARM-LED-400');

        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('correct_count')->table($product), ['quantity' => '0', 'expected_version' => 0])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('correct_count')->table($product), ['quantity' => '999999', 'expected_version' => 1])
            ->assertHasNoActionErrors();

        $this->assertSame(2, StockCount::count());
    }
}

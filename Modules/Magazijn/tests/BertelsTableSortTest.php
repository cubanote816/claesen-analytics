<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\ArchiveResource\Pages\ListArchive;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ListCandidates;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use Filament\Tables\Columns\Column;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Models\InventoryArchiveLine;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\GuestMode;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * MAG-17 B2/B6: every data column of New products, Stock and Archive sorts both ways and the empty values
 * stay last in both directions. The tables are emptied first so the order asserted is the whole order.
 */
class BertelsTableSortTest extends TestCase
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

    /** @param  list<int>  $ids */
    private function assertOrder(Testable $table, array $ids, string $message): void
    {
        $records = $table->instance()->getTableRecords();
        $actual = collect($records instanceof Paginator ? $records->items() : $records)->pluck('id')->all();
        $this->assertSame($ids, $actual, $message);
    }

    /**
     * Sorts $column both ways on a fresh component and asserts the exact order of record ids.
     *
     * @param  class-string  $page
     * @param  list<int>  $asc
     * @param  list<int>  $desc
     * @param  array<string, mixed>  $props
     */
    private function assertSorts(string $page, string $column, array $asc, array $desc, array $props = []): void
    {
        $this->assertOrder(Livewire::test($page, $props)->sortTable($column, 'asc'), $asc, "$column asc");
        $this->assertOrder(Livewire::test($page, $props)->sortTable($column, 'desc'), $desc, "$column desc");
    }

    /** Every column that is not the checkbox or the actions must be sortable. @return list<string> */
    private function unsortableColumns(string $page): array
    {
        $columns = Livewire::test($page)->instance()->getTable()->getColumns();

        return collect($columns)->filter(fn (Column $column): bool => ! $column->isSortable())->keys()->all();
    }

    // ---------------------------------------------------------------- New products

    private function candidate(array $attributes = [], ?array $counts = null): Candidate
    {
        $candidate = Candidate::create($attributes + [
            'description' => 'Spot '.Str::random(6), 'status' => 'pending', 'reported_by' => $this->office->id, 'source' => 'app',
        ]);
        foreach ($counts ?? [] as $quantity) {
            CandidateCount::create(['candidate_id' => $candidate->id, 'user_id' => $this->office->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => $quantity]);
        }

        return $candidate;
    }

    public function test_every_candidate_column_is_sortable(): void
    {
        $this->assertSame([], $this->unsortableColumns(ListCandidates::class));
    }

    public function test_candidates_sort_by_photo(): void
    {
        $without = $this->candidate();
        $with = $this->candidate();
        $with->addMedia(UploadedFile::fake()->image('a.jpg', 40, 40))->toMediaCollection('photos');

        $this->assertSorts(ListCandidates::class, 'photo', [$without->id, $with->id], [$with->id, $without->id]);
    }

    public function test_candidates_sort_by_barcode_with_empty_last(): void
    {
        $b = $this->candidate(['barcode' => '2']);
        $empty = $this->candidate();
        $a = $this->candidate(['barcode' => '1']);

        $this->assertSorts(ListCandidates::class, 'barcode', [$a->id, $b->id, $empty->id], [$b->id, $a->id, $empty->id]);
    }

    public function test_candidates_sort_by_description(): void
    {
        $b = $this->candidate(['description' => 'Bb']);
        $a = $this->candidate(['description' => 'Aa']);

        $this->assertSorts(ListCandidates::class, 'description', [$a->id, $b->id], [$b->id, $a->id]);
    }

    public function test_candidates_sort_by_quantity_of_the_latest_count_zero_before_not_counted(): void
    {
        // the latest count (highest id) is the one that counts, not the biggest or the oldest
        $many = $this->candidate([], ['50', '7']);
        $zero = $this->candidate([], ['4', '0']);
        $none = $this->candidate();
        $ten = $this->candidate([], ['10']);

        $this->assertSorts(ListCandidates::class, 'latestCount.quantity', [$zero->id, $many->id, $ten->id, $none->id], [$ten->id, $many->id, $zero->id, $none->id]);
    }

    public function test_candidates_sort_by_location_naturally_with_empty_last(): void
    {
        $p10 = $this->candidate(['warehouse' => 'W1', 'position' => '10']);
        $p2 = $this->candidate(['warehouse' => 'W1', 'position' => '2']);
        $p5 = $this->candidate(['warehouse' => 'W1', 'position' => '5']);
        $w2 = $this->candidate(['warehouse' => 'W2', 'position' => '1']);
        $onlyWarehouse = $this->candidate(['warehouse' => 'W1']);
        $empty = $this->candidate();

        $this->assertSorts(
            ListCandidates::class,
            'location',
            [$p2->id, $p5->id, $p10->id, $onlyWarehouse->id, $w2->id, $empty->id],
            [$w2->id, $p10->id, $p5->id, $p2->id, $onlyWarehouse->id, $empty->id],
        );
    }

    public function test_candidates_sort_by_reporter_with_guests_after_users(): void
    {
        $guestAccount = app(GuestMode::class)->account();
        $zoe = $this->officeUser(['name' => 'Zoe']);
        $ann = $this->officeUser(['name' => 'Ann']);
        $byZoe = $this->candidate(['reported_by' => $zoe->id]);
        $byAnn = $this->candidate(['reported_by' => $ann->id]);
        $guestB = $this->candidate(['reported_by' => $guestAccount->id, 'guest_cafca_user_id' => 7, 'guest_cafca_login' => 'BB']);
        $guestA = $this->candidate(['reported_by' => $guestAccount->id, 'guest_cafca_user_id' => 6, 'guest_cafca_login' => 'AA']);

        $this->assertSorts(
            ListCandidates::class,
            'reporter.name',
            [$byAnn->id, $byZoe->id, $guestA->id, $guestB->id],
            [$byZoe->id, $byAnn->id, $guestB->id, $guestA->id],
        );
    }

    public function test_candidates_sort_by_reported_on(): void
    {
        $new = $this->candidate(['created_at' => Carbon::parse('2026-12-24 10:00')]);
        $old = $this->candidate(['created_at' => Carbon::parse('2026-12-01 10:00')]);

        $this->assertSorts(ListCandidates::class, 'created_at', [$old->id, $new->id], [$new->id, $old->id], []);
    }

    public function test_candidates_sort_by_status_in_logical_order(): void
    {
        $rejected = $this->candidate(['status' => 'rejected', 'reason' => 'x']);
        $created = $this->candidate(['status' => 'created_in_cafca']);
        $pending = $this->candidate();
        $existing = $this->candidate(['status' => 'existing']);

        $props = [];
        $this->assertOrder(Livewire::test(ListCandidates::class, $props)->set('activeTab', 'all')->sortTable('status', 'asc'), [$pending->id, $existing->id, $created->id, $rejected->id], 'status asc');
        $this->assertOrder(Livewire::test(ListCandidates::class, $props)->set('activeTab', 'all')->sortTable('status', 'desc'), [$rejected->id, $created->id, $existing->id, $pending->id], 'status desc');
    }

    public function test_candidates_sort_by_suggestion_confidence_with_empty_last(): void
    {
        $low = $this->candidate(['suggestion_type' => 'product', 'suggestion_label' => 'A', 'suggestion_reason' => 'name', 'suggestion_confidence' => 0.45]);
        $none = $this->candidate();
        $high = $this->candidate(['suggestion_type' => 'product', 'suggestion_label' => 'B', 'suggestion_reason' => 'ean', 'suggestion_confidence' => 0.99]);

        $this->assertSorts(ListCandidates::class, 'suggestion', [$low->id, $high->id, $none->id], [$high->id, $low->id, $none->id]);
    }

    public function test_candidates_start_sorted_by_reported_on_descending_with_the_id_as_tiebreak(): void
    {
        $at = Carbon::parse('2026-12-24 10:00');
        $first = $this->candidate(['created_at' => $at]);
        $second = $this->candidate(['created_at' => $at]);
        $older = $this->candidate(['created_at' => $at->copy()->subDay()]);

        $this->assertOrder(Livewire::test(ListCandidates::class), [$second->id, $first->id, $older->id], 'default');
    }

    // ---------------------------------------------------------------- Stock

    private function stockProduct(string $reference, array $attributes = []): Product
    {
        return Product::create($attributes + [
            'cafca_id' => 'T-'.$reference, 'reference' => $reference, 'name' => 'Artikel '.$reference, 'is_active' => true,
        ]);
    }

    private function countStock(Product $product, string $quantity, ?User $by = null, ?string $at = null, array $guest = []): void
    {
        $by ??= $this->office;
        StockLevel::create(['product_id' => $product->id, 'quantity' => $quantity, 'version' => 1, 'counted_by' => $by->id, 'counted_at' => $at ?? '2026-12-20 10:00:00']);
        StockCount::create(['product_id' => $product->id, 'user_id' => $by->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => $quantity] + $guest);
    }

    private function emptyStock(): void
    {
        Product::query()->delete();
    }

    public function test_every_stock_column_is_sortable(): void
    {
        $this->assertSame([], $this->unsortableColumns(ListStock::class));
    }

    public function test_stock_sorts_by_barcode_reference_and_name(): void
    {
        $this->emptyStock();
        $b = $this->stockProduct('B-2', ['barcode' => '2', 'name' => 'Bb']);
        $empty = $this->stockProduct('C-3', ['barcode' => null, 'name' => 'Cc']);
        $a = $this->stockProduct('A-1', ['barcode' => '1', 'name' => 'Aa']);

        $this->assertSorts(ListStock::class, 'barcode', [$a->id, $b->id, $empty->id], [$b->id, $a->id, $empty->id]);
        $this->assertSorts(ListStock::class, 'reference', [$a->id, $b->id, $empty->id], [$empty->id, $b->id, $a->id]);
        $this->assertSorts(ListStock::class, 'name', [$a->id, $b->id, $empty->id], [$empty->id, $b->id, $a->id]);
    }

    public function test_stock_sorts_by_the_shown_location_naturally(): void
    {
        $this->emptyStock();
        $p10 = $this->stockProduct('R1', ['location' => '10', 'cafca_position' => '10']);
        $p2 = $this->stockProduct('R2', ['location' => '2', 'cafca_position' => '2']);
        $fromApp = $this->stockProduct('R3', ['location' => null, 'cafca_position' => null, 'app_position' => '5']);
        $text = $this->stockProduct('R4', ['location' => 'A-01-3', 'cafca_position' => 'A-01-3']);
        $empty = $this->stockProduct('R5');

        $this->assertSorts(
            ListStock::class,
            'location',
            [$p2->id, $fromApp->id, $p10->id, $text->id, $empty->id],
            [$text->id, $p10->id, $fromApp->id, $p2->id, $empty->id],
        );
    }

    public function test_stock_sorts_by_quantity_a_counted_zero_is_a_value_and_not_counted_is_empty(): void
    {
        $this->emptyStock();
        $five = $this->stockProduct('Q1');
        $zero = $this->stockProduct('Q2');
        $none = $this->stockProduct('Q3');
        $twelve = $this->stockProduct('Q4');
        $this->countStock($five, '5');
        $this->countStock($zero, '0');
        $this->countStock($twelve, '12.5');

        $this->assertSorts(ListStock::class, 'stock.quantity', [$zero->id, $five->id, $twelve->id, $none->id], [$twelve->id, $five->id, $zero->id, $none->id]);
    }

    public function test_stock_sorts_by_counted_by_with_guests_after_users_and_not_counted_last(): void
    {
        $this->emptyStock();
        $guestAccount = app(GuestMode::class)->account();
        $zoe = $this->officeUser(['name' => 'Zoe']);
        $ann = $this->officeUser(['name' => 'Ann']);
        $byZoe = $this->stockProduct('W1');
        $byAnn = $this->stockProduct('W2');
        $guestB = $this->stockProduct('W3');
        $guestA = $this->stockProduct('W4');
        $none = $this->stockProduct('W5');
        $this->countStock($byZoe, '1', $zoe);
        $this->countStock($byAnn, '1', $ann);
        // the guest login is the one of the LAST count, not of an earlier one
        $this->countStock($guestB, '1', $guestAccount, guest: ['guest_cafca_user_id' => 7, 'guest_cafca_login' => 'ZZ']);
        StockCount::create(['product_id' => $guestB->id, 'user_id' => $guestAccount->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => 2, 'guest_cafca_user_id' => 7, 'guest_cafca_login' => 'BB']);
        $this->countStock($guestA, '1', $guestAccount, guest: ['guest_cafca_user_id' => 6, 'guest_cafca_login' => 'AA']);

        $this->assertSorts(
            ListStock::class,
            'stock.user.name',
            [$byAnn->id, $byZoe->id, $guestA->id, $guestB->id, $none->id],
            [$byZoe->id, $byAnn->id, $guestB->id, $guestA->id, $none->id],
        );
    }

    // MAG-23: the column «Counted on» became «Last counted» (combined with CAFCA's; the combined sort is in LastCountedPanelTest)
    public function test_stock_sorts_by_last_counted_with_not_counted_last(): void
    {
        $this->emptyStock();
        $old = $this->stockProduct('D1');
        $new = $this->stockProduct('D2');
        $none = $this->stockProduct('D3');
        $this->countStock($old, '1', at: '2026-12-01 09:00:00');
        $this->countStock($new, '1', at: '2026-12-24 09:00:00');

        $this->assertSorts(ListStock::class, 'last_counted', [$old->id, $new->id, $none->id], [$new->id, $old->id, $none->id]);
    }

    public function test_stock_starts_sorted_by_reference_ascending(): void
    {
        $this->emptyStock();
        $b = $this->stockProduct('B');
        $a = $this->stockProduct('A');

        $this->assertOrder(Livewire::test(ListStock::class), [$a->id, $b->id], 'default');
    }

    /** Data queries of one sort request (the component is mounted before the log starts). */
    private function queriesOfASort(string $column): int
    {
        $table = Livewire::test(ListStock::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $table->sortTable($column, 'desc');
        // The data queries only: every row action asks MagazijnAccess for the site of the panel (`sites`), a
        // lookup that repeats per row today and has nothing to do with the sort.
        $queries = collect(DB::getQueryLog())->filter(fn (array $log): bool => str_contains($log['query'], 'magazijn_') || str_contains($log['query'], '`users`'))->count();
        DB::disableQueryLog();

        return $queries;
    }

    public function test_the_stock_list_sorted_by_the_sub_selects_has_no_n_plus_one(): void
    {
        $this->emptyStock();
        $products = collect(range(1, 3))->map(fn (int $n) => $this->stockProduct(sprintf('N%02d', $n)));
        $products->each(fn (Product $product, int $i) => $this->countStock($product, (string) $i));
        $columns = ['stock.quantity', 'stock.user.name', 'last_counted', 'last_movement', 'location'];
        $few = array_combine($columns, array_map(fn (string $column): int => $this->queriesOfASort($column), $columns));

        foreach (range(4, 20) as $n) {
            $this->countStock($this->stockProduct(sprintf('N%02d', $n)), (string) $n);
        }

        foreach ($columns as $column) {
            $this->assertSame($few[$column], $this->queriesOfASort($column), "$column: the number of queries must not grow with the rows (20 rows vs 3)");
        }
    }

    // ---------------------------------------------------------------- Archive

    private function line(int $row, array $attributes = []): InventoryArchiveLine
    {
        return InventoryArchiveLine::create($attributes + [
            'year' => 2025, 'sheet_row' => $row, 'block' => 'cafca', 'imported_by' => $this->office->id, 'imported_at' => now(),
        ]);
    }

    public function test_every_archive_column_is_sortable(): void
    {
        $this->assertSame([], $this->unsortableColumns(ListArchive::class));
    }

    public function test_archive_sorts_by_year_sheet_row_and_block(): void
    {
        $a = $this->line(30, ['year' => 2024, 'block' => 'outside']);
        $b = $this->line(10, ['year' => 2025, 'block' => 'cafca']);
        $c = $this->line(20, ['year' => 2026, 'block' => 'cafca']);

        $this->assertSorts(ListArchive::class, 'year', [$a->id, $b->id, $c->id], [$c->id, $b->id, $a->id]);
        $this->assertSorts(ListArchive::class, 'sheet_row', [$b->id, $c->id, $a->id], [$a->id, $c->id, $b->id]);
        $this->assertSorts(ListArchive::class, 'block', [$b->id, $c->id, $a->id], [$a->id, $b->id, $c->id]);
    }

    /** @return array<string, array{0: string, 1: array{0: mixed, 1: mixed}}> */
    public static function nullableColumns(): array
    {
        return [
            'warehouse' => ['warehouse', ['Aa', 'Bb']],
            'reference' => ['reference', ['A-1', 'B-2']],
            'description' => ['description', ['Aa', 'Bb']],
            'unit_price' => ['unit_price', ['1.5', '20']],
            'quantity' => ['quantity', ['0', '3']],
            'total' => ['total', ['0', '12.5']],
        ];
    }

    /** @param  array{0: mixed, 1: mixed}  $values */
    #[DataProvider('nullableColumns')]
    public function test_archive_sorts_the_nullable_columns_with_empty_last(string $column, array $values): void
    {
        $high = $this->line(1, [$column => $values[1]]);
        $empty = $this->line(2);
        $low = $this->line(3, [$column => $values[0]]);

        $this->assertSorts(ListArchive::class, $column, [$low->id, $high->id, $empty->id], [$high->id, $low->id, $empty->id]);
    }

    public function test_archive_sorts_the_position_naturally_with_empty_last(): void
    {
        $p10 = $this->line(1, ['position' => '10']);
        $p2 = $this->line(2, ['position' => '2']);
        $empty = $this->line(3);
        $p5 = $this->line(4, ['position' => '5']);
        $text = $this->line(5, ['position' => 'A1']);

        $this->assertSorts(ListArchive::class, 'position', [$p2->id, $p5->id, $p10->id, $text->id, $empty->id], [$text->id, $p10->id, $p5->id, $p2->id, $empty->id]);
    }

    public function test_archive_sorts_by_matches_a_product(): void
    {
        $matched = $this->line(1, ['product_id' => $this->stockProduct('M1')->id]);
        $unmatched = $this->line(2);

        $this->assertSorts(ListArchive::class, 'product_id', [$unmatched->id, $matched->id], [$matched->id, $unmatched->id]);
    }

    public function test_archive_starts_sorted_by_sheet_row_ascending(): void
    {
        $b = $this->line(20);
        $a = $this->line(10);

        $this->assertOrder(Livewire::test(ListArchive::class), [$a->id, $b->id], 'default');
    }
}

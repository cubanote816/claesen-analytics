<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\InventoryArchiveLine;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\InventoryWorkbookReader;
use Modules\Magazijn\Services\StockCounter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** KNX-82 S2–S5, S7: the Inventaris.xlsx import (2025 archive + 2026 counts). */
class InventarisImportTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    private string $dir;

    private string $file;

    private User $runner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->dir = sys_get_temp_dir().'/magazijn-import-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->file = $this->dir.'/Inventaris.xlsx';
        InventoryWorkbookFixture::build($this->file);
        $this->runner = $this->officeUser(['email' => 'runner@example.test']);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** MOF-GIET-16 was already counted by somebody else before the import. */
    private function alreadyCounted(): User
    {
        $other = $this->officeUser(['email' => 'other@example.test']);
        app(StockCounter::class)->record($this->product('MOF-GIET-16'), $other, '1', 0, '11111111-1111-4111-8111-111111111111');

        return $other;
    }

    /** A null option is left out of the invocation. */
    private function run_(array $options = []): PendingCommand
    {
        $arguments = $options + ['path' => $this->file, '--archive' => '2025', '--counts' => '2026', '--user' => 'runner@example.test'];

        return $this->artisan('magazijn:import-inventaris', array_filter($arguments, fn ($value) => $value !== null));
    }

    /** @return array{archive: int, counts: int, levels: int} */
    private function state(): array
    {
        return ['archive' => InventoryArchiveLine::count(), 'counts' => StockCount::count(), 'levels' => StockLevel::count()];
    }

    // S2
    public function test_the_reader_normalizes_rows_blocks_and_totals(): void
    {
        $rows = collect((new InventoryWorkbookReader)->rows($this->file, '2025'))->keyBy('sheetRow');

        $this->assertSame([2, 3, 260, 261, 262, 263, 264, 265], $rows->keys()->all(), 'header, blank rows and the SUM row are skipped');
        $this->assertSame('outside', $rows[2]->block);
        $this->assertSame('cafca', $rows[260]->block);
        $this->assertSame('arm-led-400', $rows[261]->key());
        $this->assertSame('arm-led-400', $rows[261]->reference, 'trimmed');
        $this->assertEqualsWithDelta(10.0, $rows[2]->total, 0.00001, 'a formula total is recomputed EP×aantal');
        $this->assertEqualsWithDelta(10.0, $rows[3]->total, 0.00001);
        $this->assertEqualsWithDelta(6.4664, $rows[260]->total, 0.00001);
        $this->assertEqualsWithDelta(9.6996, $rows[261]->total, 0.00001);
        $this->assertNull($rows[265]->quantity);
        $this->assertSame('Bestelwagen 1', $rows[262]->warehouse);
        $this->assertSame(['2026', '2025'], (new InventoryWorkbookReader)->sheetNames($this->file));
    }

    // S7
    public function test_dry_run_writes_nothing_and_reports_the_numbers(): void
    {
        $this->alreadyCounted();
        $before = $this->state();

        $this->run_(['--dry-run' => true])
            ->expectsOutputToContain('Sheet 2025 (archive): 8 rows read (6 CAFCA, 2 outside CAFCA), 5 matched a product.')
            ->expectsOutputToContain('Archive 2025: 8 lines to store (8 new, 0 existing).')
            ->expectsOutputToContain('Sheet 2026 (counts): 7 rows read, 6 with quantity.')
            ->expectsOutputToContain('Counts: 2 to record, 1 skipped (already counted), 0 already imported, 2 unmatched.')
            ->expectsOutputToContain('Skipped, already counted: MOF-GIET-16')
            ->expectsOutputToContain('Dry run: nothing was written.')
            ->assertExitCode(0);

        $this->assertSame($before, $this->state());
        $this->assertSame(1, $before['levels']);
    }

    // S3
    public function test_archive_lines_are_stored_with_block_match_and_values(): void
    {
        $this->run_(['--counts' => null])->expectsOutputToContain('Imported.')->assertExitCode(0);

        $this->assertSame(8, InventoryArchiveLine::where('year', 2025)->count());
        $this->assertSame(0, StockCount::count(), 'no --counts, no counts');

        $line = fn (int $row) => InventoryArchiveLine::where(['year' => 2025, 'sheet_row' => $row])->firstOrFail();

        $arm = $line(260);
        $this->assertSame('cafca', $arm->block);
        $this->assertSame('Magazijn', $arm->warehouse);
        $this->assertSame('10', $arm->position);
        $this->assertSame('ARM-LED-400', $arm->reference);
        $this->assertSame('Led-armatuur', $arm->description);
        $this->assertSame('3.2332', $arm->unit_price);
        $this->assertSame('2.000', $arm->quantity);
        $this->assertSame('6.4664', $arm->total);
        $this->assertSame($this->product('ARM-LED-400')->id, $arm->product_id);
        $this->assertSame($this->runner->id, $arm->imported_by);
        $this->assertNotNull($arm->imported_at);

        $this->assertSame($this->product('ARM-LED-400')->id, $line(261)->product_id, 'case-insensitive, trimmed');
        $this->assertSame('9.6996', $line(261)->total);
        $this->assertSame('127.5000', $line(262)->total, 'formula recomputed');
        $this->assertNull($line(263)->product_id, 'unmatched artikelnummer');
        $this->assertNull($line(265)->quantity);
        $this->assertNull($line(265)->total);

        $outside = $line(2);
        $this->assertSame('outside', $outside->block);
        $this->assertNull($outside->warehouse);
        $this->assertNull($outside->product_id);
        $this->assertSame('10.0000', $outside->total);

        $this->assertFalse(InventoryArchiveLine::where('year', 2025)->where('sheet_row', 266)->exists(), 'the SUM row is not archived');
    }

    // S3, S4
    public function test_a_rerun_is_idempotent(): void
    {
        $this->alreadyCounted();
        $this->run_()->assertExitCode(0);
        $after = $this->state();
        $this->assertSame(['archive' => 8, 'counts' => 3, 'levels' => 3], $after);

        $this->run_()
            ->expectsOutputToContain('Archive 2025: 8 lines to store (0 new, 8 existing).')
            ->expectsOutputToContain('Counts: 0 to record, 1 skipped (already counted), 2 already imported, 2 unmatched.')
            ->assertExitCode(0);

        $this->assertSame($after, $this->state());
    }

    // S4, S5
    public function test_counts_are_recorded_under_the_user_with_summed_quantity_and_history(): void
    {
        $this->run_(['--archive' => null])->assertExitCode(0);

        $arm = StockLevel::firstWhere('product_id', $this->product('ARM-LED-400')->id);
        $this->assertSame('5.500', $arm->quantity, 'repeated artikelnummer rows are summed');
        $this->assertSame(1, $arm->version);
        $this->assertSame($this->runner->id, $arm->counted_by);
        $this->assertNotNull($arm->counted_at);

        $count = StockCount::firstWhere('product_id', $this->product('ARM-LED-400')->id);
        $this->assertNull($count->previous_quantity);
        $this->assertSame('5.500', $count->quantity);
        $this->assertSame($this->runner->id, $count->user_id);

        $this->assertSame('3.000', StockLevel::firstWhere('product_id', $this->product('KAB-EXVB-4X16')->id)->quantity);
        $this->assertNull(StockLevel::firstWhere('product_id', $this->product('KAB-SCH-16')->id), 'a row without quantity is no count');
        $this->assertSame('9.000', StockLevel::firstWhere('product_id', $this->product('MOF-GIET-16')->id)->quantity, 'nobody counted it before here');
        $this->assertSame(3, StockCount::count());
        $this->assertSame(0, InventoryArchiveLine::count(), 'no --archive, nothing archived');
    }

    // S4
    public function test_a_product_already_counted_is_skipped_and_untouched(): void
    {
        $other = $this->alreadyCounted();
        $mof = $this->product('MOF-GIET-16');

        $this->run_()->expectsOutputToContain('Skipped, already counted: MOF-GIET-16')->assertExitCode(0);

        $level = StockLevel::firstWhere('product_id', $mof->id);
        $this->assertSame('1.000', $level->quantity);
        $this->assertSame(1, $level->version);
        $this->assertSame($other->id, $level->counted_by);
        $this->assertSame(1, StockCount::where('product_id', $mof->id)->count());
    }

    // S4 — the unmatched rows are only reported
    public function test_unmatched_rows_are_reported_and_create_nothing(): void
    {
        $this->run_(['--dry-run' => true])
            ->expectsOutputToContain('Unmatched rows (2026): row 2 OUT-1 (1), row 264 NOPE-1 (2)')
            ->assertExitCode(0);
    }

    // S5, S7
    #[DataProvider('invalidInvocations')]
    public function test_invalid_input_exits_1_and_writes_nothing(array $options, ?string $message): void
    {
        $this->officeUser(['email' => 'gone@example.test', 'is_active' => false]);
        $before = $this->state();

        $command = $this->run_($options);
        if ($message !== null) {
            $command->expectsOutputToContain($message);
        }
        $command->assertExitCode(1);

        $this->assertSame($before, $this->state());
    }

    public static function invalidInvocations(): array
    {
        return [
            'missing user' => [['--user' => null], 'The --user option is required'],
            'unknown user' => [['--user' => 'nobody@example.test'], 'No active user'],
            'inactive user' => [['--user' => 'gone@example.test'], 'No active user'],
            'unknown archive sheet' => [['--archive' => '1999'], 'Sheet [1999] not found'],
            'unknown counts sheet' => [['--counts' => '1999'], 'Sheet [1999] not found'],
            'non-numeric year' => [['--archive' => 'abc'], null],
            'file does not exist' => [['path' => '/nonexistent/Inventaris.xlsx'], 'File not found'],
            'nothing to do' => [['--archive' => null, '--counts' => null], 'Nothing to do'],
        ];
    }

    public function test_a_file_that_is_not_an_xlsx_exits_1(): void
    {
        file_put_contents($this->dir.'/bad.xlsx', 'not a zip');
        $before = $this->state();

        $this->artisan('magazijn:import-inventaris', ['path' => $this->dir.'/bad.xlsx', '--archive' => '2025', '--user' => 'runner@example.test'])->assertExitCode(1);

        $this->assertSame($before, $this->state());
    }
}

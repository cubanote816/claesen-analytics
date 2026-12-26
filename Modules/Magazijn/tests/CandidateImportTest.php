<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\InventoryWorkbookReader;
use Modules\Magazijn\Support\InventoryRow;
use Tests\TestCase;

/** MAG-11 S6: the initial load — Inventaris.xlsx rows that are not in CAFCA become candidates. */
class CandidateImportTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    private string $dir;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->dir = sys_get_temp_dir().'/magazijn-candidates-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->file = $this->dir.'/Inventaris.xlsx';
        InventoryWorkbookFixture::build($this->file);
        $this->officeUser(['email' => 'runner@example.test']);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function run_(array $options = [], ?string $path = null): PendingCommand
    {
        $arguments = $options + ['path' => $path ?? $this->file, '--user' => 'runner@example.test'];

        return $this->artisan('magazijn:import-candidates', array_filter($arguments, fn ($value) => $value !== null));
    }

    /** @return array{candidates: int, counts: int, stock_counts: int, levels: int} */
    private function state(): array
    {
        return ['candidates' => Candidate::count(), 'counts' => CandidateCount::count(), 'stock_counts' => StockCount::count(), 'levels' => StockLevel::count()];
    }

    private function candidate(string $key): Candidate
    {
        return Candidate::where('import_key', $key)->firstOrFail();
    }

    // S6 — dry run
    public function test_dry_run_writes_nothing_and_reports_the_numbers(): void
    {
        $before = $this->state();

        $this->run_(['--dry-run' => true])
            ->expectsOutputToContain('Sheets read: 2025 (8 rows), 2026 (7 rows).')
            ->expectsOutputToContain('Articles not in CAFCA: 4 (2 counted in 2026, 2 only in 2025).')
            ->expectsOutputToContain('Candidates: 4 to create, 0 already imported.')
            ->expectsOutputToContain('Counts: 4 to record (2 from 2026, 2 from 2025).')
            ->expectsOutputToContain('Dry run: nothing was written.')
            ->assertExitCode(0);

        $this->assertSame($before, $this->state());
    }

    // L5 — "solo nos interesa los del 2026": --sheet=2026 reads only that sheet, for the articles and the counts
    public function test_sheet_2026_only_loads_the_articles_and_quantities_of_that_sheet(): void
    {
        $this->run_(['--sheet' => '2026', '--dry-run' => true])
            ->expectsOutputToContain('Sheets read: 2026 (7 rows).')
            ->expectsOutputToContain('Articles not in CAFCA: 2 (2 with a quantity).')
            ->expectsOutputToContain('Candidates: 2 to create, 0 already imported.')
            ->expectsOutputToContain('Counts: 2 to record (2 from 2026, 0 from 2025).')
            ->assertExitCode(0);
        $this->assertSame(0, Candidate::count());

        $this->run_(['--sheet' => '2026'])->expectsOutputToContain('Imported. Candidates created: 2. Counts recorded: 2.')->assertExitCode(0);

        $this->assertEqualsCanonicalizing(['out-1', 'nope-1'], Candidate::pluck('import_key')->all());
        $this->assertSame(['inventaris_2026'], Candidate::distinct()->pluck('source')->all());
        $this->assertSame(0, CandidateCount::whereNotNull('note')->count(), 'no 2025 quantity is used');
        $this->assertSame(['inventaris_2026', 264, 'Magazijn', '14'], [$this->candidate('nope-1')->source, $this->candidate('nope-1')->source_row, $this->candidate('nope-1')->warehouse, $this->candidate('nope-1')->position]);
        $this->assertSame('1.000', $this->candidate('out-1')->counts->sole()->quantity);
    }

    public function test_sheet_2026_does_not_need_the_2025_sheet_and_refuses_an_unknown_sheet(): void
    {
        $reader = $this->mock(InventoryWorkbookReader::class);
        $reader->shouldReceive('sheetNames')->andReturn(['2026']);
        $reader->shouldReceive('rows')->with($this->file, '2026')->andReturn([new InventoryRow(2, 'outside', null, null, 'X-1', 'Iets', null, 4.0, null)]);
        $reader->shouldNotReceive('rows')->with($this->file, '2025');

        $this->run_(['--sheet' => '2026'])->expectsOutputToContain('Imported. Candidates created: 1. Counts recorded: 1.')->assertExitCode(0);
        $this->run_(['--sheet' => '2024'])->expectsOutputToContain('The --sheet option must be 2025 or 2026.')->assertExitCode(1);
        $this->assertSame(1, Candidate::count());
    }

    // S6 — what becomes a candidate
    public function test_articles_outside_cafca_become_candidates_with_source_row_location_and_count(): void
    {
        $this->run_()->expectsOutputToContain('Imported. Candidates created: 4. Counts recorded: 4.')->assertExitCode(0);

        $this->assertSame(4, Candidate::count());
        $runner = User::firstWhere('email', 'runner@example.test');

        // in both sheets: 2026 wins (description, row, count); the location comes from 2025 when it has one
        $out1 = $this->candidate('out-1');
        $this->assertSame('inventaris_2026', $out1->source);
        $this->assertSame(2, $out1->source_row);
        $this->assertSame('Buiten artikel 1', $out1->description);
        $this->assertSame('OUT-1', $out1->supplier_reference);
        $this->assertSame('pending', $out1->status);
        $this->assertSame($runner->id, $out1->reported_by);
        $this->assertNull($out1->client_uuid);
        $this->assertNull($out1->warehouse);
        $this->assertSame('1.000', $out1->counts->sole()->quantity);
        $this->assertNull($out1->counts->sole()->note);

        // 2026 only
        $nope = $this->candidate('nope-1');
        $this->assertSame(['inventaris_2026', 264, 'Magazijn', '14'], [$nope->source, $nope->source_row, $nope->warehouse, $nope->position]);
        $this->assertSame('2.000', $nope->counts->sole()->quantity);

        // 2025 only: the 2025 quantity, marked as such
        $out2 = $this->candidate('out-2');
        $this->assertSame(['inventaris_2025', 3], [$out2->source, $out2->source_row]);
        $this->assertSame('10.000', $out2->counts->sole()->quantity);
        $this->assertSame('Inventaris 2025 (niet geteld in 2026)', $out2->counts->sole()->note);
        $unknown = $this->candidate('unknown-9');
        $this->assertSame(['inventaris_2025', 263, 'Magazijn', '13'], [$unknown->source, $unknown->source_row, $unknown->warehouse, $unknown->position]);

        // the articles CAFCA has (matched by artikelnummer) are not candidates; nothing touches the stock
        $this->assertSame(0, Candidate::whereIn('import_key', ['arm-led-400', 'kab-exvb-4x16', 'mof-giet-16', 'kab-sch-16'])->count());
        $this->assertSame(0, StockCount::count());
        $this->assertSame(0, StockLevel::count());
    }

    public function test_an_article_without_artikelnummer_is_identified_by_its_description(): void
    {
        $reader = $this->mock(InventoryWorkbookReader::class);
        $row = fn (int $n, ?string $ref, string $description, ?float $quantity, ?string $warehouse = null) => new InventoryRow($n, 'outside', $warehouse, null, $ref, $description, null, $quantity, null);
        $reader->shouldReceive('sheetNames')->andReturn(['2026', '2025']);
        $reader->shouldReceive('rows')->with($this->file, '2026')->andReturn([$row(2, null, 'Lasdoos  grijs', 3.0), $row(3, null, 'lasdoos grijs', 2.0)]);
        $reader->shouldReceive('rows')->with($this->file, '2025')->andReturn([$row(2, null, 'Lasdoos grijs', 9.0, 'Magazijn')]);

        $this->run_()->assertExitCode(0);

        $candidate = Candidate::sole();
        $this->assertSame('d:lasdoos grijs', $candidate->import_key);
        $this->assertNull($candidate->supplier_reference);
        $this->assertSame('Magazijn', $candidate->warehouse);
        $this->assertSame('5.000', $candidate->counts->sole()->quantity, 'the rows of the same article in one sheet are summed');
    }

    // S6 — idempotent
    public function test_a_second_run_creates_nothing_more(): void
    {
        $this->run_()->assertExitCode(0);
        $after = $this->state();

        $this->run_(['--dry-run' => true])
            ->expectsOutputToContain('Candidates: 0 to create, 4 already imported.')
            ->expectsOutputToContain('Counts: 0 to record')
            ->assertExitCode(0);
        $this->run_()->expectsOutputToContain('Imported. Candidates created: 0. Counts recorded: 0.')->assertExitCode(0);

        $this->assertSame($after, $this->state());
    }

    public function test_a_candidate_already_reported_by_hand_is_not_touched_by_the_import(): void
    {
        $this->run_()->assertExitCode(0);
        $candidate = $this->candidate('out-2');
        $candidate->update(['status' => 'rejected', 'reason' => 'dubbel']);

        $this->run_()->assertExitCode(0);

        $this->assertSame('rejected', $candidate->fresh()->status);
        $this->assertSame(1, $candidate->counts()->count());
    }

    // S6 — the suggestions are computed
    public function test_the_import_stores_the_suggestions(): void
    {
        $this->product('ARM-LED-400')->update(['supplier_reference' => 'OUT-2']);

        $this->run_()->assertExitCode(0);

        $out2 = $this->candidate('out-2');
        $this->assertSame('product', $out2->suggestion_type);
        $this->assertSame('supplier_reference', $out2->suggestion_reason);
    }

    // Errors
    public function test_it_refuses_a_missing_file_a_missing_or_unknown_user_and_a_missing_sheet(): void
    {
        $this->run_([], $this->dir.'/nope.xlsx')->expectsOutputToContain('File not found')->assertExitCode(1);
        $this->run_(['--user' => ' '])->expectsOutputToContain('The --user option is required')->assertExitCode(1);
        $this->run_(['--user' => 'ghost@example.test'])->expectsOutputToContain('No active user with email [ghost@example.test]')->assertExitCode(1);

        $this->officeUser(['email' => 'off@example.test', 'is_active' => false]);
        $this->run_(['--user' => 'off@example.test'])->expectsOutputToContain('No active user')->assertExitCode(1);

        $this->assertSame(0, Candidate::count());
    }

    public function test_it_refuses_a_workbook_without_the_2025_and_2026_sheets(): void
    {
        $reader = $this->mock(InventoryWorkbookReader::class);
        $reader->shouldReceive('sheetNames')->andReturn(['2026']);

        $this->run_()->expectsOutputToContain('Sheet [2025] not found')->assertExitCode(1);
        $this->assertSame(0, Candidate::count());
    }
}

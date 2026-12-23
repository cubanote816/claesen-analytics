<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\ArchiveResource;
use App\Filament\Bertels\Magazijn\Resources\ArchiveResource\Pages\ListArchive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\InventoryArchiveLine;
use Modules\Magazijn\Services\ArchiveExport;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

/** KNX-82 S6: the Archief screen (access, list, filters) and its Excel export. */
class MagazijnArchiveScreenTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    private const HEADER = ['Magazijn', 'Positie', 'Artikelnummer', 'Omschrijving', 'EP', 'Aantal', 'Totaal', 'In CAFCA', 'Rij'];

    private string $dir;

    private User $office;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->dir = sys_get_temp_dir().'/magazijn-archive-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        InventoryWorkbookFixture::build($this->dir.'/Inventaris.xlsx');

        $this->office = $this->officeUser(['name' => 'Lien Smet', 'email' => 'lien@example.test']);
        $this->artisan('magazijn:import-inventaris', ['path' => $this->dir.'/Inventaris.xlsx', '--archive' => '2025', '--user' => 'lien@example.test'])->assertExitCode(0);
        InventoryArchiveLine::create([
            'year' => 2024, 'sheet_row' => 300, 'block' => 'cafca', 'warehouse' => 'Oud magazijn', 'reference' => 'OLD-1', 'description' => 'Archief 2024',
            'quantity' => 1, 'imported_by' => $this->office->id, 'imported_at' => now(),
        ]);
        $this->travelTo(now()->setDate(2026, 12, 23)->setTime(9, 30));
        $this->signIn($this->office);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function line(int $year, int $row): InventoryArchiveLine
    {
        return InventoryArchiveLine::where(['year' => $year, 'sheet_row' => $row])->firstOrFail();
    }

    // S6
    public function test_a_bertels_user_opens_the_screen_and_a_claesen_admin_does_not(): void
    {
        $this->assertTrue(ArchiveResource::canAccess());
        $this->get('/bertels/magazijn-archief')->assertOk();

        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['admin']));
        $this->assertFalse(ArchiveResource::canAccess());
        $this->get('/bertels/magazijn-archief')->assertForbidden();
    }

    // KNX-81: every super_admin gets in, also a Claesen one.
    public function test_a_claesen_super_admin_opens_the_screen(): void
    {
        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['super_admin']));

        $this->assertTrue(ArchiveResource::canAccess());
        $this->get('/bertels/magazijn-archief')->assertOk();
    }

    // S6
    public function test_a_guest_is_sent_to_the_login(): void
    {
        auth()->logout();
        $this->get('/bertels/magazijn-archief')->assertRedirect();
    }

    // S6
    public function test_the_archive_is_read_only(): void
    {
        $line = $this->line(2025, 260);

        $this->assertFalse(ArchiveResource::canCreate());
        $this->assertFalse(ArchiveResource::canEdit($line));
        $this->assertFalse(ArchiveResource::canDelete($line));
        $this->assertFalse(ArchiveResource::canDeleteAny());
        $this->assertArrayNotHasKey('create', ArchiveResource::getPages());
        $this->assertArrayNotHasKey('edit', ArchiveResource::getPages());
    }

    // S6
    public function test_the_list_shows_the_archived_lines_with_their_values(): void
    {
        $arm = $this->line(2025, 260);

        Livewire::test(ListArchive::class)
            ->assertCanSeeTableRecords(InventoryArchiveLine::all())
            ->assertTableColumnStateSet('year', 2025, $arm)
            ->assertTableColumnStateSet('warehouse', 'Magazijn', $arm)
            ->assertTableColumnStateSet('reference', 'ARM-LED-400', $arm)
            ->assertTableColumnStateSet('description', 'Led-armatuur', $arm)
            ->assertTableColumnStateSet('quantity', '2.000', $arm)
            ->assertTableColumnStateSet('total', '6.4664', $arm)
            ->assertTableColumnExists('block')
            ->assertTableColumnExists('unit_price')
            ->assertTableColumnExists('product_id');
    }

    // S6
    public function test_filters_year_block_warehouse_and_matched(): void
    {
        $y2024 = $this->line(2024, 300);
        $outside = $this->line(2025, 2);
        $arm = $this->line(2025, 260);
        $unknown = $this->line(2025, 263);
        $van = $this->line(2025, 262);

        Livewire::test(ListArchive::class)
            ->filterTable('year', '2024')->assertCanSeeTableRecords([$y2024])->assertCanNotSeeTableRecords([$arm, $outside])
            ->resetTableFilters()
            ->filterTable('year', '2025')->assertCanSeeTableRecords([$arm, $outside])->assertCanNotSeeTableRecords([$y2024])
            ->resetTableFilters()
            ->filterTable('block', 'outside')->assertCanSeeTableRecords([$outside])->assertCanNotSeeTableRecords([$arm, $y2024])
            ->resetTableFilters()
            ->filterTable('warehouse', 'Bestelwagen 1')->assertCanSeeTableRecords([$van])->assertCanNotSeeTableRecords([$arm])
            ->resetTableFilters()
            ->filterTable('matched', true)->assertCanSeeTableRecords([$arm, $van])->assertCanNotSeeTableRecords([$unknown, $outside])
            ->resetTableFilters()
            ->filterTable('matched', false)->assertCanSeeTableRecords([$unknown, $outside])->assertCanNotSeeTableRecords([$arm, $van]);
    }

    // S6
    public function test_search_finds_the_artikelnummer_and_the_omschrijving(): void
    {
        $arm = $this->line(2025, 260);
        $van = $this->line(2025, 262);

        Livewire::test(ListArchive::class)
            ->searchTable('ARM-LED')->assertCanSeeTableRecords([$arm])->assertCanNotSeeTableRecords([$van])
            ->searchTable('Grondkabel')->assertCanSeeTableRecords([$van])->assertCanNotSeeTableRecords([$arm]);
    }

    // S6
    public function test_the_export_action_downloads_the_year_and_requires_an_archived_year(): void
    {
        Livewire::test(ListArchive::class)
            ->callAction('export', ['year' => 2025])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('bertels-inventaris-archief-2025.xlsx');

        Livewire::test(ListArchive::class)->callAction('export', ['year' => 1999])->assertHasActionErrors(['year']);
        Livewire::test(ListArchive::class)->callAction('export', ['year' => null])->assertHasActionErrors(['year' => 'required']);
    }

    // S6 — access is checked again when the action is offered and when it runs
    public function test_the_export_is_not_offered_when_access_is_lost(): void
    {
        $page = Livewire::test(ListArchive::class)->assertActionVisible('export');
        $this->office->is_active = false;

        $page->assertActionHidden('export');
    }

    /** @return list<list<mixed>> */
    private function export(int $year): array
    {
        $path = $this->dir.'/export.xlsx';
        app(ArchiveExport::class)->write($path, $year);

        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $this->assertSame('Inventaris '.$year.' (archief)', $sheet->getName());
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        return $rows;
    }

    // S6
    public function test_the_export_has_title_groups_subtotals_and_a_grand_total_without_formulas(): void
    {
        $rows = $this->export(2025);

        $this->assertSame('Electro Bertels · Inventaris 2025 (archief)', $rows[0][0]);
        $this->assertStringContainsString('Geëxporteerd 23-12-2026 09:30', $rows[1][0]);
        $this->assertStringContainsString('8 regels', $rows[1][0]);
        $this->assertSame(self::HEADER, array_slice($rows[3], 0, 9));

        $body = array_slice($rows, 4);
        $labels = array_values(array_filter(array_map(fn (array $r) => $r[0] ?? null, $body), fn ($v) => is_string($v) && (str_starts_with($v, 'Subtotaal') || str_starts_with($v, 'TOTAAL') || str_starts_with($v, 'Totaal'))));
        $this->assertSame(['Subtotaal Bestelwagen 1', 'Subtotaal Magazijn', 'Subtotaal Buiten CAFCA', 'TOTAAL', 'Totaal CAFCA (zonder Buiten CAFCA)'], $labels);

        $byLabel = [];
        foreach ($body as $r) {
            $byLabel[$r[0] ?? ''] = $r;
        }
        $this->assertEqualsWithDelta(127.5, $byLabel['Subtotaal Bestelwagen 1'][6], 0.0001);
        $this->assertEqualsWithDelta(29.666, $byLabel['Subtotaal Magazijn'][6], 0.0001);
        $this->assertEqualsWithDelta(20.0, $byLabel['Subtotaal Buiten CAFCA'][6], 0.0001);
        $this->assertEqualsWithDelta(177.166, $byLabel['TOTAAL'][6], 0.0001);
        $this->assertEqualsWithDelta(157.166, $byLabel['Totaal CAFCA (zonder Buiten CAFCA)'][6], 0.0001);

        // groups in order, the outside block last, lines inside a group by position
        $groups = array_values(array_unique(array_filter(array_map(fn (array $r) => $r[2] !== null && $r[2] !== '' ? $r[0] : null, $body))));
        $this->assertSame(['Bestelwagen 1', 'Magazijn', 'Buiten CAFCA'], $groups);
        $magazijn = array_values(array_filter($body, fn (array $r) => ($r[0] ?? null) === 'Magazijn' && ($r[2] ?? '') !== ''));
        $this->assertSame(['ARM-LED-400', 'arm-led-400', 'UNKNOWN-9', 'MOF-GIET-16', 'KAB-SCH-16'], array_column($magazijn, 2));
        $this->assertSame(['Ja', 'Ja', 'Nee', 'Ja', 'Ja'], array_column($magazijn, 7));
        $this->assertSame([260, 261, 263, 264, 265], array_column($magazijn, 8));
        $outside = array_values(array_filter($body, fn (array $r) => ($r[0] ?? null) === 'Buiten CAFCA' && ($r[2] ?? '') !== ''));
        $this->assertSame(['OUT-1', 'OUT-2'], array_column($outside, 2));
        $this->assertSame(['Nee', 'Nee'], array_column($outside, 7));

        $zip = new ZipArchive;
        $zip->open($this->dir.'/export.xlsx');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_starts_with($zip->getNameIndex($i), 'xl/worksheets/')) {
                $this->assertStringNotContainsString('<f>', $zip->getFromIndex($i));
            }
        }
        $zip->close();
    }
}

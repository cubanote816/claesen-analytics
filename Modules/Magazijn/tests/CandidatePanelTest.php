<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\CandidateResource;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ListCandidates;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ViewCandidate;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\RelationManagers\CandidateCountsRelationManager;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\CandidateExport;
use Modules\Magazijn\Services\CandidateMatcher;
use Modules\Magazijn\Services\StockCounter;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

/** MAG-11 S5: the "Nieuwe producten" screen of the Bertels panel, its actions and the Excel export. */
class CandidatePanelTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    private User $office;

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->reporter = $this->officeUser(['name' => 'Jan Peeters']);
        $this->office = $this->signIn($this->officeUser(['name' => 'Lien Smet']));
    }

    private function candidate(array $attributes = [], ?string $quantity = null): Candidate
    {
        $candidate = Candidate::create($attributes + [
            'description' => 'Spot buiten 20W zwart', 'status' => 'pending', 'reported_by' => $this->reporter->id, 'source' => 'app',
        ]);
        if ($quantity !== null) {
            CandidateCount::create(['candidate_id' => $candidate->id, 'user_id' => $this->reporter->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => $quantity]);
        }

        return $candidate;
    }

    // S5 — access
    public function test_a_bertels_user_opens_the_screen_and_a_claesen_admin_does_not(): void
    {
        $this->assertTrue(CandidateResource::canAccess());
        $this->get('/bertels/magazijn-nieuwe-producten')->assertOk();

        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['admin']));
        $this->assertFalse(CandidateResource::canAccess());
        $this->get('/bertels/magazijn-nieuwe-producten')->assertForbidden();
    }

    public function test_a_guest_is_sent_to_the_login_and_a_claesen_super_admin_gets_in(): void
    {
        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['super_admin']));
        $this->get('/bertels/magazijn-nieuwe-producten')->assertOk();

        auth()->logout();
        $this->get('/bertels/magazijn-nieuwe-producten')->assertRedirect();
    }

    public function test_candidates_are_never_created_or_deleted_by_hand_in_the_panel(): void
    {
        $candidate = $this->candidate();

        $this->assertFalse(CandidateResource::canCreate());
        $this->assertFalse(CandidateResource::canDelete($candidate));
        $this->assertFalse(CandidateResource::canDeleteAny());
        $this->assertFalse(CandidateResource::canEdit($candidate));
        $this->assertArrayNotHasKey('create', CandidateResource::getPages());
        $this->assertArrayNotHasKey('edit', CandidateResource::getPages());
    }

    // S5 — list
    public function test_the_list_shows_the_candidate_with_quantity_location_reporter_and_status(): void
    {
        $candidate = $this->candidate(['barcode' => '5400000000099', 'warehouse' => 'Magazijn', 'position' => 'C-04-2'], '3');
        CandidateCount::create(['candidate_id' => $candidate->id, 'user_id' => $this->reporter->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => '8.5']);

        Livewire::test(ListCandidates::class)
            ->assertCanSeeTableRecords([$candidate])
            ->assertTableColumnStateSet('barcode', '5400000000099', $candidate)
            ->assertTableColumnStateSet('description', 'Spot buiten 20W zwart', $candidate)
            ->assertTableColumnStateSet('latestCount.quantity', '8.500', $candidate)
            ->assertTableColumnStateSet('location', 'Magazijn / C-04-2', $candidate)
            ->assertTableColumnStateSet('reporter.name', 'Jan Peeters', $candidate)
            ->assertTableColumnStateSet('status', 'pending', $candidate)
            ->assertTableColumnExists('created_at')
            ->assertTableColumnExists('photo');
    }

    public function test_the_list_shows_the_top_suggestion_with_its_confidence(): void
    {
        $candidate = $this->candidate(['barcode' => '2900000001015', 'description' => 'Led armatuur']);
        app(CandidateMatcher::class)->refresh($candidate);
        $none = $this->candidate(['description' => 'Heel uniek ding']);

        $text = CandidateResource::suggestionText($candidate->fresh());
        $this->assertStringContainsString('ARM-LED-400', $text);
        $this->assertStringContainsString('99%', $text);
        $this->assertStringContainsString('Same EAN', $text);

        Livewire::test(ListCandidates::class)
            ->assertTableColumnStateSet('suggestion', $text, $candidate)
            ->assertTableColumnStateSet('suggestion', null, $none);
    }

    // S5 — filters
    public function test_tabs_status_and_filters_source_and_has_suggestion(): void
    {
        $pending = $this->candidate(['description' => 'A']);
        $rejected = $this->candidate(['description' => 'B', 'status' => 'rejected', 'reason' => 'dubbel']);
        $inventaris = $this->candidate(['description' => 'C', 'source' => 'inventaris_2026']);
        $similar = $this->candidate(['description' => 'D', 'barcode' => '2900000001015']);
        app(CandidateMatcher::class)->refresh($similar);

        Livewire::test(ListCandidates::class)
            ->set('activeTab', 'rejected')->assertCanSeeTableRecords([$rejected])->assertCanNotSeeTableRecords([$pending, $inventaris, $similar])
            ->set('activeTab', 'all')
            ->filterTable('source', 'inventaris_2026')->assertCanSeeTableRecords([$inventaris])->assertCanNotSeeTableRecords([$pending, $rejected, $similar])
            ->removeTableFilters()
            ->filterTable('has_suggestion', true)->assertCanSeeTableRecords([$similar])->assertCanNotSeeTableRecords([$pending, $rejected, $inventaris])
            ->removeTableFilters()
            ->filterTable('has_suggestion', false)->assertCanSeeTableRecords([$pending, $rejected, $inventaris])->assertCanNotSeeTableRecords([$similar]);
    }

    public function test_the_default_tab_shows_the_pending_candidates_and_search_finds_barcode_and_description(): void
    {
        $pending = $this->candidate(['description' => 'Spot buiten', 'barcode' => '5400000000099']);
        $done = $this->candidate(['description' => 'Spot oud', 'status' => 'created_in_cafca']);

        Livewire::test(ListCandidates::class)
            ->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$done])
            ->set('activeTab', 'created_in_cafca')->assertCanSeeTableRecords([$done])->assertCanNotSeeTableRecords([$pending])
            ->set('activeTab', 'all')
            ->searchTable('Spot oud')->assertCanSeeTableRecords([$done])->assertCanNotSeeTableRecords([$pending])
            ->searchTable('5400000000099')->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$done]);
    }

    // S5 — "Is bestaand artikel X"
    public function test_is_existing_article_marks_the_candidate_and_moves_the_latest_count_to_the_product(): void
    {
        $candidate = $this->candidate([], '3');
        CandidateCount::create(['candidate_id' => $candidate->id, 'user_id' => $this->reporter->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => '8.5']);
        $product = $this->product('ARM-LED-400');

        Livewire::test(ListCandidates::class)
            ->callAction(TestAction::make('mark_existing')->table($candidate), ['product_id' => $product->id])
            ->assertHasNoActionErrors()->assertNotified();

        $candidate->refresh();
        $this->assertSame('existing', $candidate->status);
        $this->assertSame($product->id, $candidate->matched_product_id);
        $this->assertSame($this->office->id, $candidate->resolved_by);
        $this->assertNotNull($candidate->resolved_at);

        $level = StockLevel::firstWhere('product_id', $product->id);
        $this->assertSame('8.500', $level->quantity);
        $this->assertSame($this->office->id, $level->counted_by, 'the office user signs the move');
        $count = StockCount::where('product_id', $product->id)->sole();
        $this->assertSame($this->office->id, $count->user_id);
        $this->assertNotSame($candidate->latestCount->client_uuid, $count->client_uuid, 'a new uuid, not the candidate count one');
        $this->assertSame($count->id, $candidate->latestCount->moved_stock_count_id);
        $this->assertSame(2, $candidate->counts()->count(), 'the candidate history stays');
    }

    public function test_is_existing_article_without_a_count_only_marks_the_candidate(): void
    {
        $candidate = $this->candidate();

        Livewire::test(ListCandidates::class)
            ->callAction(TestAction::make('mark_existing')->table($candidate), ['product_id' => $this->product('ARM-LED-400')->id])
            ->assertHasNoActionErrors();

        $this->assertSame('existing', $candidate->fresh()->status);
        $this->assertSame(0, StockCount::count());
    }

    public function test_is_existing_article_never_overwrites_a_count_the_product_already_has(): void
    {
        $product = $this->product('ARM-LED-400');
        app(StockCounter::class)->record($product, $this->reporter, '20', 0, (string) Str::uuid());
        $candidate = $this->candidate([], '8');

        Livewire::test(ListCandidates::class)
            ->callAction(TestAction::make('mark_existing')->table($candidate), ['product_id' => $product->id])
            ->assertHasNoActionErrors()->assertNotified();

        $this->assertSame('20.000', StockLevel::firstWhere('product_id', $product->id)->quantity);
        $this->assertSame(1, StockCount::count());
        $this->assertSame('existing', $candidate->fresh()->status);
        $this->assertNull($candidate->latestCount->moved_stock_count_id);
    }

    public function test_is_existing_article_needs_an_active_product_and_is_only_offered_while_pending(): void
    {
        $candidate = $this->candidate();
        $inactive = Product::where('is_active', false)->first() ?? tap($this->product('KAB-SCH-16'))->update(['is_active' => false]);

        foreach ([[null, 'required'], [$inactive->id, null], [999999, null]] as [$productId, $rule]) {
            Livewire::test(ListCandidates::class)
                ->callAction(TestAction::make('mark_existing')->table($candidate), ['product_id' => $productId])
                ->assertHasActionErrors($rule === null ? ['product_id'] : ['product_id' => $rule]);
        }
        $this->assertSame('pending', $candidate->fresh()->status);

        $done = $this->candidate(['status' => 'rejected', 'reason' => 'x']);
        Livewire::test(ListCandidates::class)->set('activeTab', 'rejected')
            ->assertActionHidden(TestAction::make('mark_existing')->table($done))
            ->assertActionHidden(TestAction::make('mark_created_in_cafca')->table($done))
            ->assertActionHidden(TestAction::make('reject')->table($done));
    }

    public function test_the_product_prefilled_is_the_top_suggestion(): void
    {
        $candidate = $this->candidate(['barcode' => '2900000001015']);
        app(CandidateMatcher::class)->refresh($candidate);

        Livewire::test(ListCandidates::class)
            ->mountAction(TestAction::make('mark_existing')->table($candidate))
            ->assertActionDataSet(['product_id' => $this->product('ARM-LED-400')->id]);
    }

    // S5 — "Aangemaakt in CAFCA" and "Afwijzen"
    public function test_created_in_cafca_marks_the_candidate_and_keeps_its_counts(): void
    {
        $candidate = $this->candidate([], '4');

        Livewire::test(ListCandidates::class)
            ->callAction(TestAction::make('mark_created_in_cafca')->table($candidate))
            ->assertHasNoActionErrors()->assertNotified();

        $candidate->refresh();
        $this->assertSame('created_in_cafca', $candidate->status);
        $this->assertSame($this->office->id, $candidate->resolved_by);
        $this->assertNull($candidate->matched_product_id);
        $this->assertSame(1, $candidate->counts()->count());
        $this->assertSame(0, StockCount::count(), 'the sync will bring the product; nothing is moved');
    }

    public function test_reject_needs_a_reason_and_stores_it(): void
    {
        $candidate = $this->candidate();

        Livewire::test(ListCandidates::class)->callAction(TestAction::make('reject')->table($candidate), ['reason' => ''])->assertHasActionErrors(['reason' => 'required']);
        Livewire::test(ListCandidates::class)->callAction(TestAction::make('reject')->table($candidate), ['reason' => str_repeat('x', 501)])->assertHasActionErrors(['reason']);
        $this->assertSame('pending', $candidate->fresh()->status);

        Livewire::test(ListCandidates::class)
            ->callAction(TestAction::make('reject')->table($candidate), ['reason' => 'Dubbel: bestaat al'])->assertHasNoActionErrors();

        $candidate->refresh();
        $this->assertSame('rejected', $candidate->status);
        $this->assertSame('Dubbel: bestaat al', $candidate->reason);
        $this->assertSame($this->office->id, $candidate->resolved_by);
    }

    // S5 — access is checked again
    public function test_the_actions_are_hidden_and_refused_when_access_is_lost(): void
    {
        $candidate = $this->candidate([], '2');
        $page = Livewire::test(ListCandidates::class)->assertActionVisible(TestAction::make('mark_created_in_cafca')->table($candidate));
        $this->office->is_active = false;

        $page->assertActionHidden(TestAction::make('mark_created_in_cafca')->table($candidate))
            ->assertActionHidden(TestAction::make('reject')->table($candidate))
            ->assertActionHidden(TestAction::make('mark_existing')->table($candidate));
        $this->assertSame('pending', $candidate->fresh()->status);
    }

    // S5 — detail
    public function test_the_detail_shows_the_data_the_suggestions_and_the_counts_history(): void
    {
        $candidate = $this->candidate(['barcode' => '2900000001015', 'brand' => 'Lumtec', 'description' => 'Led armatuur sportveld 400 W'], '3');
        CandidateCount::create(['candidate_id' => $candidate->id, 'user_id' => $this->reporter->id, 'client_uuid' => (string) Str::uuid(), 'quantity' => '5', 'note' => 'Inventaris 2025']);
        app(CandidateMatcher::class)->refresh($candidate);

        $this->get(CandidateResource::getUrl('view', ['record' => $candidate]))->assertOk();

        Livewire::test(ViewCandidate::class, ['record' => $candidate->id])
            ->assertSee('Lumtec')
            ->assertSee('ARM-LED-400')
            ->assertActionVisible('mark_existing')->assertActionVisible('mark_created_in_cafca')->assertActionVisible('reject');

        Livewire::test(CandidateCountsRelationManager::class, ['ownerRecord' => $candidate, 'pageClass' => ViewCandidate::class])
            ->assertCountTableRecords(2)
            ->assertSee('Inventaris 2025');
    }

    public function test_the_actions_work_from_the_detail_page_too(): void
    {
        $candidate = $this->candidate([], '6');

        Livewire::test(ViewCandidate::class, ['record' => $candidate->id])
            ->callAction('mark_existing', ['product_id' => $this->product('MOF-GIET-16')->id])->assertHasNoActionErrors();

        $this->assertSame('existing', $candidate->fresh()->status);
        $this->assertSame('6.000', StockLevel::firstWhere('product_id', $this->product('MOF-GIET-16')->id)->quantity);
    }

    public function test_refresh_suggestions_recomputes_them_for_the_pending_candidates(): void
    {
        $candidate = $this->candidate(['barcode' => '2900000001015']);
        $this->assertNull($candidate->suggestion_type);

        Livewire::test(ListCandidates::class)->callAction('refresh_suggestions')->assertHasNoActionErrors()->assertNotified();

        $this->assertSame('product', $candidate->fresh()->suggestion_type);
        $this->assertSame('ean', $candidate->fresh()->suggestion_reason);
    }

    // S5 — export
    public function test_the_bulk_export_downloads_the_selected_candidates(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 23)->setTime(9, 30));
        $a = $this->candidate(['description' => 'A']);
        $b = $this->candidate(['description' => 'B']);

        Livewire::test(ListCandidates::class)
            ->selectTableRecords([$a->id, $b->id])
            ->callTableBulkAction('export', [$a, $b])
            ->assertFileDownloaded('bertels-nieuwe-producten-2026-12-23-0930.xlsx');
    }

    /** @return list<list<mixed>> */
    private function export(array $ids): array
    {
        $path = sys_get_temp_dir().'/magazijn-candidates-'.bin2hex(random_bytes(6)).'.xlsx';
        app(CandidateExport::class)->write($path, $ids);

        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $this->assertSame('Nieuwe producten', $sheet->getName());
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        $zip = new ZipArchive;
        $zip->open($path);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_starts_with($zip->getNameIndex($i), 'xl/worksheets/')) {
                $this->assertStringNotContainsString('<f>', $zip->getFromIndex($i));
            }
        }
        $zip->close();
        @unlink($path);

        return $rows;
    }

    public function test_the_export_lists_the_fields_in_cafca_entry_order(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 23)->setTime(9, 30));
        $first = $this->candidate([
            'description' => 'Spot buiten 20W zwart', 'brand' => 'Lumtec', 'supplier_reference' => 'SP-20-B', 'unit' => 'st',
            'barcode' => '0123456789012', 'warehouse' => 'Magazijn', 'position' => 'C-04-2',
        ], '8.5');
        $second = $this->candidate(['description' => '=SUM(A1)', 'warehouse' => 'Bestelwagen 1']);
        $skipped = $this->candidate(['description' => 'Niet mee']);

        $rows = $this->export([$first->id, $second->id]);

        $this->assertSame('Electro Bertels · Nieuwe producten voor CAFCA', $rows[0][0]);
        $this->assertStringContainsString('Geëxporteerd 23-12-2026 09:30', $rows[1][0]);
        $this->assertStringContainsString('2 regels', $rows[1][0]);
        $this->assertSame(['Referentie / lev.ref.', 'Omschrijving', 'Merk', 'Eenheid', 'EAN', 'Magazijn', 'Positie', 'Aantal', 'Gemeld door'], array_slice($rows[3], 0, 9));

        $body = array_slice($rows, 4);
        // grouped by warehouse in natural order: Bestelwagen 1 before Magazijn
        $this->assertSame('=SUM(A1)', $body[0][1], 'text stays text, never a formula');
        $this->assertSame(['SP-20-B', 'Spot buiten 20W zwart', 'Lumtec', 'st', '0123456789012', 'Magazijn', 'C-04-2'], array_slice($body[1], 0, 7));
        $this->assertEquals(8.5, $body[1][7]);
        $this->assertSame('Jan Peeters', $body[1][8]);
        $this->assertCount(2, array_filter($body, fn (array $r) => ($r[1] ?? '') !== ''));
        $this->assertNotContains('Niet mee', array_column($body, 1));
    }
}

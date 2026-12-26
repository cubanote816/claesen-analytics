<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Pages\ZonesPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\Zone;
use Modules\Magazijn\Models\ZonePresence;
use Modules\Magazijn\Services\Zones;
use Tests\TestCase;

/**
 * MAG-24 S5: Warehouse > Zones — own zones CRUD and the progress table of ALL zones in the Bertels pattern (sortable,
 * the empty ones last), for the people MagazijnAccess lets in.
 */
class ZonesPanelTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private User $office;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        Product::query()->update(['is_active' => false]);
        $this->office = $this->signIn($this->officeUser(['name' => 'Lien Smet']));
        $this->at('2026-12-24 10:00:00');

        foreach ([['M1-A', 'Magazijn 1'], ['M1-B', 'Magazijn 1'], ['VAN-A', 'Bestelwagen']] as [$reference, $warehouse]) {
            $this->make($reference, $warehouse);
        }
        $this->make('HAL-A', 'Magazijn 1', ['app_warehouse' => 'Hal 3', 'app_position' => 'R-1']);
        Zone::create(['name' => 'Hal 3', 'description' => 'Achter', 'is_active' => true]);
        Zone::create(['name' => 'Hal 4', 'is_active' => false]);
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

    /** @return list<string> the names in the order of the table */
    private function names(Testable $page): array
    {
        return collect($page->instance()->getTableRecords())->pluck('name')->values()->all();
    }

    private function key(string $name): string
    {
        return collect(Livewire::test(ZonesPage::class)->instance()->getTableRecords())->search(fn (array $row) => $row['name'] === $name);
    }

    // ---- access
    public function test_an_active_bertels_user_opens_the_page_and_a_claesen_admin_does_not(): void
    {
        $this->assertTrue(ZonesPage::canAccess());
        $this->get('/bertels/magazijn-zones')->assertOk()->assertSee('Zones');

        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['admin']));
        $this->assertFalse(ZonesPage::canAccess());
        $this->get('/bertels/magazijn-zones')->assertForbidden();
    }

    public function test_a_claesen_super_admin_gets_in(): void
    {
        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['super_admin']));
        $this->assertTrue(ZonesPage::canAccess());
        $this->get('/bertels/magazijn-zones')->assertOk();
    }

    public function test_it_sits_in_the_warehouse_group_after_missing_data_and_before_the_archive(): void
    {
        $this->assertSame('Warehouse', ZonesPage::getNavigationGroup());
        $this->assertSame('Zones', ZonesPage::getNavigationLabel());
        $this->assertSame(5, ZonesPage::getNavigationSort());
        $this->assertSame(['Warehouse', 'Zones'], Livewire::test(ZonesPage::class)->instance()->getBreadcrumbs());
    }

    // ---- progress table
    public function test_it_lists_every_zone_with_type_totals_and_the_inactive_own_ones(): void
    {
        $page = Livewire::test(ZonesPage::class);

        $this->assertSame(['Bestelwagen', 'Hal 3', 'Hal 4', 'Magazijn 1'], $this->names($page));
        $rows = collect($page->instance()->getTableRecords())->keyBy('name');
        $this->assertSame(['cafca', 'own', 'own', 'cafca'], $rows->pluck('type')->values()->all());
        $this->assertSame([1, 1, 0, 2], $rows->pluck('total')->values()->all());
        $this->assertSame([true, true, false, true], $rows->pluck('active')->values()->all());
        $page->assertSee('Achter');
    }

    public function test_counted_follows_the_date_filter_and_who_works_here_and_last_count_show(): void
    {
        $this->at('2026-12-20 09:00:00');
        $this->counted('M1-A', '1', $this->office);
        $this->at('2026-12-24 09:00:00');
        $this->counted('M1-B', '1', $this->office);
        $jan = $this->officeUser(['name' => 'Jan', 'email' => 'jan@bertels.test']);
        $this->at('2026-12-24 10:00:00');
        app(Zones::class)->enter('Magazijn 1', $jan);

        $page = Livewire::test(ZonesPage::class)->assertSee('Jan')->assertSee('Lien Smet')->assertSee('100% counted');
        $rows = fn () => collect($page->instance()->getTableRecords())->keyBy('name');
        $this->assertSame(2, $rows()['Magazijn 1']['counted']);
        $this->assertSame(['Jan · last active 10:00'], $rows()['Magazijn 1']['present']);
        $this->assertSame('Lien Smet', $rows()['Magazijn 1']['last_counted_by']);
        $this->assertTrue(Carbon::parse('2026-12-24 09:00:00', 'Europe/Brussels')->eq($rows()['Magazijn 1']['last_counted_at']));

        $page->assertTableFilterExists('counted_since')->filterTable('counted_since', ['counted_since' => '2026-12-22']);
        $this->assertSame(1, $rows()['Magazijn 1']['counted']);
        $this->assertSame(2, $rows()['Magazijn 1']['total']);
    }

    /** MAG-26 S5: «Last counted» / «Last counted by» follow «Counted since»; without a date they are as before. */
    public function test_last_counted_follows_counted_since_and_is_empty_when_nothing_was_counted_since(): void
    {
        $this->at('2026-12-20 09:00:00');
        $this->counted('M1-A', '1', $this->office);
        $jan = $this->officeUser(['name' => 'Jan', 'email' => 'jan@bertels.test']);
        $this->at('2026-12-24 09:00:00');
        $this->counted('VAN-A', '1', $jan);
        $rows = fn (Testable $page) => collect($page->instance()->getTableRecords())->keyBy('name');

        $page = Livewire::test(ZonesPage::class);
        $this->assertTrue(Carbon::parse('2026-12-20 09:00:00', 'Europe/Brussels')->eq($rows($page)['Magazijn 1']['last_counted_at']), 'no date: as today');
        $this->assertSame('Lien Smet', $rows($page)['Magazijn 1']['last_counted_by']);

        $page->filterTable('counted_since', ['counted_since' => '2026-12-22']);
        $this->assertNull($rows($page)['Magazijn 1']['last_counted_at']);
        $this->assertNull($rows($page)['Magazijn 1']['last_counted_by']);
        $this->assertSame('Jan', $rows($page)['Bestelwagen']['last_counted_by']);

        $page->filterTable('counted_since', ['counted_since' => '2026-12-20']);
        $this->assertSame('Lien Smet', $rows($page)['Magazijn 1']['last_counted_by']);
    }

    public function test_several_people_work_here_newest_activity_first_and_an_expired_one_is_not_shown(): void
    {
        $jan = $this->officeUser(['name' => 'Jan', 'email' => 'jan@bertels.test']);
        app(Zones::class)->enter('Magazijn 1', $jan);
        $this->at('2026-12-24 10:07:00');
        app(Zones::class)->enter('Magazijn 1', $this->office);
        $rows = fn () => collect(Livewire::test(ZonesPage::class)->instance()->getTableRecords())->keyBy('name');

        $this->assertSame(['Lien Smet · last active 10:07', 'Jan · last active 10:00'], $rows()['Magazijn 1']['present']);
        Livewire::test(ZonesPage::class)->assertSee('Lien Smet · last active 10:07')->assertSee('Works here');

        $this->at('2026-12-24 10:15:00'); // Jan: 15 min = gone; Lien: 8 min
        $this->assertSame(['Lien Smet · last active 10:07'], $rows()['Magazijn 1']['present']);
        $this->at('2026-12-24 10:22:00');
        $this->assertNull($rows()['Magazijn 1']['present']);
    }

    public function test_the_type_filter_and_the_search_narrow_the_rows(): void
    {
        Livewire::test(ZonesPage::class)
            ->filterTable('type', 'own')
            ->tap(fn (Testable $page) => $this->assertSame(['Hal 3', 'Hal 4'], $this->names($page)))
            ->filterTable('type', 'cafca')
            ->tap(fn (Testable $page) => $this->assertSame(['Bestelwagen', 'Magazijn 1'], $this->names($page)))
            ->removeTableFilter('type')
            ->searchTable('achter')
            ->tap(fn (Testable $page) => $this->assertSame(['Hal 3'], $this->names($page)))
            ->searchTable('')
            ->tap(fn (Testable $page) => $this->assertCount(4, $page->instance()->getTableRecords()));
    }

    public function test_every_column_sorts_both_ways_and_the_empty_ones_stay_last(): void
    {
        $this->counted('M1-A', '1', $this->office);
        $this->at('2026-12-24 10:05:00');
        $this->counted('VAN-A', '1', $this->office);
        $this->at('2026-12-24 10:10:00');
        app(Zones::class)->enter('Magazijn 1', $this->office);
        $this->at('2026-12-24 10:12:00');
        $jan = $this->officeUser(['name' => 'Jan', 'email' => 'jan@bertels.test']);
        app(Zones::class)->enter('Bestelwagen', $jan);

        $sorted = fn (string $column, string $direction) => $this->names(Livewire::test(ZonesPage::class)->sortTable($column, $direction));

        $this->assertSame(['Bestelwagen', 'Hal 3', 'Hal 4', 'Magazijn 1'], $sorted('name', 'asc'));
        $this->assertSame(['Magazijn 1', 'Hal 4', 'Hal 3', 'Bestelwagen'], $sorted('name', 'desc'));
        $this->assertSame(['Hal 4', 'Bestelwagen', 'Hal 3', 'Magazijn 1'], $sorted('total', 'asc'));
        $this->assertSame(['Magazijn 1', 'Bestelwagen', 'Hal 3', 'Hal 4'], $sorted('total', 'desc'));
        $this->assertSame(['Hal 3', 'Hal 4', 'Bestelwagen', 'Magazijn 1'], $sorted('counted', 'asc'));
        $this->assertSame(['Bestelwagen', 'Magazijn 1', 'Hal 3', 'Hal 4'], $sorted('counted', 'desc'));
        // empty = nobody works there / never counted: last in BOTH directions
        // «Werkt hier» sorts by the most recent activity (Bestelwagen 10:12, Magazijn 1 10:10)
        $this->assertSame(['Magazijn 1', 'Bestelwagen', 'Hal 3', 'Hal 4'], $sorted('present', 'asc'));
        $this->assertSame(['Bestelwagen', 'Magazijn 1', 'Hal 3', 'Hal 4'], $sorted('present', 'desc'));
        $this->assertSame(['Magazijn 1', 'Bestelwagen', 'Hal 3', 'Hal 4'], $sorted('last_counted_at', 'asc'));
        $this->assertSame(['Bestelwagen', 'Magazijn 1', 'Hal 3', 'Hal 4'], $sorted('last_counted_at', 'desc'));
        $this->assertSame(['Bestelwagen', 'Magazijn 1', 'Hal 3', 'Hal 4'], $sorted('last_counted_by', 'asc'));
        $this->assertSame(['Bestelwagen', 'Magazijn 1', 'Hal 3', 'Hal 4'], $sorted('last_counted_by', 'desc'));
        $this->assertSame(['Bestelwagen', 'Magazijn 1', 'Hal 3', 'Hal 4'], $sorted('type', 'asc'));
        $this->assertSame(['Hal 3', 'Hal 4', 'Bestelwagen', 'Magazijn 1'], $sorted('type', 'desc'));
        $this->assertSame(['Bestelwagen', 'Hal 3', 'Magazijn 1', 'Hal 4'], $sorted('active', 'desc'));
        $this->assertSame(['Hal 4', 'Bestelwagen', 'Hal 3', 'Magazijn 1'], $sorted('active', 'asc'));
    }

    public function test_the_default_sort_is_the_name_and_the_footer_says_so(): void
    {
        $page = Livewire::test(ZonesPage::class);

        $this->assertSame('name', $page->instance()->getTableSortColumn());
        $this->assertSame('asc', $page->instance()->getTableSortDirection());
        $page->assertSee('Sorted by Name, ascending')->sortTable('total', 'desc')->assertSee('Sorted by Products, descending');
    }

    public function test_the_table_follows_the_bertels_pattern(): void
    {
        $table = Livewire::test(ZonesPage::class)->instance()->getTable();

        $this->assertStringContainsString('bertels-table-zones', $table->getExtraAttributeBag()->get('class'));
        $this->assertSame('Search in this table', $table->getSearchPlaceholder());
        $this->assertSame([], $table->getGroups());
    }

    // ---- own zones CRUD
    public function test_the_office_creates_an_own_zone(): void
    {
        Livewire::test(ZonesPage::class)
            ->callAction('create_zone', ['name' => '  Hal 5  ', 'description' => ' Buiten ', 'is_active' => true])
            ->assertHasNoActionErrors()
            ->assertNotified('Zone created');

        $zone = Zone::where('name', 'Hal 5')->sole();
        $this->assertSame('Buiten', $zone->description);
        $this->assertTrue($zone->is_active);
        $this->assertContains('Hal 5', $this->names(Livewire::test(ZonesPage::class)));
    }

    public function test_a_name_that_exists_or_is_a_cafca_warehouse_is_refused_whatever_the_case(): void
    {
        foreach (['hal 3', 'HAL 4', 'magazijn 1', '   ', str_repeat('a', 101)] as $name) {
            Livewire::test(ZonesPage::class)->callAction('create_zone', ['name' => $name])->assertHasActionErrors(['name']);
        }

        $this->assertSame(['Hal 3', 'Hal 4'], Zone::orderBy('name')->pluck('name')->all());
        $this->assertSame('There is already a zone with this name.', app(Zones::class)->nameError('hal 3'));
        $this->assertSame('This is the name of a CAFCA warehouse: that zone already exists.', app(Zones::class)->nameError('Magazijn 1'));
    }

    public function test_the_office_edits_an_own_zone_and_a_renamed_zone_keeps_its_presences(): void
    {
        app(Zones::class)->enter('Hal 3', $this->office);
        $key = $this->key('Hal 3');

        Livewire::test(ZonesPage::class)
            ->callTableAction('edit_zone', $key, ['name' => 'Hal 3 buiten', 'description' => '', 'is_active' => false])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Zone saved');

        $zone = Zone::where('name', 'Hal 3 buiten')->sole();
        $this->assertNull($zone->description);
        $this->assertFalse($zone->is_active);
        $this->assertSame(['Hal 3 buiten'], ZonePresence::pluck('zone_name')->all());
    }

    public function test_saving_a_zone_with_its_own_name_is_not_a_duplicate_but_taking_another_ones_is(): void
    {
        $key = $this->key('Hal 3');
        $page = Livewire::test(ZonesPage::class);

        $page->callTableAction('edit_zone', $key, ['name' => 'HAL 3', 'description' => 'x', 'is_active' => true])->assertHasNoTableActionErrors();
        $page->callTableAction('edit_zone', $key, ['name' => 'hal 4', 'description' => 'x', 'is_active' => true])->assertHasTableActionErrors(['name']);
        $this->assertSame('HAL 3', Zone::whereKey(Zone::where('description', 'x')->value('id'))->value('name'));
    }

    public function test_the_office_deletes_an_own_zone_with_its_presences(): void
    {
        app(Zones::class)->enter('Hal 3', $this->office);
        $key = $this->key('Hal 3');

        Livewire::test(ZonesPage::class)->callTableAction('delete_zone', $key)->assertNotified('Zone deleted');

        $this->assertNull(Zone::where('name', 'Hal 3')->first());
        $this->assertSame(0, ZonePresence::count());
        $this->assertSame(['Bestelwagen', 'Hal 4', 'Magazijn 1'], $this->names(Livewire::test(ZonesPage::class)));
    }

    public function test_a_cafca_zone_cannot_be_edited_or_deleted(): void
    {
        $key = $this->key('Magazijn 1');
        $page = Livewire::test(ZonesPage::class);

        $page->assertTableActionHidden('edit_zone', $key)->assertTableActionHidden('delete_zone', $key);
        $page->assertTableActionVisible('edit_zone', $this->key('Hal 3'))->assertTableActionVisible('delete_zone', $this->key('Hal 3'));
        $this->assertSame(2, Zone::count());
    }

    public function test_the_row_actions_are_icons_with_a_tooltip(): void
    {
        $table = Livewire::test(ZonesPage::class)->instance()->getTable();

        foreach (['edit_zone' => 'Edit zone', 'delete_zone' => 'Delete zone'] as $name => $label) {
            $action = collect($table->getRecordActions())->first(fn ($action) => $action->getName() === $name);
            $this->assertTrue($action->isIconButton());
            $this->assertSame($label, $action->getTooltip());
        }
    }

    public function test_the_texts_exist_in_the_four_languages(): void
    {
        $keys = ['navigation_label', 'title', 'description', 'name_taken', 'name_is_cafca', 'progress', 'fields.name', 'fields.total', 'fields.counted', 'fields.present', 'present_item', 'fields.last_counted_at', 'types.own', 'actions.create', 'notifications.deleted_title', 'modal.delete_description'];

        foreach (['en', 'nl', 'fr', 'de'] as $locale) {
            foreach ($keys as $key) {
                $this->assertNotSame("magazijn.zones.$key", __("magazijn.zones.$key", [], $locale), "$locale lacks magazijn.zones.$key");
            }
        }
    }

    public function test_the_panel_never_writes_to_cafca(): void
    {
        $before = $this->snapshot();
        $page = Livewire::test(ZonesPage::class);
        $page->callAction('create_zone', ['name' => 'Hal 9']);
        $page->callTableAction('delete_zone', $this->key('Hal 9'));

        $this->assertSame($before, $this->snapshot());
    }
}

<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;
use Livewire\Features\SupportTesting\Testable;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceRequestStatus;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ListComplexes;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\ComplexSportsFacilityService;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-908 (022 part C, PR6): the Sites list. The site name with its client underneath, city, location state,
 * equipment, open requests and the «Sports site» switch; every count comes from the list query itself, so the
 * number of queries does not depend on the number of rows. S14 (8): the delete actions and the trashed filter
 * are gone from this page (the API `DELETE /complexes/{id}` is not touched).
 */
class ComplexSitesListFilamentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        config(['core.panel_mfa_enforced' => false]);

        foreach (['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (['super_admin', 'admin'] as $role) {
            Role::findOrCreate($role, 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update']);
        }

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function list(): Testable
    {
        return Livewire::test(ListComplexes::class);
    }

    private function client(string $name): FoClient
    {
        return FoClient::factory()->create(['name' => $name]);
    }

    /**
     * One field, one pole (owned by the complex, also reached through the field), one electrical board linked
     * to the complex directly AND through the field (it must count once), and one luminaire on the pole.
     *
     * @return array{terrain: Terrain, structure: Structure, luminaire: Luminaire, board: ElectricalBoard}
     */
    private function equipment(Complex $complex): array
    {
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $structure = Structure::factory()->create(['complex_id' => $complex->id]);
        $structure->terrains()->attach($terrain);
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structure);
        $luminaire = Luminaire::factory()->create(['luminaire_frame_id' => $frame->id]);
        $board = ElectricalBoard::factory()->create();
        $complex->electricalBoards()->attach($board);
        $board->terrains()->attach($terrain);

        return compact('terrain', 'structure', 'luminaire', 'board');
    }

    private function request(Luminaire $luminaire, MaintenanceRequestStatus $status = MaintenanceRequestStatus::RECEIVED): FoMaintenanceRequest
    {
        return FoMaintenanceRequest::query()->create([
            'client_id' => FoClient::factory()->create()->id,
            'reported_by_user_id' => $this->admin->id,
            'maintainable_type' => $luminaire::class,
            'maintainable_id' => $luminaire->id,
            'status' => $status,
            'category' => 'lamp_out',
            'impact' => 'partial',
            'description' => 'CLA-908',
        ]);
    }

    /** The record of the list as the page loaded it (with the counts of the list query). */
    private function row(Testable $component, Complex $complex): Complex
    {
        return $component->instance()->getTableRecords()->firstWhere('id', $complex->id);
    }

    // ---------------------------------------------------------------- columns

    public function test_the_name_column_shows_the_client_underneath(): void
    {
        $complex = Complex::factory()->create(['name' => 'Terreinen', 'client_id' => $this->client('Bocholt VV')->id]);
        $withoutClient = Complex::factory()->create(['name' => 'Orphan site', 'client_id' => null]);

        $this->list()
            ->assertSuccessful()
            ->assertTableColumnStateSet('name', 'Terreinen', $complex)
            ->assertTableColumnHasDescription('name', 'Bocholt VV', $complex, 'below')
            ->assertTableColumnHasDescription('name', null, $withoutClient, 'below')
            ->assertSeeInOrder(['Terreinen', 'Bocholt VV']);

        // The name is the first column of the list.
        $columns = array_keys($this->list()->instance()->getTable()->getColumns());
        $this->assertSame('name', $columns[0]);
    }

    public function test_the_list_has_the_columns_of_the_design(): void
    {
        $complex = Complex::factory()->create();

        $this->list()
            ->assertTableColumnExists('name')
            ->assertTableColumnExists('city')
            ->assertTableColumnExists('location_state')
            ->assertTableColumnExists('equipment')
            ->assertTableColumnExists('open_requests_count')
            ->assertTableColumnExists('is_sports_facility')
            ->assertTableActionExists('view', null, $complex);
    }

    public function test_location_state_is_confirmed_approximate_or_to_locate(): void
    {
        $confirmed = Complex::factory()->create(['lat' => 51.1, 'lng' => 5.1, 'location_confirmed_at' => now()]);
        $approximate = Complex::factory()->create(['lat' => 51.2, 'lng' => 5.2, 'location_confirmed_at' => null]);
        $noCoordinates = Complex::factory()->create(['lat' => null, 'lng' => null, 'location_confirmed_at' => null]);
        $noLng = Complex::factory()->create(['lat' => 51.3, 'lng' => null, 'location_confirmed_at' => null]);
        // A confirmation date without a point to show is still «To locate».
        $confirmedWithoutPoint = Complex::factory()->create(['lat' => null, 'lng' => null, 'location_confirmed_at' => now()]);

        $this->list()
            ->assertTableColumnStateSet('location_state', 'confirmed', $confirmed)
            ->assertTableColumnStateSet('location_state', 'approximate', $approximate)
            ->assertTableColumnStateSet('location_state', 'to_locate', $noCoordinates)
            ->assertTableColumnStateSet('location_state', 'to_locate', $noLng)
            ->assertTableColumnStateSet('location_state', 'to_locate', $confirmedWithoutPoint)
            ->assertSee('Confirmed')
            ->assertSee(__('fieldops::resource.complexes.location_state.approximate'))
            ->assertSee('To locate');
    }

    public function test_location_state_shows_an_icon_and_text_for_each_state(): void
    {
        $component = $this->list();
        $column = $component->instance()->getTable()->getColumn('location_state');

        foreach ([
            'confirmed' => 'Confirmed',
            'approximate' => __('fieldops::resource.complexes.location_state.approximate'),
            'to_locate' => 'To locate',
        ] as $state => $text) {
            $this->assertSame($text, $column->formatState($state), "text of {$state}");
            $this->assertNotEmpty($column->getIcon($state), "icon of {$state}");
        }
        $this->assertCount(3, array_unique(array_map(fn (string $state) => $column->getIcon($state), ['confirmed', 'approximate', 'to_locate'])));
    }

    public function test_the_counts_are_right_and_come_with_the_list_query(): void
    {
        $complex = Complex::factory()->create();
        ['terrain' => $terrain, 'luminaire' => $luminaire] = $this->equipment($complex);
        // Archived field and deleted pole do not count; a legacy pole (no complex of its own) does, through the field.
        Terrain::factory()->create(['complex_id' => $complex->id, 'archived_at' => now()]);
        $deletedPole = Structure::factory()->create(['complex_id' => $complex->id]);
        $deletedPole->delete();
        $legacyPole = Structure::factory()->create(['complex_id' => null]);
        $legacyPole->terrains()->attach($terrain);
        // A second board, only reachable through the pole.
        $second = ElectricalBoard::factory()->create();
        $second->structures()->attach(Structure::query()->where('complex_id', $complex->id)->first());

        $this->request($luminaire);
        $this->request($luminaire, MaintenanceRequestStatus::RECEIVED);
        $this->request($luminaire, MaintenanceRequestStatus::CLOSED);
        $this->request($luminaire, MaintenanceRequestStatus::REJECTED);

        $empty = Complex::factory()->create();

        $component = $this->list();
        $row = $this->row($component, $complex);
        $this->assertSame(1, (int) $row->fields_count);
        $this->assertSame(2, (int) $row->poles_count);
        $this->assertSame(2, (int) $row->boards_count);
        $this->assertSame(2, (int) $row->open_requests_count);

        $emptyRow = $this->row($component, $empty);
        foreach (['fields_count', 'poles_count', 'boards_count', 'open_requests_count'] as $count) {
            $this->assertSame(0, (int) $emptyRow->{$count}, "{$count} of an empty site");
        }

        $component
            ->assertTableColumnStateSet('open_requests_count', 2, $complex)
            ->assertTableColumnStateSet('open_requests_count', 0, $empty)
            ->assertSee('1 Field')
            ->assertSee('2 Poles')
            ->assertSee('2 Electrical boards')
            ->assertSee('Nothing recorded yet');
    }

    public function test_open_request_counts_are_reusable_without_a_row_per_query(): void
    {
        $complex = Complex::factory()->create();
        ['luminaire' => $luminaire] = $this->equipment($complex);
        $this->request($luminaire);
        $other = Complex::factory()->create();

        $maps = app(\Modules\FieldOps\Services\ComplexMapService::class);

        // Restricted to some complexes: the existing method keeps answering the same.
        $this->assertSame(1, (int) $maps->openRequestCountsForComplexes([$complex->id, $other->id])[$complex->id]);
        // The grouped query on its own (no ids = every complex), ready to be joined to a list.
        $rows = $maps->openRequestCountsQuery()->get()->pluck('c', 'complex_id');
        $this->assertSame(1, (int) $rows[$complex->id]);
        $this->assertFalse($rows->has($other->id));
    }

    public function test_the_number_of_queries_does_not_depend_on_the_number_of_rows(): void
    {
        $clients = collect(range(1, 5))->map(fn (int $i) => $this->client("Client {$i}"));
        $build = function (int $count) use ($clients): void {
            foreach (range(1, $count) as $i) {
                $complex = Complex::factory()->create(['client_id' => $clients[$i % 5]->id]);
                $equipment = $this->equipment($complex);
                $this->request($equipment['luminaire']);
            }
        };

        $queries = function (): int {
            DB::flushQueryLog();
            $this->list()->assertSuccessful();

            return count(DB::getQueryLog());
        };

        DB::enableQueryLog();
        $build(10);
        $queries(); // warm-up: permission and config caches
        $ten = $queries();

        $build(40);
        $this->assertSame(50, Complex::query()->count());
        $fifty = $queries();

        $this->assertGreaterThan(0, $ten);
        $this->assertSame($ten, $fifty, 'the list must not run a query per row');
    }

    public function test_the_list_shows_25_sites_per_page(): void
    {
        Complex::factory()->count(30)->create();

        $component = $this->list();

        $this->assertSame(25, $component->instance()->getTableRecords()->count());
        $this->assertSame(30, $component->instance()->getTableRecords()->total());
        $this->assertSame(25, $component->instance()->getTableRecordsPerPage());
        $component->call('gotoPage', 2);
        $this->assertSame(5, $component->instance()->getTableRecords()->count());
    }

    public function test_on_mobile_the_client_and_the_location_stay_in_the_row(): void
    {
        $component = $this->list();
        $table = $component->instance()->getTable();

        $this->assertTrue($table->isStackedOnMobile());
        foreach (['name', 'location_state'] as $name) {
            $column = $table->getColumn($name);
            $this->assertNull($column->getHiddenFrom(), "{$name} must not be hidden on mobile");
            $this->assertNull($column->getVisibleFrom(), "{$name} must not wait for a wider screen");
            $this->assertFalse($column->isToggledHiddenByDefault(), "{$name} is shown by default");
        }
    }

    // ---------------------------------------------------------------- search

    public function test_search_finds_sites_by_name_client_and_city(): void
    {
        $byName = Complex::factory()->create(['name' => 'Zonnepark Arena', 'city' => 'Gent', 'client_id' => $this->client('Alpha')->id]);
        $byClient = Complex::factory()->create(['name' => 'Terreinen', 'city' => 'Gent', 'client_id' => $this->client('Bocholt VV')->id]);
        $byCity = Complex::factory()->create(['name' => 'Sporthal', 'city' => 'Bocholt', 'client_id' => $this->client('Gamma')->id]);
        $none = Complex::factory()->create(['name' => 'Other', 'city' => 'Hasselt', 'client_id' => $this->client('Delta')->id]);

        $this->list()
            ->searchTable('Zonnepark')
            ->assertCanSeeTableRecords([$byName])
            ->assertCanNotSeeTableRecords([$byClient, $byCity, $none]);

        // «Bocholt» is the client of one site and the city of another.
        $this->list()
            ->searchTable('Bocholt')
            ->assertCanSeeTableRecords([$byClient, $byCity])
            ->assertCanNotSeeTableRecords([$byName, $none]);

        $this->list()
            ->searchTable('Gent')
            ->assertCanSeeTableRecords([$byName, $byClient])
            ->assertCanNotSeeTableRecords([$byCity, $none]);
    }

    // ---------------------------------------------------------------- filters

    public function test_filter_by_client(): void
    {
        $alpha = $this->client('Alpha');
        $a = Complex::factory()->create(['client_id' => $alpha->id]);
        $b = Complex::factory()->create(['client_id' => $this->client('Beta')->id]);

        $this->list()
            ->assertTableFilterExists('client_id')
            ->assertCanSeeTableRecords([$a, $b])
            ->filterTable('client_id', $alpha->id)
            ->assertCanSeeTableRecords([$a])
            ->assertCanNotSeeTableRecords([$b]);
    }

    public function test_filter_with_or_without_equipment(): void
    {
        $with = Complex::factory()->create();
        $this->equipment($with);
        $onlyBoard = Complex::factory()->create();
        $onlyBoard->electricalBoards()->attach(ElectricalBoard::factory()->create());
        $without = Complex::factory()->create();
        // An archived field is not equipment.
        Terrain::factory()->create(['complex_id' => $without->id, 'archived_at' => now()]);

        $this->list()
            ->assertTableFilterExists('equipment')
            ->filterTable('equipment', true)
            ->assertCanSeeTableRecords([$with, $onlyBoard])
            ->assertCanNotSeeTableRecords([$without]);

        $this->list()
            ->filterTable('equipment', false)
            ->assertCanSeeTableRecords([$without])
            ->assertCanNotSeeTableRecords([$with, $onlyBoard]);

        $this->list()
            ->assertCanSeeTableRecords([$with, $onlyBoard, $without]);
    }

    public function test_filter_with_open_requests(): void
    {
        $open = Complex::factory()->create();
        ['luminaire' => $luminaire] = $this->equipment($open);
        $this->request($luminaire);
        $closed = Complex::factory()->create();
        ['luminaire' => $closedLuminaire] = $this->equipment($closed);
        $this->request($closedLuminaire, MaintenanceRequestStatus::CLOSED);
        $none = Complex::factory()->create();

        $this->list()
            ->assertTableFilterExists('open_requests')
            ->filterTable('open_requests', true)
            ->assertCanSeeTableRecords([$open])
            ->assertCanNotSeeTableRecords([$closed, $none]);

        $this->list()
            ->filterTable('open_requests', false)
            ->assertCanSeeTableRecords([$closed, $none])
            ->assertCanNotSeeTableRecords([$open]);
    }

    public function test_filters_combine_with_search(): void
    {
        $client = $this->client('Alpha');
        $match = Complex::factory()->create(['client_id' => $client->id, 'city' => 'Gent']);
        $this->equipment($match);
        $noEquipment = Complex::factory()->create(['client_id' => $client->id, 'city' => 'Gent']);
        $otherCity = Complex::factory()->create(['client_id' => $client->id, 'city' => 'Hasselt']);
        $this->equipment($otherCity);

        $this->list()
            ->searchTable('Gent')
            ->filterTable('equipment', true)
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$noEquipment, $otherCity]);
    }

    // ---------------------------------------------------------------- S14 (8): no delete

    public function test_the_page_has_no_delete_action_and_no_trashed_filter(): void
    {
        $complex = Complex::factory()->create();

        $component = $this->list();
        $table = $component->instance()->getTable();

        $component
            ->assertTableBulkActionDoesNotExist('delete')
            ->assertTableActionDoesNotExist('delete', null, $complex);

        $this->assertArrayNotHasKey('trashed', $table->getFilters());
        $this->assertArrayNotHasKey('delete', $table->getFlatBulkActions());
        $this->assertArrayNotHasKey('forceDelete', $table->getFlatBulkActions());
        $this->assertArrayNotHasKey('delete', $table->getFlatActions());
    }

    public function test_a_site_deleted_before_stays_as_it_is(): void
    {
        $deleted = Complex::factory()->create();
        $deleted->delete();

        $this->list()->assertSuccessful();
        $this->assertNotNull(Complex::withTrashed()->find($deleted->id)->deleted_at);
    }

    // ---------------------------------------------------------------- existing behaviour

    public function test_the_sports_site_column_filter_and_bulk_actions_still_work(): void
    {
        $sports = Complex::factory()->create();
        $hidden = Complex::factory()->create();
        app(ComplexSportsFacilityService::class)->setForComplexes([$hidden->id], false, $this->admin);

        $this->list()
            ->assertTableColumnStateSet('is_sports_facility', true, $sports)
            ->assertTableColumnStateSet('is_sports_facility', false, $hidden)
            ->assertTableActionExists('toggleSportsSite', null, $sports)
            ->filterTable('is_sports_facility', false)
            ->assertCanSeeTableRecords([$hidden])
            ->assertCanNotSeeTableRecords([$sports]);

        $this->list()
            ->callTableBulkAction('hideInLightAtlas', [$sports]);
        $this->assertFalse($sports->fresh()->is_sports_facility);

        $this->list()
            ->callTableBulkAction('showInLightAtlas', [$sports, $hidden]);
        $this->assertTrue($sports->fresh()->is_sports_facility);
        $this->assertTrue($hidden->fresh()->is_sports_facility);

        $this->list()->callTableAction('toggleSportsSite', $sports);
        $this->assertFalse($sports->fresh()->is_sports_facility);
    }

    public function test_the_list_keeps_its_view_and_edit_actions(): void
    {
        $complex = Complex::factory()->create();

        $this->list()
            ->assertTableActionExists('view')
            ->assertTableActionExists('edit')
            ->assertCanSeeTableRecords([$complex]);

        $this->get('/complexes')->assertOk();
    }

    // ---------------------------------------------------------------- texts

    public function test_every_new_text_exists_in_en_nl_fr_and_de(): void
    {
        $keys = [
            'fields.location',
            'fields.equipment',
            'fields.open_requests',
            'location_state.confirmed',
            'location_state.approximate',
            'location_state.to_locate',
            'equipment.fields',
            'equipment.poles',
            'equipment.electrical_boards',
            'equipment.none',
            'filters.client',
            'filters.equipment.label',
            'filters.equipment.with',
            'filters.equipment.without',
            'filters.open_requests.label',
            'filters.open_requests.with',
            'filters.open_requests.without',
            'actions.open',
            'search_placeholder',
        ];

        foreach ($keys as $key) {
            $full = "fieldops::resource.complexes.{$key}";
            foreach (['en', 'nl', 'fr', 'de'] as $locale) {
                $this->assertTrue(Lang::has($full, $locale, false), "{$full} is missing in {$locale}");
                $this->assertNotSame($full, trans($full, [], $locale));
            }
        }

        // Part A words.
        $this->assertSame('Approximate location', trans('fieldops::resource.complexes.location_state.approximate', [], 'en'));
        $this->assertSame('To locate', trans('fieldops::resource.complexes.location_state.to_locate', [], 'en'));
        $this->assertSame('Te lokaliseren', trans('fieldops::resource.complexes.location_state.to_locate', [], 'nl'));
        $this->assertSame('À localiser', trans('fieldops::resource.complexes.location_state.to_locate', [], 'fr'));
        $this->assertSame('Zu verorten', trans('fieldops::resource.complexes.location_state.to_locate', [], 'de'));
        $this->assertSame('Geschatte locatie', trans('fieldops::resource.complexes.location_state.approximate', [], 'nl'));
        $this->assertSame('Position approximative', trans('fieldops::resource.complexes.location_state.approximate', [], 'fr'));
        $this->assertSame('Ungefähre Position', trans('fieldops::resource.complexes.location_state.approximate', [], 'de'));
    }
}

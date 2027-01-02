<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceRequestStatus;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\EditComplex;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ListComplexes;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ViewComplex;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-907 (019 phase 1, PR2): the «Sports site» switch of the complexes page. Hiding a site only flips
 * `fo_complexes.is_sports_facility` (through ComplexSportsFacilityService); nothing is deleted and showing it
 * again brings it back unchanged. Only admin and super_admin reach the page (S14 (4)).
 */
class ComplexSportsSiteFilamentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        config(['core.panel_mfa_enforced' => false]);

        // The policy of the record pages needs the FieldOps permissions; technicians and project managers hold
        // them too (they work in the field app), so only the resource gate keeps them out of this page.
        foreach (['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (['super_admin', 'admin', 'technician', 'project_manager'] as $role) {
            Role::findOrCreate($role, 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update']);
        }

        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function list(): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::test(ListComplexes::class);
    }

    /** @return array{terrain: Terrain, structure: Structure, luminaire: Luminaire, board: ElectricalBoard} */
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

        return compact('terrain', 'structure', 'luminaire', 'board');
    }

    /** Whether the toggle opens its confirmation dialog for this site (true), or just does it (false). */
    private function opensDialog(\Livewire\Features\SupportTesting\Testable $component, Complex $record): bool
    {
        return $component->instance()->getTable()->getAction('toggleSportsSite')->record($record)->shouldOpenModal();
    }

    private function openWorkOrder(Luminaire $luminaire): FoMaintenanceWorkOrder
    {
        $type = FoMaintenanceType::query()->where('code', 'preventive')->first()
            ?? FoMaintenanceType::factory()->preventive()->create();

        return FoMaintenanceWorkOrder::factory()->create([
            'fo_maintenance_type_id' => $type->id,
            'maintainable_id' => $luminaire->id,
            'maintainable_type' => $luminaire::class,
            'status' => MaintenanceWorkOrderStatus::PLANNED,
        ]);
    }

    private function openRequest(Luminaire $luminaire): FoMaintenanceRequest
    {
        return FoMaintenanceRequest::query()->create([
            'client_id' => FoClient::factory()->create()->id,
            'reported_by_user_id' => $this->admin->id,
            'maintainable_type' => $luminaire::class,
            'maintainable_id' => $luminaire->id,
            'status' => MaintenanceRequestStatus::RECEIVED,
            'category' => 'lamp_out',
            'impact' => 'partial',
            'description' => 'CLA-907',
        ]);
    }

    // ---------------------------------------------------------------- the toggle

    public function test_the_list_has_a_sports_site_column_showing_each_state(): void
    {
        $sports = Complex::factory()->create();
        $hidden = Complex::factory()->create();
        app(\Modules\FieldOps\Services\ComplexSportsFacilityService::class)->setForComplexes([$hidden->id], false, $this->admin);

        $this->list()
            ->assertSuccessful()
            ->assertTableColumnExists('is_sports_facility')
            ->assertTableColumnStateSet('is_sports_facility', true, $sports)
            ->assertTableColumnStateSet('is_sports_facility', false, $hidden)
            ->assertSee('Sports site');
    }

    public function test_toggle_hides_an_empty_site_at_once_and_saves_who_and_when(): void
    {
        $complex = Complex::factory()->create();
        $version = $complex->version;
        $this->travelTo(now()->startOfSecond());

        // No equipment, no open requests, no open work orders: no dialog, mounting the action already does it.
        $component = $this->list()->mountTableAction('toggleSportsSite', $complex);
        $this->assertFalse($this->opensDialog($component, $complex));

        $complex->refresh();
        $this->assertFalse($complex->is_sports_facility);
        $this->assertSame($this->admin->id, $complex->sports_facility_decided_by_user_id);
        $this->assertTrue($complex->sports_facility_decided_at->equalTo(now()));
        $this->assertSame($version, $complex->version, 'Hiding must not bump the version: offline changes stay valid.');
    }

    public function test_toggle_on_a_hidden_site_shows_it_again_and_records_the_new_decision(): void
    {
        $complex = Complex::factory()->create();
        $service = app(\Modules\FieldOps\Services\ComplexSportsFacilityService::class);
        $service->setForComplexes([$complex->id], false, $this->userWithRole('super_admin'));

        $this->list()->callTableAction('toggleSportsSite', $complex)->assertHasNoTableActionErrors();

        $complex->refresh();
        $this->assertTrue($complex->is_sports_facility);
        $this->assertSame($this->admin->id, $complex->sports_facility_decided_by_user_id);
        $this->assertNotNull($complex->sports_facility_decided_at);
    }

    public function test_hiding_a_site_with_equipment_asks_first_and_shows_the_counts(): void
    {
        $complex = Complex::factory()->create();
        $this->equipment($complex);

        $component = $this->list()->mountTableAction('toggleSportsSite', $complex);

        // Mounted, not yet done.
        $this->assertTrue($complex->fresh()->is_sports_facility);
        $this->assertTrue($this->opensDialog($component, $complex));
        $component
            ->assertMountedActionModalSee(['Hide in LightAtlas?', '1 field', '1 pole', '1 electrical board', 'Nothing is deleted'])
            ->assertMountedActionModalDontSee(['open request', 'open work order']);

        $component->callMountedTableAction()->assertHasNoTableActionErrors();

        $this->assertFalse($complex->fresh()->is_sports_facility);
    }

    public function test_the_warning_counts_open_requests_and_open_work_orders(): void
    {
        $complex = Complex::factory()->create();
        $e = $this->equipment($complex);
        $this->openRequest($e['luminaire']);
        $this->openWorkOrder($e['luminaire']);
        $this->openWorkOrder($e['luminaire']);

        $this->list()
            ->mountTableAction('toggleSportsSite', $complex)
            ->assertMountedActionModalSee(['1 open request', '2 open work orders']);

        $this->assertTrue($complex->fresh()->is_sports_facility);
    }

    public function test_cancelled_and_closed_things_are_not_a_reason_to_warn(): void
    {
        $complex = Complex::factory()->create();

        // A complex whose only trace is an archived terrain holds nothing that is live.
        Terrain::factory()->create(['complex_id' => $complex->id, 'archived_at' => now()]);

        $component = $this->list()->mountTableAction('toggleSportsSite', $complex);

        $this->assertFalse($this->opensDialog($component, $complex));
        $this->assertFalse($complex->fresh()->is_sports_facility);
    }

    public function test_showing_a_site_again_never_asks_and_returns_it_unchanged(): void
    {
        $complex = Complex::factory()->create(['lat' => 51.1, 'lng' => 5.2, 'zoom' => 17, 'location_confirmed_at' => now()->subDay()]);
        $e = $this->equipment($complex);
        $this->openRequest($e['luminaire']);
        $before = $complex->fresh();

        $this->list()->mountTableAction('toggleSportsSite', $complex)->callMountedTableAction();
        $this->assertFalse($complex->fresh()->is_sports_facility);

        // The dialog is only for hiding.
        $hidden = $complex->fresh();
        $component = $this->list()->mountTableAction('toggleSportsSite', $complex);
        $this->assertFalse($this->opensDialog($component, $hidden));

        $after = $complex->fresh();
        $this->assertTrue($after->is_sports_facility);
        foreach (['name', 'client_id', 'street', 'city', 'zipcode', 'lat', 'lng', 'zoom', 'version', 'location_confirmed_at'] as $attribute) {
            $this->assertEquals($before->{$attribute}, $after->{$attribute}, "{$attribute} must come back unchanged");
        }
        $this->assertSame(1, Terrain::query()->where('complex_id', $complex->id)->count());
        $this->assertSame(1, Structure::query()->where('complex_id', $complex->id)->count());
        $this->assertSame(1, $complex->electricalBoards()->count());
        $this->assertSame(1, FoMaintenanceRequest::query()->count());
        $this->assertNull($after->deleted_at);
    }

    public function test_a_deleted_site_cannot_be_hidden_or_shown(): void
    {
        $complex = Complex::factory()->create();
        $complex->delete();

        // CLA-908 (S14 (8)): the trashed filter is gone; a site deleted before stays in the list, unchanged.
        $this->list()
            ->assertCanSeeTableRecords([$complex])
            ->assertTableActionHidden('toggleSportsSite', $complex);
    }

    // ---------------------------------------------------------------- filter

    public function test_filter_shows_sports_sites_hidden_sites_or_all(): void
    {
        $sports = Complex::factory()->create();
        $hidden = Complex::factory()->create();
        app(\Modules\FieldOps\Services\ComplexSportsFacilityService::class)->setForComplexes([$hidden->id], false, $this->admin);

        // "All" includes the hidden ones (S14 (7)) and is the default.
        $this->list()
            ->assertCanSeeTableRecords([$sports, $hidden])
            ->filterTable('is_sports_facility', true)
            ->assertCanSeeTableRecords([$sports])
            ->assertCanNotSeeTableRecords([$hidden])
            ->filterTable('is_sports_facility', false)
            ->assertCanSeeTableRecords([$hidden])
            ->assertCanNotSeeTableRecords([$sports])
            ->removeTableFilter('is_sports_facility')
            ->assertCanSeeTableRecords([$sports, $hidden]);
    }

    // ---------------------------------------------------------------- bulk

    public function test_bulk_hide_and_show_save_who_and_when_for_every_selected_site(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();
        $untouched = Complex::factory()->create();

        $this->list()
            ->callTableBulkAction('hideInLightAtlas', [$a, $b])
            ->assertHasNoTableBulkActionErrors();

        foreach ([$a, $b] as $complex) {
            $complex->refresh();
            $this->assertFalse($complex->is_sports_facility);
            $this->assertSame($this->admin->id, $complex->sports_facility_decided_by_user_id);
            $this->assertNotNull($complex->sports_facility_decided_at);
        }
        $this->assertTrue($untouched->fresh()->is_sports_facility);
        $this->assertNull($untouched->fresh()->sports_facility_decided_at);

        $this->list()
            ->callTableBulkAction('showInLightAtlas', [$a, $b])
            ->assertHasNoTableBulkActionErrors();

        $this->assertTrue($a->fresh()->is_sports_facility);
        $this->assertTrue($b->fresh()->is_sports_facility);
        $this->assertSame(0, Complex::query()->where('is_sports_facility', false)->count());
    }

    public function test_bulk_hide_warns_with_the_sum_over_the_selected_sites(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();
        $empty = Complex::factory()->create();
        $ea = $this->equipment($a);
        $this->equipment($b);
        $this->openRequest($ea['luminaire']);

        $component = $this->list()->mountTableBulkAction('hideInLightAtlas', [$a, $b, $empty]);

        $component
            ->assertMountedActionModalSee(['3 sites', '2 fields', '2 poles', '2 electrical boards', '1 open request', 'Nothing is deleted'])
            ->assertMountedActionModalDontSee('open work order');

        // Mounting alone changed nothing.
        $this->assertSame(3, Complex::query()->where('is_sports_facility', true)->count());

        $component->callMountedTableBulkAction()->assertHasNoTableBulkActionErrors();
        $this->assertSame(0, Complex::query()->where('is_sports_facility', true)->count());
    }

    public function test_bulk_hide_of_empty_sites_has_no_warning_text(): void
    {
        $a = Complex::factory()->create();
        $b = Complex::factory()->create();

        $this->list()
            ->mountTableBulkAction('hideInLightAtlas', [$a, $b])
            ->assertMountedActionModalSee('2 sites will no longer show in LightAtlas')
            ->assertMountedActionModalDontSee('Nothing is deleted');
    }

    public function test_bulk_actions_leave_deleted_sites_alone(): void
    {
        $live = Complex::factory()->create();
        $deleted = Complex::factory()->create();
        $deleted->delete();

        $this->list()
            ->callTableBulkAction('hideInLightAtlas', [$live, $deleted]);

        $this->assertFalse($live->fresh()->is_sports_facility);
        $this->assertTrue(Complex::withTrashed()->find($deleted->id)->is_sports_facility);
    }

    // ---------------------------------------------------------------- record pages

    public function test_view_page_has_the_same_action_with_the_same_dialog(): void
    {
        $complex = Complex::factory()->create();
        $this->equipment($complex);

        $component = Livewire::test(ViewComplex::class, ['record' => $complex->getRouteKey()])
            ->mountAction('toggleSportsSite')
            ->assertMountedActionModalSee(['1 field', 'Nothing is deleted']);

        $this->assertTrue($complex->fresh()->is_sports_facility);

        $component->callMountedAction()->assertHasNoActionErrors();

        $this->assertFalse($complex->fresh()->is_sports_facility);
        $this->assertSame($this->admin->id, $complex->fresh()->sports_facility_decided_by_user_id);
        $component->assertSee('Hidden in LightAtlas');
    }

    public function test_edit_page_can_hide_and_show_without_touching_the_form(): void
    {
        $complex = Complex::factory()->create(['name' => 'Sporthal Alken']);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->callAction('toggleSportsSite')
            ->assertHasNoActionErrors();
        $this->assertFalse($complex->fresh()->is_sports_facility);

        Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])
            ->callAction('toggleSportsSite')
            ->assertHasNoActionErrors();
        $this->assertTrue($complex->fresh()->is_sports_facility);
        $this->assertSame('Sporthal Alken', $complex->fresh()->name);
    }

    public function test_view_page_of_a_visible_site_does_not_say_it_is_hidden(): void
    {
        $complex = Complex::factory()->create();

        $this->get("/complexes/{$complex->id}")->assertOk()->assertDontSee('Hidden in LightAtlas');
    }

    // ---------------------------------------------------------------- who can

    public function test_super_admin_can_use_the_action_too(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $complex = Complex::factory()->create();

        $this->list()->callTableAction('toggleSportsSite', $complex)->assertHasNoTableActionErrors();

        $this->assertFalse($complex->fresh()->is_sports_facility);
    }

    public function test_technician_and_project_manager_cannot_reach_the_page_or_the_action(): void
    {
        $complex = Complex::factory()->create();

        foreach (['technician', 'project_manager'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->assertFalse(ComplexResource::canAccess());

            // The panel answers 403 or sends the user elsewhere (a technician only has "My work orders"): never the page.
            foreach (['/complexes', "/complexes/{$complex->id}", "/complexes/{$complex->id}/edit"] as $url) {
                $status = $this->get($url)->getStatusCode();
                $this->assertContains($status, [302, 403], "{$role} got {$status} on {$url}");
            }

            Livewire::test(ListComplexes::class)->assertForbidden();
            Livewire::test(ViewComplex::class, ['record' => $complex->getRouteKey()])->assertForbidden();
            Livewire::test(EditComplex::class, ['record' => $complex->getRouteKey()])->assertForbidden();
        }

        $this->assertTrue($complex->fresh()->is_sports_facility);
        $this->assertNull($complex->fresh()->sports_facility_decided_at);
    }

    // ---------------------------------------------------------------- existing behaviour

    public function test_the_list_keeps_its_view_and_edit_actions(): void
    {
        // CLA-908 (S14 (8)): the trashed filter was removed from the Sites page.
        $complex = Complex::factory()->create();

        $component = $this->list()
            ->assertTableActionExists('view')
            ->assertTableActionExists('edit')
            ->assertCanSeeTableRecords([$complex]);
        $this->assertArrayNotHasKey('trashed', $component->instance()->getTable()->getFilters());

        $this->get('/complexes')->assertOk();
    }

    public function test_open_and_edit_are_icon_buttons_so_the_row_fits(): void
    {
        // CLA-933: «Open» and «Edit» were cut at 1440 px with the menu open. They keep their labels as tooltips.
        $complex = Complex::factory()->create();

        $table = $this->list()->assertTableActionVisible('view', $complex)->assertTableActionVisible('edit', $complex)->instance()->getTable();

        foreach (['view' => 'Open', 'edit' => 'Edit'] as $name => $label) {
            $action = $table->getAction($name);
            $this->assertTrue($action->isIconButton(), "{$name} must be an icon button");
            $this->assertSame($label, $action->getLabel());
            $this->assertSame($label, $action->getTooltip());
        }
    }

    // ---------------------------------------------------------------- texts

    public function test_every_new_text_exists_in_en_nl_fr_and_de(): void
    {
        $keys = [
            'fields.is_sports_facility',
            'status.hidden_in_lightatlas',
            'filters.sports_site.label',
            'filters.sports_site.all',
            'filters.sports_site.sports',
            'filters.sports_site.hidden',
            'actions.hide',
            'actions.show',
            'sports_site.hide_heading',
            'sports_site.impact_single',
            'sports_site.impact_bulk',
            'sports_site.counts.fields',
            'sports_site.counts.poles',
            'sports_site.counts.electrical_boards',
            'sports_site.counts.open_requests',
            'sports_site.counts.open_work_orders',
            'sports_site.hidden_notification',
            'sports_site.shown_notification',
        ];

        $english = [];
        foreach ($keys as $key) {
            $full = "fieldops::resource.complexes.{$key}";
            foreach (['en', 'nl', 'fr', 'de'] as $locale) {
                $this->assertTrue(Lang::has($full, $locale, false), "{$full} is missing in {$locale}");
                $this->assertNotSame($full, trans($full, [], $locale));
            }
            $english[$key] = trans($full, [], 'en');
        }

        // New texts use the 022 Part A words from the start.
        $this->assertSame('Sports site', $english['fields.is_sports_facility']);
        $this->assertSame('Hidden in LightAtlas', $english['status.hidden_in_lightatlas']);
        $this->assertSame('Hide in LightAtlas', $english['actions.hide']);
        $this->assertSame('Show in LightAtlas', $english['actions.show']);
        $this->assertSame('Sportanlage', trans('fieldops::resource.complexes.fields.is_sports_facility', [], 'de'));
        $this->assertSame('In LightAtlas ausgeblendet', trans('fieldops::resource.complexes.status.hidden_in_lightatlas', [], 'de'));
        $this->assertSame('Sportcomplex', trans('fieldops::resource.complexes.fields.is_sports_facility', [], 'nl'));
        $this->assertSame('Site sportif', trans('fieldops::resource.complexes.fields.is_sports_facility', [], 'fr'));
    }
}

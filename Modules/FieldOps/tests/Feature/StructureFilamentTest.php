<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\ElectricalBoardResource;
use Modules\FieldOps\Filament\Resources\ElectricalBoards\Pages\CreateElectricalBoard;
use Modules\FieldOps\Filament\Resources\LuminaireFrames\Pages\CreateLuminaireFrame;
use Modules\FieldOps\Filament\Resources\Structures\Pages\CreateStructure;
use Modules\FieldOps\Filament\Resources\Structures\Pages\EditStructure;
use Modules\FieldOps\Filament\Resources\Terrains\Pages\CreateTerrain;
use Modules\FieldOps\Models\AccessType;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\ElectricalBoardType;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminaireFrameType;
use Modules\FieldOps\Models\SafetyType;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\StructureType;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainType;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StructureFilamentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    public function test_structure_pages_render_with_relations(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $structure = Structure::factory()->create([
            'access_type_id' => AccessType::factory(),
            'access_active' => true,
            'safety_type_id' => SafetyType::factory(),
            'safety_certified' => true,
            'lat' => 51.163145,
            'lng' => 5.163746,
        ]);
        $complex = Complex::factory()->create();
        $terrain = Terrain::factory()->create([
            'complex_id' => $complex->id,
            'lat' => 51.163912,
            'lng' => 5.163982,
        ]);
        $structure->terrains()->attach($terrain->id);
        $frame = LuminaireFrame::factory()->create();
        $structure->luminaireFrames()->attach($frame->id);
        $board = ElectricalBoard::factory()->create([
            'lat' => null,
            'lng' => null,
        ]);
        $structure->electricalBoards()->attach($board->id);

        $this->get('/structures')->assertOk();
        $this->get("/structures/{$structure->id}")
            ->assertOk()
            ->assertSee('data-fieldops-map-panel', false)
            ->assertSee(__('fieldops::resource.map_panel.rail_title'))
            ->assertSee(__('fieldops::resource.terrains.actions.attach'))
            ->assertDontSee('Create terrain')
            ->assertSee(__('fieldops::resource.map_panel.state_unmapped'))
            ->assertSee(__('fieldops::resource.map_panel.no_location'))
            ->assertSee(ElectricalBoardResource::getUrl('view', [
                'record' => $board,
                'via_structure' => $structure->id,
            ]), false);
        $this->get("/structures/{$structure->id}/edit")->assertOk();
    }

    public function test_structure_create_page_uses_map_picker_for_coordinates(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $terrain = Terrain::factory()->create([
            'lat' => 51.164145,
            'lng' => 5.163746,
        ]);
        StructureType::factory()->create();

        $this->get('/structures/create?terrain_ids%5B0%5D='.$terrain->id)
            ->assertOk()
            ->assertSee('fieldops-structure-location-picker', false)
            ->assertSee('fieldopsStructureLocationPicker', false)
            ->assertSee(__('fieldops::resource.structures.map.title'))
            ->assertDontSee('Latitude')
            ->assertDontSee('Longitude');

        Livewire::test(CreateStructure::class)
            ->set('terrainIds', [$terrain->id])
            ->assertHasNoFormErrors();
    }

    public function test_structure_create_picker_storage_key_is_unique_per_page_load(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $terrain = Terrain::factory()->create([
            'lat' => 51.164145,
            'lng' => 5.163746,
        ]);
        StructureType::factory()->create();

        $url = '/structures/create?terrain_ids%5B0%5D='.$terrain->id;
        $nonces = [];

        foreach ([1, 2] as $_) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/storageNonce:\s*(?:\'|&quot;)([A-Za-z0-9-]{8,})/', $html);
            preg_match('/storageNonce:\s*(?:\'|&quot;)([A-Za-z0-9-]{8,})/', $html, $m);
            $nonces[] = $m[1];
        }

        $this->assertNotSame($nonces[0], $nonces[1]);
    }

    public function test_structure_picker_only_persists_coordinates_on_user_actions_and_cleans_up(): void
    {
        // The Alpine component ships inside the Livewire snapshot (escaped), so assert on the view source.
        $html = (string) file_get_contents(
            base_path('Modules/FieldOps/resources/views/filament/forms/structure-location-picker.blade.php'),
        );

        // The generic sync (poller, Livewire commit hook, initial paint) never writes to storage.
        $this->assertSame(1, preg_match('/syncFromLatLng\(latlng, moveMap = true, syncCenterFields = false\) \{(.*?)\n\s*\},\s*\}\)\);/s', $html, $m));
        $this->assertStringNotContainsString('persistCoords', $m[1]);

        // Drag end and click are the user actions that persist.
        $this->assertStringContainsString("this.marker.on('dragend', () => this.persistCoords(", $html);
        $this->assertStringContainsString("this.map.on('click', (event) => this.persistCoords(event.latlng.lat, event.latlng.lng));", $html);

        // Teardown releases the poller and the window listeners.
        $this->assertStringContainsString('destroy() {', $html);
        $this->assertStringContainsString('window.clearInterval(this.statePoller)', $html);
        $this->assertStringContainsString("window.removeEventListener('fieldops-structure-location-clear'", $html);
        $this->assertStringContainsString("window.removeEventListener('fieldops-structure-location-restored'", $html);
        $this->assertStringContainsString("window.removeEventListener('fieldops-structure-location-commit'", $html);
    }

    public function test_creating_a_structure_dispatches_the_location_clear_event(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $terrain = Terrain::factory()->create([
            'lat' => 51.164145,
            'lng' => 5.163746,
        ]);

        Livewire::test(CreateStructure::class)
            ->set('terrainIds', [$terrain->id])
            ->set('data.structure_type_id', StructureType::factory()->create()->id)
            ->set('data.height_m', '9')
            ->set('data.lat', 51.1)
            ->set('data.lng', 5.1)
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertDispatched('fieldops-structure-location-clear');

        $this->assertDatabaseCount('fo_structures', 1);
    }

    public function test_a_validation_error_keeps_the_chosen_position_and_does_not_clear_it(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $terrain = Terrain::factory()->create([
            'lat' => 51.164145,
            'lng' => 5.163746,
        ]);

        // The pin was moved (lat/lng set) but the required structure type is missing.
        $component = Livewire::test(CreateStructure::class)
            ->set('terrainIds', [$terrain->id])
            ->set('data.height_m', '9')
            ->set('data.lat', 50.829208)
            ->set('data.lng', 4.748896)
            ->call('create')
            ->assertHasFormErrors(['structure_type_id' => 'required'])
            ->assertNotDispatched('fieldops-structure-location-clear')
            ->assertNotDispatched('fieldops-structure-location-restored')
            ->assertSet('data.lat', 50.829208)
            ->assertSet('data.lng', 4.748896);

        $this->assertDatabaseCount('fo_structures', 0);
        $this->assertEquals(50.829208, (float) $component->get('data.lat'));
        $this->assertEquals(4.748896, (float) $component->get('data.lng'));
        $this->assertSame(['lat' => 50.829208, 'lng' => 4.748896], $component->get('lastSelectedLocation'));

        // Fixing the field and submitting again creates the pole at the same place and only now clears.
        $component
            ->set('data.structure_type_id', StructureType::factory()->create()->id)
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertDispatched('fieldops-structure-location-clear');

        $structure = Structure::query()->sole();
        $this->assertEquals(50.829208, (float) $structure->lat);
        $this->assertEquals(4.748896, (float) $structure->lng);
    }

    private function signInAsSuperAdmin(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_create_another_keeps_the_terrain_and_starts_the_new_pin_at_its_centre(): void
    {
        $this->signInAsSuperAdmin();

        $terrain = Terrain::factory()->create(['lat' => 50.868377, 'lng' => 4.694418]);
        $defaultLat = (float) config('fieldops.default_map.lat');
        $defaultLng = (float) config('fieldops.default_map.lng');

        // Same entry as the real page: /structures/create?terrain_ids[0]=X, then the pin is moved away.
        $component = Livewire::withQueryParams(['terrain_ids' => [$terrain->id]])
            ->test(CreateStructure::class)
            ->assertSet('data.lat', 50.868377)
            ->set('data.structure_type_id', StructureType::factory()->create()->id)
            ->set('data.height_m', '9')
            ->set('data.lat', 50.871)
            ->set('data.lng', 4.699)
            ->call('createAnother')
            ->assertHasNoFormErrors()
            ->assertDispatched('fieldops-structure-location-clear');

        $this->assertDatabaseCount('fo_structures', 1);

        // The Livewire request that created the pole carries no terrain_ids query parameter.
        $this->assertEquals([$terrain->id], array_map('intval', (array) $component->get('data.terrain_ids')));

        foreach (['lat' => 50.868377, 'lng' => 4.694418] as $field => $expected) {
            $this->assertEqualsWithDelta($expected, (float) $component->get('data.'.$field), 0.0000005);
            $this->assertEqualsWithDelta($expected, (float) $component->get('data.map_center_'.$field), 0.0000005);
        }

        $this->assertNotEqualsWithDelta($defaultLat, (float) $component->get('data.lat'), 0.01);
        $this->assertNotEqualsWithDelta($defaultLng, (float) $component->get('data.lng'), 0.01);
        // What the user typed for the first pole is cleared, the terrain is not.
        $this->assertNull($component->get('data.height_m'));
        $this->assertNull($component->get('data.structure_type_id'));
    }

    public function test_create_another_from_a_terrain_picked_in_the_select_starts_at_its_centre(): void
    {
        $this->signInAsSuperAdmin();

        $first = Terrain::factory()->create(['lat' => 50.868377, 'lng' => 4.694418]);
        $second = Terrain::factory()->create(['lat' => 51.220000, 'lng' => 4.400000]);

        // /structures/create without a terrain, the terrain is picked in «Terrains».
        $component = Livewire::test(CreateStructure::class)
            ->set('data.terrain_ids', [$first->id])
            ->set('data.structure_type_id', StructureType::factory()->create()->id)
            ->set('data.height_m', '9')
            ->call('createAnother')
            ->assertHasNoFormErrors();

        $this->assertDatabaseCount('fo_structures', 1);
        $this->assertEquals([$first->id], array_map('intval', (array) $component->get('data.terrain_ids')));
        $this->assertEqualsWithDelta(50.868377, (float) $component->get('data.lat'), 0.0000005);
        $this->assertEqualsWithDelta(4.694418, (float) $component->get('data.lng'), 0.0000005);

        // The new form's pin was not moved yet: another terrain moves it, the baseline followed the new form.
        $component->set('data.terrain_ids', [$second->id]);
        $this->assertEqualsWithDelta(51.22, (float) $component->get('data.lat'), 0.0000005);
        $this->assertEqualsWithDelta(4.4, (float) $component->get('data.lng'), 0.0000005);
    }

    public function test_picking_the_first_terrain_moves_a_pin_the_user_has_not_moved(): void
    {
        $this->signInAsSuperAdmin();

        $terrain = Terrain::factory()->create(['lat' => 50.868377, 'lng' => 4.694418]);

        $component = Livewire::test(CreateStructure::class)
            ->assertSet('data.lat', (float) config('fieldops.default_map.lat'))
            ->set('data.terrain_ids', [$terrain->id]);

        foreach (['lat' => 50.868377, 'lng' => 4.694418] as $field => $expected) {
            $this->assertEqualsWithDelta($expected, (float) $component->get('data.'.$field), 0.0000005);
            // The picker follows the centre fields, so they move together with the pin.
            $this->assertEqualsWithDelta($expected, (float) $component->get('data.map_center_'.$field), 0.0000005);
        }
    }

    public function test_picking_a_terrain_does_not_touch_a_pin_the_user_already_moved(): void
    {
        $this->signInAsSuperAdmin();

        $terrain = Terrain::factory()->create(['lat' => 50.868377, 'lng' => 4.694418]);

        $component = Livewire::test(CreateStructure::class)
            ->set('data.lat', 50.500001)
            ->set('data.lng', 4.500002)
            ->set('data.terrain_ids', [$terrain->id]);

        $this->assertEqualsWithDelta(50.500001, (float) $component->get('data.lat'), 0.0000005);
        $this->assertEqualsWithDelta(4.500002, (float) $component->get('data.lng'), 0.0000005);

        // A later terrain change still leaves the moved pin alone.
        $other = Terrain::factory()->create(['lat' => 51.3, 'lng' => 4.1]);
        $component->set('data.terrain_ids', [$other->id]);
        $this->assertEqualsWithDelta(50.500001, (float) $component->get('data.lat'), 0.0000005);
        $this->assertEqualsWithDelta(4.500002, (float) $component->get('data.lng'), 0.0000005);
    }

    public function test_picking_a_terrain_without_coordinates_leaves_the_pin_alone(): void
    {
        $this->signInAsSuperAdmin();

        $complex = Complex::factory()->create(['lat' => null, 'lng' => null]);
        $terrain = Terrain::factory()->create(['lat' => null, 'lng' => null, 'complex_id' => $complex->id]);

        Livewire::test(CreateStructure::class)
            ->set('data.terrain_ids', [$terrain->id])
            ->assertSet('data.lat', (float) config('fieldops.default_map.lat'))
            ->assertSet('data.lng', (float) config('fieldops.default_map.lng'));
    }

    public function test_the_location_picker_updates_its_centre_key_before_dispatching_and_ignores_its_own_events(): void
    {
        // Browser-only behaviour (RangeError in syncFromLatLng -> syncExternalState -> stateInputHandler):
        // asserted on the view source, the browser run is in tests/e2e/structure-pin-start.spec.ts.
        $html = (string) file_get_contents(
            base_path('Modules/FieldOps/resources/views/filament/forms/structure-location-picker.blade.php'),
        );

        $this->assertSame(1, preg_match('/syncExternalState\(force = false\) \{(.*?)\n                \},\n\n                needsPersistedCoords/s', $html, $m));
        $body = $m[1];

        // lastCenterKey is updated BEFORE syncFromLatLng dispatches the input events, in both branches.
        $this->assertLessThan(strpos($body, 'this.syncFromLatLng(persisted'), strpos($body, 'this.lastCenterKey = '));
        $this->assertLessThan(strpos($body, 'this.syncFromLatLng(center'), strrpos(substr($body, 0, strpos($body, 'this.syncFromLatLng(center')), 'this.lastCenterKey = '));
        $this->assertStringNotContainsString('this.syncFromLatLng(center, true, true);\n                        this.lastCenterKey', $body);

        // The centre-field listener ignores the events syncFromLatLng dispatches itself.
        $this->assertMatchesRegularExpression('/this\.stateInputHandler = \(\) => \{\s*if \(this\.dispatchingStateEvents\) \{\s*return;\s*\}\s*this\.syncExternalState\(false\);/', $html);
        $this->assertMatchesRegularExpression('/this\.dispatchingStateEvents = true;.*?finally \{\s*this\.dispatchingStateEvents = false;/s', $html);
    }

    public function test_structure_create_shortcuts_relink_new_records_back_to_the_structure(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $structure = Structure::factory()->create();
        $complex = Complex::factory()->create();
        $terrain = Terrain::factory()->create([
            'complex_id' => $complex->id,
        ]);
        $structure->terrains()->attach($terrain->id);

        // CLA-278: a LuminaireFrame can no longer be created without at least one
        // Structure — complex_id/terrain_id are pure UI scaffolding that narrow the
        // `structures` relationship field's options, filled explicitly here the same
        // way the real "create from this structure" shortcut auto-derives them from
        // the structure_ids query param (LuminaireFrameResource::contextualTerrain()).
        $frameType = LuminaireFrameType::factory()->create();
        Livewire::test(CreateLuminaireFrame::class)
            ->fillForm([
                'complex_id' => $complex->id,
                'terrain_id' => $terrain->id,
                'structures' => [$structure->id],
                'luminaire_frame_type_id' => $frameType->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('fo_luminaire_frame_structure', [
            'structure_id' => $structure->id,
        ]);

        $boardType = ElectricalBoardType::factory()->create();
        Livewire::withQueryParams([
            'structure_ids' => [$structure->id],
            'terrain_ids' => [$terrain->id],
        ])->test(CreateElectricalBoard::class)
            ->set('data.electrical_board_type_id', $boardType->id)
            ->set('data.location_description', 'Structure board')
            ->set('data.lat', 51.163912)
            ->set('data.lng', 5.163982)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('fo_electrical_board_structure', [
            'structure_id' => $structure->id,
        ]);

        $this->assertDatabaseHas('fo_electrical_board_terrain', [
            'terrain_id' => $terrain->id,
        ]);

        Livewire::test(CreateTerrain::class)
            ->set('structureIds', [$structure->id])
            ->set('data.terrain_type_id', TerrainType::factory()->create()->id)
            ->set('data.name', 'Structure terrain')
            ->set('data.complex_id', $complex->id)
            ->set('data.lat', 51.163912)
            ->set('data.lng', 5.163982)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('fo_structure_terrain', [
            'structure_id' => $structure->id,
        ]);
    }

    public function test_structure_without_access_or_safety_renders(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);

        $structure = Structure::factory()->create([
            'access_type_id' => null,
            'safety_type_id' => null,
        ]);

        $this->get("/structures/{$structure->id}")
            ->assertOk()
            ->assertSee(__('fieldops::resource.terrains.actions.attach'))
            ->assertDontSee(__('fieldops::resource.terrains.actions.detach'));
    }

    public function test_structure_map_passes_terrain_type_code_and_color_for_sport_pin(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);

        $structure = Structure::factory()->create();
        $terrainType = TerrainType::factory()->create(['code' => 'tennis', 'pin_color' => '#a7b23c']);
        $terrain = Terrain::factory()->create([
            'terrain_type_id' => $terrainType->id,
            'lat' => 51.163912,
            'lng' => 5.163982,
        ]);
        $structure->terrains()->attach($terrain->id);

        // @js() (Illuminate\Support\Js) escapes every literal double quote in the
        // JSON payload to a 6-character backslash-u-0022 sequence so it survives
        // sitting inside the double-quoted x-data HTML attribute.
        $q = chr(92).'u0022';
        $this->get("/structures/{$structure->id}")
            ->assertOk()
            ->assertSee("terrainTypeCode{$q}:{$q}tennis", false)
            ->assertSee("terrainTypeColor{$q}:{$q}#a7b23c", false);
    }

    public function test_structure_map_passes_structure_type_code_and_color_for_mast_pin(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);

        $structureType = StructureType::factory()->create(['code' => 'conical', 'pin_color' => '#f5a524']);
        $structure = Structure::factory()->create([
            'structure_type_id' => $structureType->id,
            'lat' => 51.163145,
            'lng' => 5.163746,
        ]);

        // @js() (Illuminate\Support\Js) escapes every literal double quote in the
        // JSON payload to a 6-character backslash-u-0022 sequence so it survives
        // sitting inside the double-quoted x-data HTML attribute.
        $q = chr(92).'u0022';
        $this->get("/structures/{$structure->id}")
            ->assertOk()
            ->assertSee("structureTypeCode{$q}:{$q}conical", false)
            ->assertSee("structureTypeColor{$q}:{$q}#f5a524", false);
    }

    public function test_structure_edit_resolves_translated_info_instead_of_raw_json(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);

        app()->setLocale('en');

        $structure = Structure::factory()->create([
            'info' => ['nl' => 'Testwaarde', 'en' => 'Test value', 'fr' => 'Valeur de test', 'de' => 'Testwert'],
        ]);

        $this->get("/structures/{$structure->id}/edit")
            ->assertOk()
            ->assertSee('Test value', false)
            ->assertDontSee('[object Object]', false);
    }

    public function test_edit_structure_keeps_the_new_pin_position_after_saving(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $structure = Structure::factory()->create([
            'lat' => 51.164145,
            'lng' => 5.163746,
        ]);

        $component = Livewire::test(EditStructure::class, ['record' => $structure->getRouteKey()])
            ->assertSet('data.lat', 51.164145)
            ->assertSet('data.lng', 5.163746)
            ->assertSet('data.map_center_lat', 51.164145)
            ->assertSet('data.map_center_lng', 5.163746);

        $component
            ->set('data.lat', 51.162345)
            ->set('data.lng', 5.162345)
            ->call('save')
            ->assertSet('data.lat', 51.162345)
            ->assertSet('data.lng', 5.162345)
            ->assertSet('data.map_center_lat', 51.162345)
            ->assertSet('data.map_center_lng', 5.162345);

        $this->assertSame(51.162345, $structure->refresh()->lat);
        $this->assertSame(5.162345, $structure->lng);

        $this->get("/structures/{$structure->id}/edit")
            ->assertOk()
            ->assertSee("this.marker.on('dragend', () => this.syncFromLatLng(this.marker.getLatLng(), false, true));")
            ->assertSee("this.map.on('click', (event) => this.syncFromLatLng(event.latlng, true, true));")
            ->assertSee("this.centerLatInput.dispatchEvent(new Event('input', { bubbles: true }));")
            ->assertSee("this.centerLngInput.dispatchEvent(new Event('input', { bubbles: true }));");
    }

    public function test_structure_create_and_edit_sync_height_cm_from_metres_and_assign_code(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $complex = Complex::factory()->create();
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $type = StructureType::factory()->create();

        Livewire::withQueryParams(['terrain_ids' => [$terrain->id]])
            ->test(CreateStructure::class)
            ->fillForm([
                'structure_type_id' => $type->id,
                'terrain_ids' => [$terrain->id],
                'height_m' => '8,5',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = Structure::query()->latest('id')->firstOrFail();
        $this->assertSame($complex->id, $created->complex_id);
        $this->assertSame('P1', $created->code);
        $this->assertSame(850, $created->height_cm);
        $this->assertSame(9, $created->height);

        Livewire::test(EditStructure::class, ['record' => $created->getRouteKey()])
            ->set('data.height_m', '12')
            ->call('save')
            ->assertHasNoFormErrors();

        $created->refresh();
        $this->assertSame(1200, $created->height_cm);
        $this->assertSame(12, $created->height);

        Livewire::test(EditStructure::class, ['record' => $created->getRouteKey()])
            ->set('data.height_m', null)
            ->call('save')
            ->assertHasNoFormErrors();

        $created->refresh();
        $this->assertNull($created->height_cm);
        $this->assertNull($created->height);
    }
}

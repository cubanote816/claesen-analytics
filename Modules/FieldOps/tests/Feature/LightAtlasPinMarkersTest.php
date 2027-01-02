<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\StructureType;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainType;
use Modules\FieldOps\Support\LightAtlasPinDrawings;
use Modules\FieldOps\Support\StructurePinCatalog;
use Modules\FieldOps\Support\TerrainPinCatalog;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-937 (E1b, S18(3)) and CLA-939: the backoffice map panel, the location pickers and the type selectors draw the
 * approved LightAtlas pins instead of letters / CSS pins / the old catalog SVGs. The site marker is the approved
 * complex pin (confirmed / approximate by `ComplexLocationState`, always confirmed in the picker) and its legend
 * colour is `#00aeef`; the icons are padded so the halo is not clipped inside an `<img>`. The API catalogs are not
 * touched (PinCatalogTest).
 *
 * What PHP cannot prove: how the pins actually look on the Leaflet map.
 */
class LightAtlasPinMarkersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        app()->setLocale('en');
    }

    private function actingAsSuperAdmin(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /**
     * The JSON that a view hands to Alpine through `@js(...)` (`prefix JSON.parse('...')`), decoded back.
     *
     * @return array<string, mixed>
     */
    private function jsArgument(string $html, string $prefix): array
    {
        self::assertSame(
            1,
            preg_match('/'.preg_quote($prefix, '/').'JSON\.parse\(\'(.*?)\'\)/s', $html, $m),
            "No `{$prefix}JSON.parse('…')` in the page.",
        );

        // Evaluate the JS string literal the way the browser does (`\\uXXXX`, `\\\\` and `\\/` are unescaped); what is left is JSON.
        $json = preg_replace_callback(
            '/\\\\(u[0-9a-fA-F]{4}|\\\\|\/)/',
            fn (array $e): string => $e[1][0] === 'u' ? json_decode('"\\'.$e[1].'"') : $e[1],
            $m[1],
        );

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<array<string, mixed>>  $markers
     * @return array<string, mixed> the decoded map panel config
     */
    private function renderMapPanel(array $markers): array
    {
        $html = view('fieldops::filament.infolists.map-panel', [
            'getState' => fn (): array => ['title' => 'Map', 'items' => $markers, 'markers' => $markers],
        ])->render();

        $this->mapPanelHtml = $html;

        return $this->jsArgument($html, 'fieldopsMapPanel(');
    }

    private string $mapPanelHtml = '';

    /** The Blade source: the pickers' Leaflet code sits in a Livewire `@script`, which is not part of the page HTML. */
    private function viewSource(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/../../resources/views/filament/forms/'.$name.'.blade.php');
    }

    /** @return list<array<string, mixed>> */
    private function oneOfEachMarker(): array
    {
        return [
            ['type' => 'complex', 'label' => 'Site', 'locationState' => 'confirmed', 'lat' => 51.1, 'lng' => 5.1],
            ['type' => 'terrain', 'label' => 'Padel court', 'terrainTypeCode' => 'padel', 'terrainTypeColor' => '#123456', 'lat' => 51.2, 'lng' => 5.2],
            ['type' => 'terrain', 'label' => 'Unknown sport', 'terrainTypeCode' => null, 'lat' => 51.21, 'lng' => 5.21],
            ['type' => 'structure', 'label' => 'Roof', 'structureTypeCode' => 'roof', 'lat' => 51.3, 'lng' => 5.3],
            ['type' => 'structure', 'label' => 'Mast', 'structureTypeCode' => 'conical', 'lat' => 51.31, 'lng' => 5.31],
            ['type' => 'structure', 'label' => 'No type', 'structureTypeCode' => null, 'lat' => 51.32, 'lng' => 5.32],
            ['type' => 'electrical-board', 'label' => 'Board', 'lat' => 51.4, 'lng' => 5.4],
        ];
    }

    // ----- map panel -----

    public function test_map_panel_gives_fields_poles_and_boards_the_lightatlas_drawings(): void
    {
        $config = $this->renderMapPanel($this->oneOfEachMarker());
        $byLabel = collect($config['markers'])->keyBy('label');

        $expected = [
            'Padel court' => LightAtlasPinDrawings::icon('field', 'padel'),
            'Unknown sport' => LightAtlasPinDrawings::icon('field', null),
            'Roof' => LightAtlasPinDrawings::icon('pole', 'roof'),
            'Mast' => LightAtlasPinDrawings::icon('pole', 'conical'),
            'No type' => LightAtlasPinDrawings::icon('pole', null),
            'Board' => LightAtlasPinDrawings::icon('board'),
        ];

        foreach ($expected as $label => $icon) {
            $pinKey = $byLabel[$label]['pin'] ?? null;
            self::assertIsString($pinKey, "{$label} has no pin");
            self::assertSame($icon, $config['pins'][$pinKey], "{$label} does not use its LightAtlas drawing");
        }

        // Every other drawing differs: a padel court is not the roof pole is not the board.
        self::assertCount(6, array_unique(array_map(fn (array $i): string => $i['url'], $expected)));
    }

    public function test_map_panel_draws_the_site_with_the_approved_pin_of_its_state(): void
    {
        $config = $this->renderMapPanel([
            ['type' => 'complex', 'label' => 'Confirmed site', 'locationState' => 'confirmed', 'lat' => 51.1, 'lng' => 5.1],
            ['type' => 'complex', 'label' => 'Approximate site', 'locationState' => 'approximate', 'lat' => 51.2, 'lng' => 5.2],
            ['type' => 'complex', 'label' => 'No state', 'lat' => 51.3, 'lng' => 5.3],
            ['type' => 'complex', 'label' => 'Tampered state', 'locationState' => '"><script>alert(1)</script>', 'lat' => 51.4, 'lng' => 5.4],
        ]);
        $byLabel = collect($config['markers'])->keyBy('label');
        $pin = fn (string $label): array => $config['pins'][$byLabel[$label]['pin']];

        self::assertSame(LightAtlasPinDrawings::siteIcon(false), $pin('Confirmed site'));
        self::assertSame(LightAtlasPinDrawings::siteIcon(true), $pin('Approximate site'));
        // Missing or unknown state → confirmed; the state never reaches the markup as it came.
        self::assertSame(LightAtlasPinDrawings::siteIcon(false), $pin('No state'));
        self::assertSame(LightAtlasPinDrawings::siteIcon(false), $pin('Tampered state'));
        self::assertNotSame($pin('Confirmed site')['url'], $pin('Approximate site')['url']);
        self::assertStringNotContainsString('<script>alert(1)</script>', $this->mapPanelHtml);

        // 32×40, the tip on the point, the popup at the top.
        self::assertSame([32, 40], $pin('Confirmed site')['size']);
        self::assertSame([16, 38], $pin('Confirmed site')['anchor']);
        self::assertSame([0, -38], $pin('Confirmed site')['popupAnchor']);
    }

    public function test_map_panel_has_no_site_letter_marker_and_its_legend_is_cyan(): void
    {
        // Only the site in the panel, so the badge dot in the list is the site's own.
        $this->renderMapPanel([['type' => 'complex', 'label' => 'Site', 'locationState' => 'confirmed', 'lat' => 51.1, 'lng' => 5.1]]);
        $source = (string) file_get_contents(__DIR__.'/../../resources/views/filament/infolists/map-panel.blade.php');

        // Legend / list badge of the site: #00aeef, no «C» initial, no magenta (magenta = «open request»).
        self::assertMatchesRegularExpression("/'complex' => \\['label' => 'Complex', 'color' => '#00aeef'/", $source);
        self::assertStringNotContainsString("'initial' => 'C'", $source);
        self::assertStringNotContainsString('#e6007e', $source);
        self::assertStringNotContainsString("marker.type === 'complex'", $source);
        self::assertStringNotContainsString('#e6007e', $this->mapPanelHtml);
        // The legend badge renders with the cyan dot.
        self::assertStringContainsString('fieldops-map-panel__badge-dot" style="background: #00aeef;"', $this->mapPanelHtml);
    }

    public function test_map_panel_passes_the_anchor_of_each_drawing_and_the_pole_foot_is_the_real_point(): void
    {
        $config = $this->renderMapPanel($this->oneOfEachMarker());
        $byLabel = collect($config['markers'])->keyBy('label');
        $pin = fn (string $label): array => $config['pins'][$byLabel[$label]['pin']];

        // CLA-939: the icon viewBox is padded by half the halo (pole 3). Pole foot (16,43) of the 32×46 viewBox is
        // (19,46) of the padded 38×52, drawn at the original scale as 33×45 → (17, 40) px: the bottom of the icon.
        [$poleW, $poleH] = LightAtlasPinDrawings::size('pole');
        self::assertSame([28, 40], [$poleW, $poleH], 'the unpadded size is still the reference one');
        self::assertSame([33, 45], $pin('Roof')['size']);
        self::assertSame([17, 40], $pin('Roof')['anchor']);
        self::assertSame(LightAtlasPinDrawings::poleAnchor(), [16, 43]);
        self::assertSame($pin('Roof')['anchor'], $pin('Mast')['anchor']);
        self::assertSame([0, -40], $pin('Roof')['popupAnchor']);

        // Field and board: the centre of the drawing, not a corner.
        self::assertSame([21, 21], $pin('Padel court')['anchor']);
        self::assertSame([41, 41], $pin('Padel court')['size']);
        self::assertSame([28, 33], $pin('Board')['size']);
        // Board viewBox 28×34, centre (14,17); padded by 2.5 → (16.5,19.5) of 33×39, drawn at 28×33.
        self::assertSame(['x' => 14, 'y' => 17, 'width' => 28, 'height' => 34], LightAtlasPinDrawings::anchor('board'));
        self::assertSame([14, 17], $pin('Board')['anchor']);

        // The viewBox-unit anchors stay the source of truth.
        self::assertSame(['x' => 16, 'y' => 43, 'width' => 32, 'height' => 46], LightAtlasPinDrawings::anchor('pole'));
    }

    public function test_map_panel_has_no_letter_markers_or_old_catalog_icons_for_fields_poles_and_boards(): void
    {
        $this->renderMapPanel($this->oneOfEachMarker());
        $html = $this->mapPanelHtml;

        self::assertStringNotContainsString('buildTerrainMarkerSvg', $html);
        self::assertStringNotContainsString('buildStructureMarkerSvg', $html);
        self::assertStringNotContainsString('buildElectricalBoardMarkerSvg', $html);
        self::assertStringNotContainsString(trim(StructurePinCatalog::fallbackSvg()), $html);
        self::assertStringNotContainsString(trim(TerrainPinCatalog::definitions()[0]['svg']), $html);
        self::assertStringNotContainsString("marker.type === 'terrain' ? '#102014'", $html, 'the terrain «T» letter marker is gone');
    }

    public function test_map_panel_only_accepts_known_codes_and_never_puts_raw_input_in_a_pin(): void
    {
        $config = $this->renderMapPanel([
            ['type' => 'structure', 'label' => 'Tampered', 'structureTypeCode' => '"><script>alert(1)</script>', 'lat' => 51.3, 'lng' => 5.3],
            ['type' => 'terrain', 'label' => 'Tampered field', 'terrainTypeCode' => "'); alert(1); //", 'lat' => 51.2, 'lng' => 5.2],
        ]);

        self::assertSame(LightAtlasPinDrawings::icon('pole', null), $config['pins'][$config['markers'][0]['pin']]);
        self::assertSame(LightAtlasPinDrawings::icon('field', null), $config['pins'][$config['markers'][1]['pin']]);
        // The codes travel as JSON, `<` and quotes hex-escaped: no raw markup from them reaches the page.
        self::assertStringNotContainsString('<script>alert(1)</script>', $this->mapPanelHtml);
        self::assertStringNotContainsString('"><script>', $this->mapPanelHtml);
    }

    public function test_map_panel_repeats_no_drawing_for_poles_of_the_same_type(): void
    {
        $markers = [];
        foreach (range(1, 20) as $i) {
            $markers[] = ['type' => 'structure', 'label' => "Pole {$i}", 'structureTypeCode' => 'conical', 'lat' => 51.3 + $i / 1000, 'lng' => 5.3];
        }

        $config = $this->renderMapPanel($markers);

        self::assertCount(1, $config['pins']);
        self::assertCount(1, array_unique(array_column($config['markers'], 'pin')));
    }

    public function test_structure_page_map_draws_the_pole_its_field_and_its_board(): void
    {
        $this->actingAsSuperAdmin();

        $structure = Structure::factory()->create([
            'structure_type_id' => StructureType::factory()->create(['code' => 'roof'])->id,
            'lat' => 51.163145,
            'lng' => 5.163746,
        ]);
        $terrain = Terrain::factory()->create([
            'terrain_type_id' => TerrainType::factory()->create(['code' => 'tennis'])->id,
            'lat' => 51.163912,
            'lng' => 5.163982,
        ]);
        $structure->terrains()->attach($terrain->id);
        $board = ElectricalBoard::factory()->create(['lat' => 51.164, 'lng' => 5.164]);
        $structure->electricalBoards()->attach($board->id);

        $html = $this->get("/structures/{$structure->id}")->assertOk()->getContent();
        $config = $this->jsArgument($html, 'fieldopsMapPanel(');
        $pins = collect($config['markers'])->mapWithKeys(fn (array $m): array => [$m['type'] => $config['pins'][$m['pin']] ?? null]);

        self::assertSame(LightAtlasPinDrawings::icon('pole', 'roof'), $pins['structure']);
        self::assertSame(LightAtlasPinDrawings::icon('field', 'tennis'), $pins['terrain']);
        self::assertSame(LightAtlasPinDrawings::icon('board'), $pins['electrical-board']);
    }

    public function test_complex_page_map_draws_the_site_pin_of_its_state_and_its_field_and_board(): void
    {
        $this->actingAsSuperAdmin();

        $complex = Complex::factory()->create(['lat' => 51.16, 'lng' => 5.16, 'location_confirmed_at' => null]);
        Terrain::factory()->create([
            'complex_id' => $complex->id,
            'terrain_type_id' => TerrainType::factory()->create(['code' => 'padel'])->id,
            'lat' => 51.1601,
            'lng' => 5.1601,
        ]);
        $board = ElectricalBoard::factory()->create(['lat' => 51.1602, 'lng' => 5.1602]);
        $board->complexes()->attach($complex->id);

        // Nobody confirmed the point → approximate.
        $html = $this->get("/complexes/{$complex->id}")->assertOk()->getContent();
        $config = $this->jsArgument($html, 'fieldopsMapPanel(');
        $byType = collect($config['markers'])->keyBy('type');

        self::assertSame(LightAtlasPinDrawings::siteIcon(true), $config['pins'][$byType['complex']['pin']]);
        self::assertSame(LightAtlasPinDrawings::icon('field', 'padel'), $config['pins'][$byType['terrain']['pin']]);
        self::assertSame(LightAtlasPinDrawings::icon('board'), $config['pins'][$byType['electrical-board']['pin']]);

        // Confirmed → the solid drawing.
        $complex->forceFill(['location_confirmed_at' => now()])->save();
        $config = $this->jsArgument($this->get("/complexes/{$complex->id}")->assertOk()->getContent(), 'fieldopsMapPanel(');
        $site = collect($config['markers'])->firstWhere('type', 'complex');

        self::assertSame(LightAtlasPinDrawings::siteIcon(false), $config['pins'][$site['pin']]);
    }

    public function test_complex_page_has_no_site_marker_without_coordinates(): void
    {
        $this->actingAsSuperAdmin();
        $complex = Complex::factory()->create(['lat' => null, 'lng' => null]);
        Terrain::factory()->create([
            'complex_id' => $complex->id,
            'terrain_type_id' => TerrainType::factory()->create(['code' => 'padel'])->id,
            'lat' => 51.1601,
            'lng' => 5.1601,
        ]);

        $config = $this->jsArgument($this->get("/complexes/{$complex->id}")->assertOk()->getContent(), 'fieldopsMapPanel(');

        self::assertNull(collect($config['markers'])->firstWhere('type', 'complex'));
    }

    public function test_board_page_map_draws_its_complexes_with_the_site_pin_of_their_state(): void
    {
        $this->actingAsSuperAdmin();

        $confirmed = Complex::factory()->create(['lat' => 51.16, 'lng' => 5.16, 'location_confirmed_at' => now()]);
        $approximate = Complex::factory()->create(['lat' => 51.17, 'lng' => 5.17, 'location_confirmed_at' => null]);
        $board = ElectricalBoard::factory()->create(['lat' => 51.164, 'lng' => 5.164]);
        $board->complexes()->attach([$confirmed->id, $approximate->id]);

        $config = $this->jsArgument($this->get("/electrical-boards/{$board->id}")->assertOk()->getContent(), 'fieldopsMapPanel(');
        $sites = collect($config['markers'])->where('type', 'complex');
        $pinOf = fn (string $name): array => $config['pins'][$sites->firstWhere('label', $name)['pin']];

        self::assertCount(2, $sites);
        self::assertSame(LightAtlasPinDrawings::siteIcon(false), $pinOf($confirmed->name));
        self::assertSame(LightAtlasPinDrawings::siteIcon(true), $pinOf($approximate->name));
    }

    // ----- location pickers -----

    public function test_terrain_picker_drags_the_field_drawing_of_the_selected_type(): void
    {
        $this->actingAsSuperAdmin();
        $type = TerrainType::factory()->create(['code' => 'padel']);
        $untyped = TerrainType::factory()->create(['code' => null]);

        $html = $this->get('/terrains/create')->assertOk()->getContent();
        $icons = $this->jsArgument($html, 'pinIcons: ');

        self::assertSame(LightAtlasPinDrawings::icon('field', 'padel'), $icons[(string) $type->id]);
        self::assertSame(LightAtlasPinDrawings::icon('field', null), $icons[(string) $untyped->id]);
        self::assertSame(LightAtlasPinDrawings::icon('field', null), $icons['generic']);
        self::assertSame([21, 21], $icons[(string) $type->id]['anchor']);

        $source = $this->viewSource('terrain-location-picker');
        self::assertStringNotContainsString('buildTerrainMarkerSvg', $source);
        self::assertStringNotContainsString('TerrainPinCatalog', $source);
    }

    public function test_structure_picker_drags_the_pole_drawing_of_the_selected_type_by_its_foot(): void
    {
        $this->actingAsSuperAdmin();
        $roof = StructureType::factory()->create(['code' => 'roof']);
        $untyped = StructureType::factory()->create(['code' => null]);
        $terrain = Terrain::factory()->create(['lat' => 51.164145, 'lng' => 5.163746]);

        $html = $this->get('/structures/create?terrain_ids%5B0%5D='.$terrain->id)->assertOk()->getContent();
        $icons = $this->jsArgument($html, 'pinIcons: ');

        self::assertSame(LightAtlasPinDrawings::icon('pole', 'roof'), $icons[(string) $roof->id]);
        self::assertSame(LightAtlasPinDrawings::icon('pole', null), $icons[(string) $untyped->id]);
        self::assertSame(LightAtlasPinDrawings::icon('pole', null), $icons['generic']);
        self::assertSame([17, 40], $icons[(string) $roof->id]['anchor']);

        self::assertStringContainsString('fieldopsStructureLocationPicker', $html);
        self::assertStringNotContainsString('fieldops-structure-location-picker__pin"></div>', $this->viewSource('structure-location-picker'));
    }

    public function test_board_picker_drags_the_board_drawing(): void
    {
        $this->actingAsSuperAdmin();
        $complex = Complex::factory()->create();

        $html = $this->get('/electrical-boards/create?complex_id='.$complex->id)->assertOk()->getContent();
        $icon = $this->jsArgument($html, 'pinIcon: ');

        self::assertSame(LightAtlasPinDrawings::icon('board'), $icon);
        self::assertStringNotContainsString('electrical-board-location-picker__pin"></div>', $this->viewSource('electrical-board-location-picker'));
    }

    public function test_complex_picker_drags_the_confirmed_site_pin_by_its_tip(): void
    {
        $this->actingAsSuperAdmin();
        // An unconfirmed complex too: the picker always shows the confirmed drawing.
        $complex = Complex::factory()->create(['lat' => 51.16, 'lng' => 5.16, 'location_confirmed_at' => null]);

        $html = $this->get("/complexes/{$complex->id}/edit")->assertOk()->getContent();
        $icon = $this->jsArgument($html, 'pinIcon: ');

        self::assertStringContainsString('fieldops-complex-location-picker', $html);
        self::assertSame(LightAtlasPinDrawings::siteIcon(false), $icon);
        self::assertSame([16, 38], $icon['anchor']);

        $source = $this->viewSource('complex-location-picker');
        self::assertStringContainsString('draggable: true', $source);
        self::assertStringContainsString('iconUrl: this.config.pinIcon.url', $source);
        self::assertStringContainsString('iconAnchor: this.config.pinIcon.anchor', $source);
        self::assertStringNotContainsString('fieldops-complex-location-picker__pin', $source);
        self::assertStringNotContainsString('fieldops-complex-location-picker__pin', $html);
    }

    // ----- type selectors -----

    public function test_structure_type_selector_shows_the_pole_drawings(): void
    {
        $this->actingAsSuperAdmin();

        $response = $this->get('/catalogs/structure-types/create')->assertOk();

        // CLA-939: the cards show the padded icon, so the halo is not clipped inside the `<img>`.
        foreach (['conical', 'lattice', 'hinged', 'roof'] as $code) {
            $response->assertSee('<img src="'.LightAtlasPinDrawings::icon('pole', $code)['url'].'"', false);
            $response->assertDontSee('<img src="'.LightAtlasPinDrawings::dataUri(LightAtlasPinDrawings::pole($code)).'"', false);
        }
        // The «generic» card shows the fallback pole.
        $response->assertSee('<img src="'.LightAtlasPinDrawings::icon('pole', null)['url'].'"', false);
        $response->assertDontSee('<img src="'.LightAtlasPinDrawings::dataUri(LightAtlasPinDrawings::pole(null)).'"', false);
        $response->assertDontSee(trim(StructurePinCatalog::fallbackSvg()), false);
        foreach (StructurePinCatalog::definitions() as $pin) {
            $response->assertDontSee(trim($pin['svg']), false);
        }
    }

    public function test_terrain_type_selector_shows_the_field_drawings(): void
    {
        $this->actingAsSuperAdmin();

        $response = $this->get('/catalogs/terrain-types/create')->assertOk();

        foreach (TerrainPinCatalog::definitions() as $pin) {
            $response->assertSee('<img src="'.LightAtlasPinDrawings::icon('field', $pin['code'])['url'].'"', false);
            $response->assertDontSee('<img src="'.LightAtlasPinDrawings::dataUri(LightAtlasPinDrawings::field($pin['code'])).'"', false);
        }
        // The «generic» card shows the plain field tile.
        $response->assertSee('<img src="'.LightAtlasPinDrawings::icon('field', null)['url'].'"', false);
        $response->assertDontSee('<img src="'.LightAtlasPinDrawings::dataUri(LightAtlasPinDrawings::field(null)).'"', false);
        $response->assertDontSee(trim(TerrainPinCatalog::definitions()[0]['svg']), false);
    }

    // ----- helper -----

    public function test_icon_helper_rejects_an_unknown_kind(): void
    {
        $this->expectException(\RuntimeException::class);

        LightAtlasPinDrawings::icon('site');
    }

    public function test_icon_helper_falls_back_to_the_ok_state_for_an_unknown_state(): void
    {
        self::assertSame(LightAtlasPinDrawings::icon('pole', 'roof'), LightAtlasPinDrawings::icon('pole', 'roof', 'no-such-state'));
    }
}

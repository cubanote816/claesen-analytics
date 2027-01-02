<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Pages\FieldOpsDocumentation;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\StructureType;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 022 part A, slice A1 (CLA-934): the module reads «LightAtlas» on screen (menu group, module
 * label, map texts, jargon) in the four locales. Only visible texts change: the group key,
 * translation keys, routes and permissions stay as they were.
 */
class LightAtlasNameTest extends TestCase
{
    use RefreshDatabase;

    /** Old names and fixed English that must not reach any screen of the module. */
    private const OLD_TEXTS = ['FieldOps', 'Field Operations', 'Map objects', 'Move the pin', 'No coordinates yet'];

    /** English fixed texts of the Blade templates: in nl/fr/de they must be translated. */
    private const FIXED_ENGLISH = [
        'Adjust the', 'Click on the map', 'Starting from', 'Map overview', 'Unmapped', 'Pinned',
        'Everything related to this record', 'Coordinates stay synchronized', 'Latitude and longitude stay',
        'Desktop map', 'Desktop location map',
    ];

    /** Keys created in A1: each must exist in the four locales. */
    private const NEW_KEYS = [
        'fieldops::resource.map_panel.eyebrow',
        'fieldops::resource.map_panel.rail_title',
        'fieldops::resource.map_panel.rail_subtitle',
        'fieldops::resource.map_panel.no_location',
        'fieldops::resource.map_panel.state_pinned',
        'fieldops::resource.map_panel.state_unmapped',
        'fieldops::resource.map_panel.empty_title',
        'fieldops::resource.map_panel.empty_description',
        'fieldops::resource.map_panel.types.complex',
        'fieldops::resource.map_panel.types.terrain',
        'fieldops::resource.map_panel.types.structure',
        'fieldops::resource.map_panel.types.electrical-board',
        'fieldops::resource.complexes.map.title',
        'fieldops::resource.complexes.map.description',
        'fieldops::resource.complexes.map.starting_from',
        'fieldops::resource.complexes.map.default_center',
        'fieldops::resource.complexes.map.footer_sync',
        'fieldops::resource.complexes.map.footer_move',
        'fieldops::resource.complexes.map.panel_subtitle',
        'fieldops::resource.complexes.map.panel_empty_description',
        'fieldops::resource.terrains.map.section_label',
        'fieldops::resource.terrains.map.title',
        'fieldops::resource.terrains.map.description',
        'fieldops::resource.terrains.map.starting_from',
        'fieldops::resource.terrains.map.default_center',
        'fieldops::resource.terrains.map.footer_sync',
        'fieldops::resource.terrains.map.footer_move',
        'fieldops::resource.terrains.map.panel_title',
        'fieldops::resource.terrains.map.panel_subtitle',
        'fieldops::resource.terrains.map.panel_empty_description',
        'fieldops::resource.structures.map.section_label',
        'fieldops::resource.structures.map.title',
        'fieldops::resource.structures.map.description',
        'fieldops::resource.structures.map.starting_from',
        'fieldops::resource.structures.map.default_center',
        'fieldops::resource.structures.map.footer_sync',
        'fieldops::resource.structures.map.footer_move',
        'fieldops::resource.structures.map.panel_title',
        'fieldops::resource.structures.map.panel_subtitle',
        'fieldops::resource.structures.map.panel_empty_description',
        'fieldops::resource.electrical_boards.map.panel_subtitle',
        'fieldops::resource.electrical_boards.map.panel_empty_description',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['en' => ['en'], 'nl' => ['nl'], 'fr' => ['fr'], 'de' => ['de']];
    }

    private function actAsSuperAdmin(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    #[DataProvider('locales')]
    public function test_the_menu_group_and_the_module_label_read_lightatlas(string $locale): void
    {
        app()->setLocale($locale);

        $this->assertSame('LightAtlas', __('navigation.groups.field_operations'));
        $this->assertSame('LightAtlas', __('fieldops::resource.nav_group'));

        $labels = array_map(
            static fn ($group): string => is_string($group) ? $group : (string) $group->getLabel(),
            Filament::getPanel('admin')->getNavigationGroups(),
        );

        $this->assertContains('LightAtlas', $labels);
        $this->assertNotContains('Field Operations', $labels);
    }

    #[DataProvider('locales')]
    public function test_the_texts_outside_the_group_label_say_lightatlas_and_no_jargon(string $locale): void
    {
        app()->setLocale($locale);

        foreach ([
            'users/resource.fields.clients_hint',
            'users/resource.fields.client_pivot_is_active_hint',
        ] as $key) {
            $this->assertStringContainsString('LightAtlas', __($key), "{$key} in {$locale}");
        }

        foreach ([
            'users/resource.fields.clients_hint',
            'users/resource.fields.client_pivot_is_active_hint',
            'website.translation_review.filters.fieldops',
            'fieldops::resource.work_orders.sections.context_copy',
            'fieldops::resource.work_orders.validation.missing_client',
            'fieldops::resource.work_orders.validation.multiple_clients',
        ] as $key) {
            $text = __($key);

            $this->assertNotSame($key, $text, "{$key} is missing in {$locale}");
            $this->assertStringNotContainsString('FieldOps', $text, "{$key} in {$locale}");
            $this->assertStringNotContainsString('Field Operations', $text, "{$key} in {$locale}");
        }

        $this->assertStringStartsWith('LightAtlas', __('website.translation_review.filters.fieldops'));
    }

    #[DataProvider('locales')]
    public function test_every_new_key_exists_and_is_translated(string $locale): void
    {
        foreach (self::NEW_KEYS as $key) {
            app()->setLocale($locale);
            $value = __($key);
            app()->setLocale('en');
            $english = __($key);
            app()->setLocale($locale);

            $this->assertNotSame($key, $value, "{$key} is missing in {$locale}");

            if ($locale !== 'en' && ! str_ends_with($key, 'starting_from')) {
                $this->assertNotSame($english, $value, "{$key} is still English in {$locale}");
            }
        }
    }

    /** @return list<string> the screens of the module that draw a map or a map picker */
    private function seedScreens(): array
    {
        $complex = Complex::factory()->create(['lat' => 51.1635, 'lng' => 5.164, 'zoom' => 17]);
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id, 'lat' => 51.163912, 'lng' => 5.163982]);
        $unlocatedTerrain = Terrain::factory()->create(['complex_id' => $complex->id, 'lat' => null, 'lng' => null]);
        $structure = Structure::factory()->create(['lat' => 51.163145, 'lng' => 5.163746]);
        $structure->terrains()->attach([$terrain->id, $unlocatedTerrain->id]);
        $board = ElectricalBoard::factory()->create(['lat' => null, 'lng' => null]);
        $complex->electricalBoards()->attach($board->id);
        $terrain->electricalBoards()->attach($board->id);
        $structure->electricalBoards()->attach($board->id);
        StructureType::factory()->create();

        $emptyComplex = Complex::factory()->create(['lat' => null, 'lng' => null]);
        $emptyTerrain = Terrain::factory()->create(['complex_id' => $emptyComplex->id, 'lat' => null, 'lng' => null]);
        $emptyStructure = Structure::factory()->create(['lat' => null, 'lng' => null]);

        return [
            "/complexes/{$complex->id}",
            "/complexes/{$complex->id}/edit",
            "/complexes/{$emptyComplex->id}",
            "/terrains/{$terrain->id}",
            "/terrains/{$terrain->id}/edit",
            "/terrains/{$emptyTerrain->id}",
            "/structures/{$structure->id}",
            "/structures/{$structure->id}/edit",
            "/structures/{$emptyStructure->id}",
            '/structures/create?terrain_ids%5B0%5D='.$terrain->id,
            "/electrical-boards/{$board->id}",
            "/electrical-boards/{$board->id}/edit",
        ];
    }

    #[DataProvider('locales')]
    public function test_the_map_screens_carry_no_old_name_and_no_fixed_english(string $locale): void
    {
        $this->actAsSuperAdmin();

        $problems = [];
        app()->setLocale($locale);
        $guideEntry = FieldOpsDocumentation::getNavigationLabel();

        foreach ($this->seedScreens() as $url) {
            $response = $this->withHeader('Accept-Language', $locale)->get($url)->assertOk();

            $page = (string) $response->getContent();
            $sidebar = $this->sidebarText($page);
            $html = $this->visibleText($this->withoutSidebar($page));
            $forbidden = self::OLD_TEXTS;

            if ($locale !== 'en') {
                $forbidden = [...$forbidden, ...self::FIXED_ENGLISH];
            }

            foreach ($forbidden as $text) {
                $position = strpos($html, $text);

                if ($position !== false) {
                    $problems[] = "{$url} [{$locale}] shows «{$text}»: ".preg_replace('/\s+/', ' ', substr($html, max(0, $position - 100), 220));
                }
            }

            // The menu shows the group as LightAtlas. The only old name it may still carry is the
            // guide's own entry, whose label comes from the guide front matter (slice A4).
            if (! str_contains($sidebar, 'LightAtlas')) {
                $problems[] = "{$url} [{$locale}] menu does not show LightAtlas";
            }

            $menuWithoutGuideEntry = str_replace($guideEntry, '', $sidebar);

            foreach (['Field Operations', 'FieldOps'] as $old) {
                if (str_contains($menuWithoutGuideEntry, $old)) {
                    $problems[] = "{$url} [{$locale}] menu keeps «{$old}»";
                }
            }
        }

        $this->assertSame([], array_values(array_unique($problems)));
    }

    private function sidebarText(string $html): string
    {
        preg_match('#<nav\b[^>]*fi-sidebar-nav.*?</nav>#si', $html, $match);

        return $this->visibleText($match[0] ?? '');
    }

    private function withoutSidebar(string $html): string
    {
        return (string) preg_replace('#<nav\b[^>]*fi-sidebar-nav.*?</nav>#si', ' ', $html);
    }

    /**
     * What a person reads: without scripts, styles and tag attributes (Livewire snapshots carry
     * PHP class names such as Modules\FieldOps\Models\Complex that never reach the screen).
     */
    private function visibleText(string $html): string
    {
        $html = (string) preg_replace('#<(script|style)\b.*?</\1>#si', ' ', $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
    }

    #[DataProvider('locales')]
    public function test_the_map_panel_and_the_pickers_render_their_translated_texts(string $locale): void
    {
        $this->actAsSuperAdmin();
        app()->setLocale($locale);

        $complex = Complex::factory()->create(['lat' => 51.1635, 'lng' => 5.164, 'zoom' => 17]);
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id, 'lat' => 51.163912, 'lng' => 5.163982]);
        $structure = Structure::factory()->create(['lat' => 51.163145, 'lng' => 5.163746]);
        $structure->terrains()->attach($terrain->id);
        $board = ElectricalBoard::factory()->create(['lat' => null, 'lng' => null]);
        $complex->electricalBoards()->attach($board->id);
        $structure->electricalBoards()->attach($board->id);
        StructureType::factory()->create();

        $panel = [
            __('fieldops::resource.map_panel.eyebrow'),
            __('fieldops::resource.map_panel.rail_title'),
            __('fieldops::resource.map_panel.no_location'),
            __('fieldops::resource.map_panel.state_pinned'),
            __('fieldops::resource.map_panel.state_unmapped'),
        ];

        $screens = [
            "/complexes/{$complex->id}" => [
                ...$panel,
                __('fieldops::resource.complexes.map.panel_subtitle'),
                __('fieldops::resource.map_panel.types.complex'),
                __('fieldops::resource.map_panel.types.terrain'),
                __('fieldops::resource.map_panel.types.electrical-board'),
            ],
            "/complexes/{$complex->id}/edit" => [
                __('fieldops::resource.complexes.map.title'),
                __('fieldops::resource.complexes.map.description'),
                __('fieldops::resource.complexes.map.footer_sync'),
                __('fieldops::resource.complexes.map.footer_move'),
            ],
            "/terrains/{$terrain->id}" => [
                __('fieldops::resource.terrains.map.panel_title'),
                __('fieldops::resource.terrains.map.panel_subtitle'),
                __('fieldops::resource.map_panel.types.terrain'),
            ],
            "/terrains/{$terrain->id}/edit" => [
                __('fieldops::resource.terrains.map.title'),
                __('fieldops::resource.terrains.map.description'),
                __('fieldops::resource.terrains.map.footer_sync'),
                __('fieldops::resource.terrains.map.footer_move'),
            ],
            "/structures/{$structure->id}" => [
                ...$panel,
                __('fieldops::resource.structures.map.panel_title'),
                __('fieldops::resource.structures.map.panel_subtitle'),
                __('fieldops::resource.map_panel.types.structure'),
            ],
            '/structures/create?terrain_ids%5B0%5D='.$terrain->id => [
                __('fieldops::resource.structures.map.title'),
                __('fieldops::resource.structures.map.description'),
                __('fieldops::resource.structures.map.footer_sync'),
                __('fieldops::resource.structures.map.footer_move'),
            ],
            "/electrical-boards/{$board->id}" => [
                __('fieldops::resource.electrical_boards.map.panel_subtitle'),
            ],
        ];

        foreach ($screens as $url => $texts) {
            $response = $this->withHeader('Accept-Language', $locale)->get($url)->assertOk();

            foreach ($texts as $text) {
                $response->assertSee($text);
            }
        }
    }

    #[DataProvider('locales')]
    public function test_the_empty_map_states_are_translated(string $locale): void
    {
        $this->actAsSuperAdmin();
        app()->setLocale($locale);

        $terrain = Terrain::factory()->create(['lat' => null, 'lng' => null]);
        $structure = Structure::factory()->create(['lat' => null, 'lng' => null]);
        $board = ElectricalBoard::factory()->create(['lat' => null, 'lng' => null]);
        $emptyTitle = __('fieldops::resource.map_panel.empty_title');

        $this->withHeader('Accept-Language', $locale)->get("/terrains/{$terrain->id}")
            ->assertOk()
            ->assertSee($emptyTitle)
            ->assertSee(__('fieldops::resource.terrains.map.panel_empty_description'));
        $this->withHeader('Accept-Language', $locale)->get("/structures/{$structure->id}")
            ->assertOk()
            ->assertSee($emptyTitle)
            ->assertSee(__('fieldops::resource.structures.map.panel_empty_description'));
        $this->withHeader('Accept-Language', $locale)->get("/electrical-boards/{$board->id}")
            ->assertOk()
            ->assertSee($emptyTitle)
            ->assertSee(__('fieldops::resource.electrical_boards.map.panel_empty_description'));
    }

    public function test_the_guide_fallback_title_is_lightatlas_and_the_slug_is_unchanged(): void
    {
        $directory = sys_get_temp_dir().'/lightatlas-a1-guide-'.bin2hex(random_bytes(4));
        mkdir($directory);
        // A guide without title and navigation label: the page falls back to its module name.
        file_put_contents($directory.'/en.md', "---\nmodule: FieldOps\n---\n## Overview {#overview}\n\nText.\n");

        try {
            $page = new class($directory) extends FieldOpsDocumentation
            {
                public static string $fixtureDirectory = '';

                public function __construct(string $directory)
                {
                    static::$fixtureDirectory = $directory;
                }

                public static function guideDirectory(): string
                {
                    return static::$fixtureDirectory;
                }
            };

            $this->assertSame('LightAtlas', $page::getNavigationLabel());
            $this->assertSame('LightAtlas', $page->getTitle());
        } finally {
            @unlink($directory.'/en.md');
            @rmdir($directory);
        }

        $this->assertSame('documentation/field-ops', FieldOpsDocumentation::getSlug());
        $this->assertSame('FieldOps', FieldOpsDocumentation::module());
    }
}

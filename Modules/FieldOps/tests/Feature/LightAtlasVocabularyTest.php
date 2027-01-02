<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceRequestStatus;
use Modules\FieldOps\Filament\Pages\MyWorkOrders;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenancePlan;
use Modules\FieldOps\Models\FoMaintenanceRecord;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 022 part A, slice A3 (CLA-934): every visible text of the module uses the 022 vocabulary
 * (Site/Field/Pole/Frame/Luminaire/Electrical board/Request/Protection…) in en/nl/fr/de.
 * Only lang VALUES change: keys, routes, permissions and the API stay as they were.
 */
class LightAtlasVocabularyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Old words per locale, matched case-insensitively. Some are plural variants of the words the
     * 022 table replaces (the plain word would not match «Tableaux électriques» or
     * «Elektrische borden»).
     *
     * «Complex», «Terrain» and «Structure» (en), «Structure» (fr) are old in that language only:
     * nl keeps «Complex»/«Terrein» and fr «Terrain» — they ARE the 022 words there.
     */
    private const OLD_WORDS = [
        'en' => ['Complex', 'Terrain', 'Structure', 'Luminaire frame', 'Safety type', 'Service request'],
        'nl' => ['Structuur', 'Structuren', 'Verlichtingsframe', 'Elektrisch bord', 'Elektrische borden', 'Servicemelding', 'Veiligheidstype'],
        'fr' => ['Structure', 'Tableau électrique', 'Tableaux électriques', 'Cadre d\'éclairage', 'Cadres d\'éclairage', 'Cadre d’éclairage', 'Demande de service', 'Demandes de service'],
        'de' => ['Spielfeld', 'Struktur', 'Leuchtenrahmen', 'Serviceanfrage', 'Sicherheitsart'],
    ];

    /**
     * The 022 table (and the catalog names that follow the existing pattern, S18(4)).
     *
     * @var array<string, array<string, string>> key => locale => expected value
     */
    private const VOCABULARY = [
        'complexes.model_label' => ['en' => 'Site', 'nl' => 'Complex', 'fr' => 'Complexe', 'de' => 'Anlage'],
        'complexes.plural_label' => ['en' => 'Sites', 'nl' => 'Complexen', 'fr' => 'Complexes', 'de' => 'Anlagen'],
        'complexes.navigation' => ['en' => 'Sites', 'nl' => 'Complexen', 'fr' => 'Complexes', 'de' => 'Anlagen'],
        'terrains.model_label' => ['en' => 'Field', 'nl' => 'Terrein', 'fr' => 'Terrain', 'de' => 'Platz'],
        'terrains.plural_label' => ['en' => 'Fields', 'nl' => 'Terreinen', 'fr' => 'Terrains', 'de' => 'Plätze'],
        'terrains.navigation' => ['en' => 'Fields', 'nl' => 'Terreinen', 'fr' => 'Terrains', 'de' => 'Plätze'],
        'structures.model_label' => ['en' => 'Pole', 'nl' => 'Mast', 'fr' => 'Mât', 'de' => 'Mast'],
        'structures.plural_label' => ['en' => 'Poles', 'nl' => 'Masten', 'fr' => 'Mâts', 'de' => 'Masten'],
        'structures.navigation' => ['en' => 'Poles', 'nl' => 'Masten', 'fr' => 'Mâts', 'de' => 'Masten'],
        'luminaire_frames.model_label' => ['en' => 'Frame', 'nl' => 'Rek', 'fr' => 'Cadre', 'de' => 'Rahmen'],
        'luminaire_frames.plural_label' => ['en' => 'Frames', 'nl' => 'Rekken', 'fr' => 'Cadres', 'de' => 'Rahmen'],
        'luminaire_frames.navigation' => ['en' => 'Frames', 'nl' => 'Rekken', 'fr' => 'Cadres', 'de' => 'Rahmen'],
        'luminaires.model_label' => ['en' => 'Luminaire', 'nl' => 'Armatuur', 'fr' => 'Luminaire', 'de' => 'Leuchte'],
        'luminaires.plural_label' => ['en' => 'Luminaires', 'nl' => 'Armaturen', 'fr' => 'Luminaires', 'de' => 'Leuchten'],
        'electrical_boards.model_label' => ['en' => 'Electrical board', 'nl' => 'Elektrische kast', 'fr' => 'Armoire électrique', 'de' => 'Schaltschrank'],
        'electrical_boards.plural_label' => ['en' => 'Electrical boards', 'nl' => 'Elektrische kasten', 'fr' => 'Armoires électriques', 'de' => 'Schaltschränke'],
        'electrical_boards.navigation' => ['en' => 'Electrical boards', 'nl' => 'Elektrische kasten', 'fr' => 'Armoires électriques', 'de' => 'Schaltschränke'],
        'maintenance_requests.model_label' => ['en' => 'Request', 'nl' => 'Melding', 'fr' => 'Demande', 'de' => 'Meldung'],
        'maintenance_requests.plural_model_label' => ['en' => 'Requests', 'nl' => 'Meldingen', 'fr' => 'Demandes', 'de' => 'Meldungen'],
        'maintenance_requests.navigation_label' => ['en' => 'Requests', 'nl' => 'Meldingen', 'fr' => 'Demandes', 'de' => 'Meldungen'],
        'structures.fields.safety_type' => ['en' => 'Protection type', 'nl' => 'Beveiligingstype', 'fr' => 'Type de sécurité', 'de' => 'Absicherungstyp'],
        'complexes.location_state.approximate' => ['en' => 'Approximate location', 'nl' => 'Geschatte locatie', 'fr' => 'Position approximative', 'de' => 'Ungefähre Position'],
        'complexes.location_state.to_locate' => ['en' => 'To locate', 'nl' => 'Te lokaliseren', 'fr' => 'À localiser', 'de' => 'Zu verorten'],
        'map_panel.types.complex' => ['en' => 'Site', 'nl' => 'Complex', 'fr' => 'Complexe', 'de' => 'Anlage'],
        'map_panel.types.terrain' => ['en' => 'Field', 'nl' => 'Terrein', 'fr' => 'Terrain', 'de' => 'Platz'],
        'map_panel.types.structure' => ['en' => 'Pole', 'nl' => 'Mast', 'fr' => 'Mât', 'de' => 'Mast'],
        'map_panel.types.electrical-board' => ['en' => 'Electrical board', 'nl' => 'Elektrische kast', 'fr' => 'Armoire électrique', 'de' => 'Schaltschrank'],
        // Catalog names follow the existing «…types» pattern (S18(4)): «Masttypen», not «Soorten masten».
        'catalogs.terrain_types' => ['en' => 'Field types', 'nl' => 'Terreintypen', 'fr' => 'Types de terrain', 'de' => 'Platztypen'],
        'catalogs.structure_types' => ['en' => 'Pole types', 'nl' => 'Masttypen', 'fr' => 'Types de mât', 'de' => 'Masttypen'],
        'catalogs.safety_types' => ['en' => 'Protection types', 'nl' => 'Beveiligingstypen', 'fr' => 'Types de sécurité', 'de' => 'Absicherungstypen'],
        'catalogs.electrical_board_types' => ['en' => 'Electrical board types', 'nl' => 'Elektrische kasttypen', 'fr' => 'Types d\'armoire électrique', 'de' => 'Schaltschranktypen'],
        'catalogs.frame_types' => ['en' => 'Frame types', 'nl' => 'Rektypen', 'fr' => 'Types de cadre', 'de' => 'Rahmentypen'],
        'catalogs.luminaire_types' => ['en' => 'Luminaire types', 'nl' => 'Armatuurtypen', 'fr' => 'Types de luminaire', 'de' => 'Leuchtentypen'],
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

    /** @return array<string, array{0: string, 1: string, 2: string}> one case per vocabulary entry and locale */
    public static function vocabulary(): array
    {
        $cases = [];

        foreach (self::VOCABULARY as $key => $values) {
            foreach ($values as $locale => $expected) {
                $cases["{$locale} {$key}"] = [$locale, $key, $expected];
            }
        }

        return $cases;
    }

    #[DataProvider('vocabulary')]
    public function test_the_vocabulary_table_is_used_for_labels_and_catalog_names(string $locale, string $key, string $expected): void
    {
        app()->setLocale($locale);

        $this->assertSame($expected, __("fieldops::resource.{$key}"), "{$key} in {$locale}");
    }

    #[DataProvider('locales')]
    public function test_no_old_word_is_left_in_the_module_lang_values(string $locale): void
    {
        app()->setLocale($locale);

        $problems = [];

        foreach (Arr::dot((array) trans('fieldops::resource')) as $key => $value) {
            foreach (self::OLD_WORDS[$locale] as $word) {
                if (is_string($value) && mb_stripos($value, $word) !== false) {
                    $problems[] = "{$locale} {$key} keeps «{$word}»: {$value}";
                }
            }
        }

        $this->assertSame([], $problems);
    }

    #[DataProvider('locales')]
    public function test_the_plural_forms_read_right_with_the_new_words(string $locale): void
    {
        app()->setLocale($locale);

        $expected = [
            'en' => [1 => '1 Field', 2 => '2 Fields'],
            'nl' => [1 => '1 Terrein', 2 => '2 Terreinen'],
            'fr' => [1 => '1 Terrain', 2 => '2 Terrains'],
            'de' => [1 => '1 Platz', 2 => '2 Plätze'],
        ];

        foreach ($expected[$locale] as $count => $text) {
            $this->assertSame($text, trans_choice('fieldops::resource.complexes.equipment.fields', $count, ['count' => $count]));
        }

        $poles = ['en' => '2 Poles', 'nl' => '2 Masten', 'fr' => '2 Mâts', 'de' => '2 Masten'];
        $this->assertSame($poles[$locale], trans_choice('fieldops::resource.complexes.equipment.poles', 2, ['count' => 2]));

        $boards = ['en' => '2 Electrical boards', 'nl' => '2 Elektrische kasten', 'fr' => '2 Armoires électriques', 'de' => '2 Schaltschränke'];
        $this->assertSame($boards[$locale], trans_choice('fieldops::resource.complexes.equipment.electrical_boards', 2, ['count' => 2]));
    }

    #[DataProvider('locales')]
    public function test_the_module_name_is_lightatlas_in_the_intelligence_texts(string $locale): void
    {
        app()->setLocale($locale);

        $this->assertSame('LightAtlas', __('intelligence::ai_providers.modules.fieldops'));

        $description = __('intelligence::mirror_sync.description');
        $this->assertStringContainsString('LightAtlas', $description);

        foreach (['FieldOps', 'Field Operations', 'Feldeinsatz', 'Veldoperaties', 'Opérations terrain'] as $old) {
            $this->assertStringNotContainsString($old, __('intelligence::ai_providers.modules.fieldops'), $locale);
            $this->assertStringNotContainsString($old, $description, $locale);
        }
    }

    /**
     * Resource classes of the module, read from the panel registry snapshot.
     *
     * @return list<class-string>
     */
    private function fieldOpsResources(): array
    {
        $snapshot = (string) file_get_contents(base_path('tests/Feature/ClaesenBaseline/snapshots/panel-registry.txt'));

        preg_match_all('/^resource (Modules\\\\FieldOps\\\\\S+) \|/m', $snapshot, $matches);

        $this->assertNotEmpty($matches[1], 'no FieldOps resources found in the panel-registry snapshot');

        return $matches[1];
    }

    private function recordFor(string $model): Model
    {
        if ($model === FoMaintenanceRequest::class) {
            return FoMaintenanceRequest::query()->create([
                'client_id' => FoClient::factory()->create()->id,
                'status' => MaintenanceRequestStatus::RECEIVED,
                'description' => 'Lamp out',
                'maintainable_type' => ElectricalBoard::class,
                'maintainable_id' => ElectricalBoard::factory()->create()->id,
            ]);
        }

        // Reuse the maintenance type a previous resource may already have created (unique code).
        $typeId = static fn (): int => (FoMaintenanceType::query()->first() ?? FoMaintenanceType::factory()->create())->id;

        if ($model === FoMaintenanceRecord::class) {
            return FoMaintenanceRecord::factory()
                ->forMaintainable(Luminaire::factory()->create())
                ->create(['fo_maintenance_type_id' => $typeId()]);
        }

        if (in_array($model, [FoMaintenancePlan::class, FoMaintenanceWorkOrder::class], true)) {
            return $model::query()->first() ?? $model::factory()->create(['fo_maintenance_type_id' => $typeId()]);
        }

        return $model::query()->first() ?? $model::factory()->create();
    }

    /**
     * What a person reads: without scripts and styles, plus the attributes that show text
     * (placeholders, tooltips, aria labels). Livewire snapshots carry PHP class names such as
     * Modules\FieldOps\Models\Complex that never reach the screen.
     */
    private function visibleText(string $html): string
    {
        $html = (string) preg_replace('#<(script|style)\b.*?</\1>#si', ' ', $html);

        preg_match_all('/\s(?:placeholder|title|aria-label|alt)="([^"]*)"/i', $html, $attributes);

        $text = html_entity_decode(strip_tags($html).' '.implode(' ', $attributes[1]), ENT_QUOTES | ENT_HTML5);

        // Complex names are data: the factory appends «Complex» to them, which is not screen vocabulary.
        return str_replace(Complex::query()->pluck('name')->filter()->all(), ' ', $text);
    }

    /** @return list<string> each old word found, with the text around it */
    private function oldWordsIn(string $text, string $locale): array
    {
        $found = [];

        foreach (self::OLD_WORDS[$locale] as $word) {
            $position = mb_stripos($text, $word);

            if ($position !== false) {
                $around = preg_replace('/\s+/', ' ', mb_substr($text, max(0, $position - 60), 140));
                $found[] = "«{$word}» in «…{$around}…»";
            }
        }

        return $found;
    }

    /**
     * Logs in as a back-office user and seeds one record per resource of the module.
     *
     * @return array{0: array<class-string, Model|null>, 1: Complex} record per resource (null when it has no view/edit page), and the parent complex
     */
    private function seedModule(string $locale): array
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        app()->setLocale($locale);

        // Neutral name, so that data never looks like an old word. It is also the parent a new
        // electrical board must be created from (/electrical-boards/create?complex_id=…).
        $parent = Complex::factory()->create(['name' => 'Sporthal Noord']);
        $records = [];

        foreach ($this->fieldOpsResources() as $resource) {
            $pages = array_keys($resource::getPages());
            $records[$resource] = array_intersect(['view', 'edit'], $pages) !== [] ? $this->recordFor($resource::getModel()) : null;
        }

        return [$records, $parent];
    }

    #[DataProvider('locales')]
    public function test_the_pages_of_the_module_carry_no_old_word(string $locale): void
    {
        [$records, $parent] = $this->seedModule($locale);

        $problems = [];
        $checked = 0;

        foreach ($records as $resource => $record) {
            $pages = array_keys($resource::getPages());
            $urls = [];

            // Only the pages this user may open: a page the resource does not offer (for example
            // «create» of a resource that is only filled from a parent record) is not a screen.
            if (in_array('index', $pages, true)) {
                $urls[] = $resource::getUrl('index');
            }

            if (in_array('create', $pages, true) && $resource::canCreate()) {
                $urls[] = $resource::getUrl('create', ['complex_id' => $parent->id]);
            }

            if (in_array('view', $pages, true) && $resource::canView($record)) {
                $urls[] = $resource::getUrl('view', ['record' => $record]);
            }

            if (in_array('edit', $pages, true) && $resource::canEdit($record)) {
                $urls[] = $resource::getUrl('edit', ['record' => $record]);
            }

            foreach ($urls as $url) {
                $response = $this->withHeader('Accept-Language', $locale)->get($url);
                $this->assertSame(200, $response->getStatusCode(), "{$url} [{$locale}]");
                $checked++;

                foreach ($this->oldWordsIn($this->visibleText((string) $response->getContent()), $locale) as $word) {
                    $problems[] = "{$url} [{$locale}] shows {$word}";
                }
            }
        }

        // «My work orders» is the technician's page: the back-office user above cannot open it.
        Role::firstOrCreate(['name' => 'technician', 'guard_name' => 'web']);
        $technician = User::factory()->create();
        $technician->assignRole('technician');
        $this->actingAs($technician);
        $checked++;

        foreach ($this->oldWordsIn($this->visibleText(Livewire::test(MyWorkOrders::class)->html()), $locale) as $word) {
            $problems[] = "MyWorkOrders [{$locale}] shows {$word}";
        }

        $this->assertGreaterThan(30, $checked, 'the language check rendered too few pages');
        $this->assertSame([], array_values(array_unique($problems)));
    }

    /**
     * Relation managers load lazily on the view/edit pages, so they are rendered on their own
     * (their tables, filters and empty states).
     */
    #[DataProvider('locales')]
    public function test_the_relation_managers_of_the_module_carry_no_old_word(string $locale): void
    {
        [$records] = $this->seedModule($locale);

        $problems = [];
        $checked = 0;

        foreach ($records as $resource => $record) {
            $pages = $resource::getPages();

            foreach ($resource::getRelations() as $manager) {
                $pageClass = $pages[isset($pages['view']) ? 'view' : 'edit']->getPage();
                $html = Livewire::test($manager, ['ownerRecord' => $record, 'pageClass' => $pageClass])->html();
                $checked++;

                foreach ($this->oldWordsIn($this->visibleText($html), $locale) as $word) {
                    $problems[] = "{$manager} [{$locale}] shows {$word}";
                }
            }
        }

        $this->assertGreaterThan(5, $checked, 'the language check rendered too few relation managers');
        $this->assertSame([], array_values(array_unique($problems)));
    }
}

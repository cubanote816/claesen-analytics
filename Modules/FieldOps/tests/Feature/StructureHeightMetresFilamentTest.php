<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\ElectricalBoards\Pages\ViewElectricalBoard;
use Modules\FieldOps\Filament\Resources\Structures\Pages\CreateStructure;
use Modules\FieldOps\Filament\Resources\Structures\Pages\EditStructure;
use Modules\FieldOps\Filament\Resources\Structures\Pages\ListStructures;
use Modules\FieldOps\Filament\Resources\Structures\Pages\ViewStructure;
use Modules\FieldOps\Filament\Resources\Terrains\Pages\ViewTerrain;
use Modules\FieldOps\Filament\Resources\Terrains\RelationManagers\StructuresRelationManager;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\StructureType;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 022 A2 (CLA-934): the backoffice asks for and shows the pole height in metres; the database keeps height_cm.
 */
class StructureHeightMetresFilamentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function locales(): array
    {
        return [
            'nl' => ['nl', '18,5 m'],
            'fr' => ['fr', '18,5 m'],
            'de' => ['de', '18,5 m'],
            'en' => ['en', '18.5 m'],
        ];
    }

    private function createWithHeight(mixed $metres): \Livewire\Features\SupportTesting\Testable
    {
        $terrain = Terrain::factory()->create(['lat' => 51.164145, 'lng' => 5.163746]);

        return Livewire::test(CreateStructure::class)
            ->set('terrainIds', [$terrain->id])
            ->set('data.structure_type_id', StructureType::factory()->create()->id)
            ->set('data.height_m', $metres)
            ->set('data.lat', 51.1)
            ->set('data.lng', 5.1)
            ->call('create');
    }

    #[DataProvider('acceptedHeights')]
    public function test_the_create_form_takes_the_height_in_metres(string $typed, int $storedCm, int $legacyMetres): void
    {
        $this->createWithHeight($typed)->assertHasNoFormErrors();

        $this->assertDatabaseCount('fo_structures', 1);
        $this->assertDatabaseHas('fo_structures', ['height_cm' => $storedCm, 'height' => $legacyMetres]);
    }

    /**
     * @return array<string, array{string, int, int}>
     */
    public static function acceptedHeights(): array
    {
        return [
            'comma' => ['18,5', 1850, 19],
            'dot' => ['18.5', 1850, 19],
            'two decimals' => ['18,55', 1855, 19],
            'whole metres' => ['9', 900, 9],
            'minimum' => ['3', 300, 3],
            'maximum' => ['80', 8000, 80],
        ];
    }

    #[DataProvider('rejectedHeights')]
    public function test_the_create_form_rejects_a_height_out_of_range_or_too_precise(string $typed, string $message): void
    {
        app()->setLocale('en');

        $this->createWithHeight($typed)
            ->assertHasFormErrors(['height_m'])
            ->assertSee($message)
            ->assertNotDispatched('fieldops-structure-location-clear');

        $this->assertDatabaseCount('fo_structures', 0);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rejectedHeights(): array
    {
        return [
            'just under 3 m' => ['2.99', 'The height must be between 3 and 80 metres.'],
            'just over 80 m' => ['80.01', 'The height must be between 3 and 80 metres.'],
            'three decimals' => ['18.555', 'The height can have at most 2 decimals (for example 18.5 or 18.55).'],
            'not a number' => ['tall', 'Enter the height in metres, for example 18.5.'],
        ];
    }

    public function test_the_rejection_messages_exist_in_every_language(): void
    {
        foreach (['nl', 'en', 'fr', 'de'] as $locale) {
            app()->setLocale($locale);

            foreach (['height_invalid', 'height_decimals', 'height_range'] as $key) {
                $this->assertNotSame(
                    "fieldops::resource.structures.validation.{$key}",
                    __("fieldops::resource.structures.validation.{$key}", ['min' => 3, 'max' => 80]),
                    "{$locale}: {$key}",
                );
            }
        }
    }

    public function test_the_height_label_names_the_unit_in_every_language(): void
    {
        $expected = ['en' => 'Height (m)', 'nl' => 'Hoogte (m)', 'fr' => 'Hauteur (m)', 'de' => 'Höhe (m)'];

        foreach ($expected as $locale => $label) {
            app()->setLocale($locale);
            $this->assertSame($label, __('fieldops::resource.structures.fields.height'));
        }
    }

    public function test_the_height_is_optional(): void
    {
        $this->createWithHeight(null)->assertHasNoFormErrors();

        $this->assertDatabaseHas('fo_structures', ['height_cm' => null, 'height' => null]);
    }

    public function test_a_rejected_edit_leaves_the_stored_height_alone(): void
    {
        $structure = Structure::factory()->create(['height_cm' => 1850, 'height' => 19]);

        Livewire::test(EditStructure::class, ['record' => $structure->getRouteKey()])
            ->set('data.height_m', '80.01')
            ->call('save')
            ->assertHasFormErrors(['height_m']);

        Livewire::test(EditStructure::class, ['record' => $structure->getRouteKey()])
            ->set('data.height_m', '18.555')
            ->call('save')
            ->assertHasFormErrors(['height_m']);

        $structure->refresh();
        $this->assertSame(1850, $structure->height_cm);
        $this->assertSame(19, $structure->height);
    }

    #[DataProvider('editFormValues')]
    public function test_the_edit_form_shows_the_stored_height_in_metres(string $locale, string $expected): void
    {
        app()->setLocale($locale);
        $structure = Structure::factory()->create(['height_cm' => 1850, 'height' => 19]);

        Livewire::test(EditStructure::class, ['record' => $structure->getRouteKey()])
            ->assertSet('data.height_m', $expected);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function editFormValues(): array
    {
        return ['nl' => ['nl', '18,5'], 'fr' => ['fr', '18,5'], 'de' => ['de', '18,5'], 'en' => ['en', '18.5']];
    }

    public function test_saving_the_edit_form_writes_centimetres(): void
    {
        app()->setLocale('nl');
        $structure = Structure::factory()->create(['height_cm' => 1850, 'height' => 19]);

        Livewire::test(EditStructure::class, ['record' => $structure->getRouteKey()])
            ->set('data.height_m', '21,25')
            ->call('save')
            ->assertHasNoFormErrors();

        $structure->refresh();
        $this->assertSame(2125, $structure->height_cm);
        $this->assertSame(21, $structure->height);

        Livewire::test(EditStructure::class, ['record' => $structure->getRouteKey()])
            ->assertSet('data.height_m', '21,25');
    }

    public function test_saving_the_edit_form_unchanged_keeps_the_height(): void
    {
        app()->setLocale('nl');
        $structure = Structure::factory()->create(['height_cm' => 1850, 'height' => 19]);

        Livewire::test(EditStructure::class, ['record' => $structure->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1850, $structure->refresh()->height_cm);
    }

    #[DataProvider('locales')]
    public function test_the_structure_header_and_the_map_line_show_metres(string $locale, string $expected): void
    {
        app()->setLocale($locale);
        $structure = Structure::factory()->create(['height_cm' => 1850, 'height' => 19, 'lat' => 51.1, 'lng' => 5.1]);

        Livewire::test(ViewStructure::class, ['record' => $structure->getRouteKey()])
            ->assertSee($expected)
            ->assertDontSee('1850');
    }

    #[DataProvider('locales')]
    public function test_the_structures_table_shows_metres(string $locale, string $expected): void
    {
        app()->setLocale($locale);
        Structure::factory()->create(['height_cm' => 1850, 'height' => 19]);

        Livewire::test(ListStructures::class)
            ->assertSee($expected)
            ->assertDontSee('1850');
    }

    #[DataProvider('locales')]
    public function test_the_terrain_page_shows_the_structure_height_from_centimetres(string $locale, string $expected): void
    {
        app()->setLocale($locale);
        $terrain = Terrain::factory()->create();
        // The old rounded column says 19; the real height is 18,5 m.
        $structure = Structure::factory()->create(['height_cm' => 1850, 'height' => 19]);
        $structure->terrains()->attach($terrain->id);

        Livewire::test(ViewTerrain::class, ['record' => $terrain->getRouteKey()])
            ->assertSee($expected)
            ->assertDontSee('19m');
    }

    #[DataProvider('locales')]
    public function test_the_terrain_structures_table_shows_metres_from_centimetres(string $locale, string $expected): void
    {
        app()->setLocale($locale);
        $terrain = Terrain::factory()->create();
        $structure = Structure::factory()->create(['height_cm' => 1850, 'height' => 19]);
        $structure->terrains()->attach($terrain->id);

        Livewire::test(StructuresRelationManager::class, [
            'ownerRecord' => $terrain,
            'pageClass' => ViewTerrain::class,
        ])
            ->assertSee($expected)
            ->assertDontSee('19 cm');
    }

    #[DataProvider('locales')]
    public function test_the_electrical_board_page_shows_the_structure_height_from_centimetres(string $locale, string $expected): void
    {
        app()->setLocale($locale);
        $board = ElectricalBoard::factory()->create();
        $structure = Structure::factory()->create(['height_cm' => 1850, 'height' => 19]);
        $board->structures()->attach($structure->id);

        Livewire::test(ViewElectricalBoard::class, ['record' => $board->getRouteKey()])
            ->assertSee($expected)
            ->assertDontSee('19m');
    }

    public function test_a_structure_without_height_shows_no_height_line(): void
    {
        app()->setLocale('en');
        $terrain = Terrain::factory()->create();
        $structure = Structure::factory()->create(['height_cm' => null, 'height' => null]);
        $structure->terrains()->attach($terrain->id);

        Livewire::test(ViewTerrain::class, ['record' => $terrain->getRouteKey()])
            ->assertDontSee('Height');
    }
}

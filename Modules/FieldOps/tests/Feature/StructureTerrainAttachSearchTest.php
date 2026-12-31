<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\Structures\Pages\ViewStructure;
use Modules\FieldOps\Filament\Resources\Structures\RelationManagers\TerrainsRelationManager;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-919: the terrain attach search of a structure only looked at the Dutch name, so a field named
 * only in another language could not be found. It now searches every name translation (nl, en, fr,
 * de), case-insensitively, inside the same complex as before.
 */
class StructureTerrainAttachSearchTest extends TestCase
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
    }

    /** @return iterable<string, array{string}> */
    public static function surfaces(): iterable
    {
        yield 'relation manager' => ['relation_manager'];
        yield 'view page' => ['view_page'];
    }

    /**
     * Runs the search of the attach select with $term and returns the matching terrain ids => labels.
     *
     * @return array<int, string>
     */
    private function search(string $surface, Structure $structure, string $term): array
    {
        if ($surface === 'relation_manager') {
            $instance = Livewire::test(TerrainsRelationManager::class, [
                'ownerRecord' => $structure,
                'pageClass' => ViewStructure::class,
            ])->instance();

            $action = $instance->getTable()->getAction('attach');
            $this->assertNotNull($action, 'The attach action was not found on the relation manager table');
            $select = $action->getRecordSelect();
        } else {
            $component = Livewire::test(ViewStructure::class, ['record' => $structure->getKey()])
                ->mountAction('attachTerrain');
            $instance = $component->instance();
            $schema = (new \ReflectionMethod($instance, 'getMountedActionSchema'))->invoke($instance);

            $select = collect($schema?->getFlatComponents() ?? [])
                ->first(fn ($c) => $c instanceof Select && $c->getName() === 'recordId');
            $this->assertNotNull($select, 'The attach select was not found on the view page');
        }

        return $select->getSearchResults($term);
    }

    private function structureWithComplex(Complex $complex): Structure
    {
        return Structure::factory()->create(['complex_id' => $complex->id]);
    }

    /** @param  array<string, string>  $name */
    private function terrain(Complex $complex, array $name): Terrain
    {
        return Terrain::factory()->create(['complex_id' => $complex->id, 'name' => $name]);
    }

    #[DataProvider('surfaces')]
    public function test_a_terrain_named_only_in_english_is_found_by_an_english_term(string $surface): void
    {
        $complex = Complex::factory()->create();
        $structure = $this->structureWithComplex($complex);
        $terrain = $this->terrain($complex, ['en' => 'Riverside pitch']);
        $this->terrain($complex, ['nl' => 'Andere velden']);

        $results = $this->search($surface, $structure, 'riverside');

        $this->assertSame([$terrain->id], array_keys($results));
    }

    #[DataProvider('surfaces')]
    public function test_a_terrain_named_only_in_french_is_found_by_a_french_term(string $surface): void
    {
        $complex = Complex::factory()->create();
        $structure = $this->structureWithComplex($complex);
        $terrain = $this->terrain($complex, ['fr' => 'Terrain du château']);

        $this->assertSame([$terrain->id], array_keys($this->search($surface, $structure, 'château')));
    }

    #[DataProvider('surfaces')]
    public function test_a_terrain_named_only_in_german_is_found_by_a_german_term(string $surface): void
    {
        $complex = Complex::factory()->create();
        $structure = $this->structureWithComplex($complex);
        $terrain = $this->terrain($complex, ['de' => 'Sportplatz Nord']);

        $this->assertSame([$terrain->id], array_keys($this->search($surface, $structure, 'sportplatz')));
    }

    #[DataProvider('surfaces')]
    public function test_a_terrain_named_in_dutch_is_still_found(string $surface): void
    {
        $complex = Complex::factory()->create();
        $structure = $this->structureWithComplex($complex);
        $terrain = $this->terrain($complex, ['nl' => 'Voetbalveld Zuid', 'en' => 'South football field']);

        $this->assertSame([$terrain->id], array_keys($this->search($surface, $structure, 'voetbal')));
    }

    #[DataProvider('surfaces')]
    public function test_a_dutch_term_with_the_same_case_is_still_found(string $surface): void
    {
        $complex = Complex::factory()->create();
        $structure = $this->structureWithComplex($complex);
        $terrain = $this->terrain($complex, ['nl' => 'Voetbalveld Zuid', 'en' => 'South football field']);

        $this->assertSame([$terrain->id], array_keys($this->search($surface, $structure, 'Voetbal')));
    }

    #[DataProvider('surfaces')]
    public function test_the_search_is_case_insensitive(string $surface): void
    {
        $complex = Complex::factory()->create();
        $structure = $this->structureWithComplex($complex);
        $dutch = $this->terrain($complex, ['nl' => 'Voetbalveld Zuid']);
        $english = $this->terrain($complex, ['en' => 'Riverside pitch']);

        $this->assertSame([$dutch->id], array_keys($this->search($surface, $structure, 'VOETBALVELD')));
        $this->assertSame([$english->id], array_keys($this->search($surface, $structure, 'RIVERSIDE')));
    }

    #[DataProvider('surfaces')]
    public function test_a_term_matching_nothing_returns_nothing(string $surface): void
    {
        $complex = Complex::factory()->create();
        $structure = $this->structureWithComplex($complex);
        $this->terrain($complex, ['nl' => 'Voetbalveld', 'en' => 'Football field', 'fr' => 'Terrain', 'de' => 'Sportplatz']);

        $this->assertSame([], $this->search($surface, $structure, 'zzz-no-match'));
    }

    #[DataProvider('surfaces')]
    public function test_the_search_stays_inside_the_complex_of_the_structure(string $surface): void
    {
        $complex = Complex::factory()->create();
        $other = Complex::factory()->create();
        $structure = $this->structureWithComplex($complex);
        $mine = $this->terrain($complex, ['en' => 'Riverside pitch']);
        $this->terrain($other, ['en' => 'Riverside pitch other complex']);

        $this->assertSame([$mine->id], array_keys($this->search($surface, $structure, 'riverside')));
    }

    #[DataProvider('surfaces')]
    public function test_a_structure_without_a_complex_finds_nothing(string $surface): void
    {
        $complex = Complex::factory()->create();
        $structure = Structure::factory()->create(['complex_id' => null]);
        $this->terrain($complex, ['en' => 'Riverside pitch']);

        $this->assertSame([], $this->search($surface, $structure, 'riverside'));
    }

    #[DataProvider('surfaces')]
    public function test_a_structure_without_a_complex_uses_the_complex_of_its_terrain(string $surface): void
    {
        $complex = Complex::factory()->create();
        $structure = Structure::factory()->create(['complex_id' => null]);
        $structure->terrains()->attach($this->terrain($complex, ['nl' => 'Eigen veld'])->id);
        $candidate = $this->terrain($complex, ['fr' => 'Terrain voisin']);

        $this->assertSame([$candidate->id], array_keys($this->search($surface, $structure, 'voisin')));
    }

    #[DataProvider('surfaces')]
    public function test_labels_are_unchanged(string $surface): void
    {
        app()->setLocale('en');
        $complex = Complex::factory()->create();
        $structure = $this->structureWithComplex($complex);
        $withEnglish = $this->terrain($complex, ['nl' => 'Voetbalveld', 'en' => 'Football field']);
        $dutchOnly = $this->terrain($complex, ['nl' => 'Voetbalveld Noord']);

        $this->assertSame(
            [$withEnglish->id => 'Football field', $dutchOnly->id => 'Voetbalveld Noord'],
            $this->search($surface, $structure, 'voetbal'),
        );
    }
}

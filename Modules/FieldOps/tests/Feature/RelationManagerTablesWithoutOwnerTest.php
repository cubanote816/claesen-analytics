<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Tables\Table;
use Modules\FieldOps\Filament\Resources\Complexes\RelationManagers\ElectricalBoardsRelationManager as ComplexElectricalBoards;
use Modules\FieldOps\Filament\Resources\Complexes\RelationManagers\TerrainsRelationManager as ComplexTerrains;
use Modules\FieldOps\Filament\Resources\Structures\RelationManagers\ElectricalBoardsRelationManager as StructureElectricalBoards;
use Modules\FieldOps\Filament\Resources\Structures\RelationManagers\LuminaireFramesRelationManager as StructureLuminaireFrames;
use Modules\FieldOps\Filament\Resources\Terrains\RelationManagers\ElectricalBoardsRelationManager as TerrainElectricalBoards;
use Modules\FieldOps\Filament\Resources\Terrains\RelationManagers\StructuresRelationManager as TerrainStructures;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-751: these relation managers built their "create" URL from the owner record while the table
 * was defined, so the table could not be built before Filament sets the owner (the in-app
 * documentation's action inventory builds tables that way). The URL is now resolved when the
 * button renders, with the same owner and the same result.
 */
class RelationManagerTablesWithoutOwnerTest extends TestCase
{
    /** @return iterable<string, array{class-string}> */
    public static function relationManagers(): iterable
    {
        foreach ([
            ComplexTerrains::class,
            ComplexElectricalBoards::class,
            TerrainElectricalBoards::class,
            TerrainStructures::class,
            StructureElectricalBoards::class,
            StructureLuminaireFrames::class,
        ] as $class) {
            yield class_basename(dirname(str_replace('\\', '/', $class), 2)).' '.class_basename($class) => [$class];
        }
    }

    /** @param  class-string  $class */
    #[DataProvider('relationManagers')]
    public function test_the_table_can_be_built_before_the_owner_is_set(string $class): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $manager = app($class);

        $table = $manager->table(Table::make($manager));

        $this->assertNotEmpty($table->getHeaderActions(), class_basename($class).' lost its header actions');
    }
}

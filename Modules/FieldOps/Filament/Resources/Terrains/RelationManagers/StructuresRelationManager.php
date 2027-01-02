<?php

namespace Modules\FieldOps\Filament\Resources\Terrains\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\DetachAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\FieldOps\Filament\Resources\StructureResource;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Services\FrameTerrainService;
use Modules\FieldOps\Services\StructureHeightSync;

/**
 * Terrain belongsToMany Structure (fo_structure_terrain) — same pivot as
 * Structures\RelationManagers\TerrainsRelationManager, seen from the other side.
 * The terrain page also exposes a create shortcut here so a new structure can
 * be created prelinked to the current terrain.
 */
class StructuresRelationManager extends RelationManager
{
    protected static string $relationship = 'structures';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('fieldops::resource.structures.plural_label');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->structures()->count();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->modelLabel(__('fieldops::resource.structures.model_label'))
            ->pluralModelLabel(__('fieldops::resource.structures.plural_label'))
            // via_terrain: so the Structure page's breadcrumb reflects the terrain the
            // user actually navigated through (Structure<->Terrain is a real M:N).
            ->recordUrl(fn ($record) => StructureResource::getUrl('view', [
                'record' => $record,
                'via_terrain' => $this->getOwnerRecord()->getKey(),
            ]))
            ->columns([
                TextColumn::make('structureType.name')
                    ->label(__('fieldops::resource.structures.fields.structure_type'))
                    ->getStateUsing(fn ($record) => $record->structureType?->getTranslation('name', app()->getLocale(), false)
                        ?: $record->structureType?->getTranslation('name', 'nl', false))
                    ->badge()
                    ->color('info'),
                TextColumn::make('height_cm')
                    ->label(__('fieldops::resource.structures.fields.height'))
                    ->formatStateUsing(fn (mixed $state): ?string => StructureHeightSync::formatMetres(is_numeric($state) ? (int) $state : null)),
            ])
            ->headerActions([
                Action::make('createStructure')
                    ->label(__('fieldops::resource.structures.actions.create'))
                    ->icon('heroicon-m-plus')
                    ->button()
                    ->color('primary')
                    // CLA-751: resolved at render, once Filament has set the owner record.
                    ->url(fn (): string => StructureResource::getUrl('create', [
                        'terrain_ids' => [$this->getOwnerRecord()->getKey()],
                    ])),
            ])
            ->recordActions([
                DetachAction::make()
                    ->after(function (Structure $record): void {
                        $versionBefore = max((int) ($record->version ?? 1), 1);
                        app(FrameTerrainService::class)->clearDetachedTerrainsForStructure($record, [$this->getOwnerRecord()->getKey()]);
                        $record->bumpVersionIfUnchanged($versionBefore);
                    }),
            ]);
    }
}

<?php

namespace Modules\FieldOps\Filament\Resources\Complexes\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\FieldOps\Filament\Resources\TerrainResource;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainType;
use Modules\FieldOps\Support\TranslatedName;

class TerrainsRelationManager extends RelationManager
{
    protected static string $relationship = 'terrains';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('fieldops::resource.terrains.plural_label');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('fieldops::resource.terrains.fields.name'))->schema([
                // Single field in the admin's current locale (app()->getLocale(),
                // set per-request by SetPanelLocale) — HasAiTranslations
                // auto-translates to the other 3 canonical locales on save.
                TextInput::make('name')
                    ->label(__('fieldops::resource.terrains.fields.name'))
                    ->required(),
            ]),
            Select::make('terrain_type_id')
                ->label(__('fieldops::resource.terrains.fields.terrain_type'))
                ->options(TerrainType::all()->mapWithKeys(fn ($t) => [
                    $t->id => $t->getTranslation('type', app()->getLocale(), false) ?: $t->getTranslation('type', 'nl', false),
                ]))
                ->searchable()
                ->nullable(),
            TextInput::make('lat')
                ->label(__('fieldops::resource.terrains.fields.lat'))
                ->numeric()
                ->nullable(),
            TextInput::make('lng')
                ->label(__('fieldops::resource.terrains.fields.lng'))
                ->numeric()
                ->nullable(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->modelLabel(__('fieldops::resource.terrains.model_label'))
            ->pluralModelLabel(__('fieldops::resource.terrains.plural_label'))
            ->recordUrl(fn ($record) => TerrainResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('fieldops::resource.terrains.fields.name'))
                    ->getStateUsing(fn ($record) => TranslatedName::of($record, 'name')
                    )
                    ->searchable(),
                TextColumn::make('terrainType.type')
                    ->label(__('fieldops::resource.terrains.fields.terrain_type'))
                    ->getStateUsing(fn ($record) => $record->terrainType?->getTranslation('type', app()->getLocale(), false)
                        ?: $record->terrainType?->getTranslation('type', 'nl', false)
                    )
                    ->badge()
                    ->color('info'),
                TextColumn::make('structures_count')
                    ->label(__('fieldops::resource.terrains.fields.structures_count'))
                    ->counts('structures')
                    ->sortable(),
                TextColumn::make('archived_at')
                    ->label(__('fieldops::resource.terrains.fields.status'))
                    ->badge()
                    ->getStateUsing(fn (Terrain $record): string => $record->isArchived()
                        ? __('fieldops::resource.terrains.status.archived')
                        : __('fieldops::resource.terrains.status.active'))
                    ->color(fn (Terrain $record): string => $record->isArchived() ? 'warning' : 'success'),
            ])
            ->filters([
                TernaryFilter::make('archived')
                    ->label(__('fieldops::resource.terrains.filters.archived'))
                    ->placeholder(__('fieldops::resource.terrains.filters.all'))
                    ->trueLabel(__('fieldops::resource.terrains.filters.archived_only'))
                    ->falseLabel(__('fieldops::resource.terrains.filters.active_only'))
                    ->default(false)
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('archived_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('archived_at'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->headerActions([
                Action::make('createTerrain')
                    ->label(__('fieldops::resource.terrains.actions.create'))
                    ->icon('heroicon-m-plus')
                    ->button()
                    ->color('primary')
                    // CLA-751: resolved at render, once Filament has set the owner record.
                    ->url(fn (): string => TerrainResource::getUrl('create', [
                        'complex_id' => $this->getOwnerRecord()->getKey(),
                    ])),
            ])
            ->actions([
                EditAction::make(),
                Action::make('archive')
                    ->label(__('fieldops::resource.terrains.actions.archive'))
                    ->icon('heroicon-o-archive-box')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (Terrain $record): bool => ! $record->trashed() && ! $record->isArchived() && (auth()->user()?->can('update', $record) ?? false))
                    ->action(function (Terrain $record): void {
                        Gate::authorize('update', $record);
                        $record->forceFill(['archived_at' => now()])->save();
                    }),
                Action::make('restoreArchive')
                    ->label(__('fieldops::resource.terrains.actions.restore_archive'))
                    ->icon('heroicon-o-archive-box-arrow-down')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Terrain $record): bool => ! $record->trashed() && $record->isArchived() && (auth()->user()?->can('update', $record) ?? false))
                    ->action(function (Terrain $record): void {
                        Gate::authorize('update', $record);
                        $record->forceFill(['archived_at' => null])->save();
                    }),
                DeleteAction::make(),
            ]);
    }
}

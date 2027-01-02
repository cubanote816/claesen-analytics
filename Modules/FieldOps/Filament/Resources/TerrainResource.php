<?php

namespace Modules\FieldOps\Filament\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\FieldOps\Filament\Resources\Terrains\Pages\CreateTerrain;
use Modules\FieldOps\Filament\Resources\Terrains\Pages\EditTerrain;
use Modules\FieldOps\Filament\Resources\Terrains\Pages\ListTerrains;
use Modules\FieldOps\Filament\Resources\Terrains\Pages\ViewTerrain;
use Modules\FieldOps\Filament\Resources\Terrains\RelationManagers\ElectricalBoardsRelationManager;
use Modules\FieldOps\Filament\Resources\Terrains\RelationManagers\StructuresRelationManager;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainType;
use Modules\FieldOps\Services\StructureHeightSync;
use Modules\FieldOps\Support\TranslatedName;

class TerrainResource extends Resource
{
    protected static ?string $model = Terrain::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?int $navigationSort = 3;

    // Terrain never exists without a Complex (fo_terrains.complex_id is NOT NULL) —
    // only reachable navigating from a Complex's Terrains tab, never as a flat sidebar
    // entry. Routes/pages stay registered; this only hides the sidebar item.
    protected static bool $shouldRegisterNavigation = false;

    // CLA-904: Filament's default title reads the `name` attribute, which only knows the
    // current locale and `nl`; a terrain written in another language showed "" (page title,
    // breadcrumb). Use any language that has text before giving up and showing the id.
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        if (! $record instanceof Terrain) {
            return static::getModelLabel();
        }

        return TranslatedName::of($record, 'name') ?? '#'.$record->id;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.field_operations');
    }

    public static function getNavigationLabel(): string
    {
        return __('fieldops::resource.terrains.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('fieldops::resource.terrains.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('fieldops::resource.terrains.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        $locationDefaults = static::resolveLocationDefaultsForRequest();
        $terrainPinVariants = static::resolveTerrainPinVariants();
        $defaultPinVariant = static::resolveTerrainPinVariantForRequest();

        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->extraAttributes(['class' => 'relative z-30'])
                    ->schema([
                        // Single field in the admin's current locale (app()->getLocale(),
                        // set per-request by SetPanelLocale) — HasAiTranslations
                        // auto-translates to the other 3 canonical locales on save.
                        TextInput::make('name')
                            ->label(__('fieldops::resource.terrains.fields.name'))
                            ->required(),
                        Select::make('complex_id')
                            ->label(__('fieldops::resource.terrains.fields.complex'))
                            ->options(Complex::orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (Set $set, $state): void {
                                $location = static::resolveLocationDefaults($state ? (int) $state : null);
                                $set('map_center_lat', $location['lat']);
                                $set('map_center_lng', $location['lng']);
                                $set('lat', $location['lat']);
                                $set('lng', $location['lng']);
                            })
                            ->default(fn () => request()->integer('complex_id') ?: null)
                            ->required(),
                        Select::make('terrain_type_id')
                            ->label(__('fieldops::resource.terrains.fields.terrain_type'))
                            ->options(TerrainType::all()->mapWithKeys(fn ($t) => [
                                $t->id => $t->getTranslation('type', app()->getLocale(), false)
                                    ?: $t->getTranslation('type', 'nl', false),
                            ]))
                            ->searchable()
                            ->extraFieldWrapperAttributes(['class' => 'relative z-50'])
                            ->live()
                            ->afterStateHydrated(function (Set $set, $state): void {
                                $set('terrain_pin_variant', static::resolveTerrainPinVariant($state ? (int) $state : null));
                            })
                            ->afterStateUpdated(function (Set $set, $state): void {
                                $set('terrain_pin_variant', static::resolveTerrainPinVariant($state ? (int) $state : null));
                            })
                            ->nullable(),
                    ])->columns(3),
                Section::make()
                    ->columnSpanFull()
                    ->extraAttributes(['class' => 'relative z-10'])
                    ->schema([
                        Hidden::make('lat')
                            ->default($locationDefaults['lat']),
                        Hidden::make('lng')
                            ->default($locationDefaults['lng']),
                        Hidden::make('map_center_lat')
                            ->dehydrated(false)
                            ->default($locationDefaults['lat']),
                        Hidden::make('map_center_lng')
                            ->dehydrated(false)
                            ->default($locationDefaults['lng']),
                        Hidden::make('terrain_pin_variant')
                            ->dehydrated(false)
                            ->default($defaultPinVariant),
                        ViewField::make('location_map')
                            ->hiddenLabel()
                            ->dehydrated(false)
                            ->view('fieldops::filament.forms.terrain-location-picker')
                            ->viewData([
                                'complexLabel' => $locationDefaults['complex_label'],
                                'defaultLat' => $locationDefaults['lat'],
                                'defaultLng' => $locationDefaults['lng'],
                                'defaultZoom' => $locationDefaults['zoom'],
                                'latInputId' => 'form.lat',
                                'lngInputId' => 'form.lng',
                                'centerLatInputId' => 'form.map_center_lat',
                                'centerLngInputId' => 'form.map_center_lng',
                                'variantInputId' => 'form.terrain_pin_variant',
                                'pinVariants' => $terrainPinVariants,
                                'defaultPinVariant' => $defaultPinVariant,
                            ])
                            ->columnSpanFull(),
                    ])->columns(1),
                Section::make(__('fieldops::resource.media.section_label'))
                    ->columnSpanFull()
                    ->schema([
                        SpatieMediaLibraryFileUpload::make('photos')
                            ->label(__('fieldops::resource.media.photos'))
                            ->collection('photos')
                            ->image()
                            ->multiple()
                            ->maxSize(10240)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp']),
                        SpatieMediaLibraryFileUpload::make('documents')
                            ->label(__('fieldops::resource.media.documents'))
                            ->collection('documents')
                            ->multiple()
                            ->maxSize(20480)
                            ->acceptedFileTypes(['application/pdf']),
                    ])->collapsible()->collapsed(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            ViewEntry::make('profile_header')
                ->hiddenLabel()
                ->state(fn (Terrain $record) => [
                    'eyebrow' => static::getModelLabel(),
                    'name' => TranslatedName::of($record, 'name')
                        ?: '#'.$record->id,
                    'chips' => $record->isArchived() ? [[
                        'label' => __('fieldops::resource.terrains.status.archived'),
                        'color' => 'warning',
                    ]] : [],
                    'facts' => array_values(array_filter([
                        [
                            'label' => __('fieldops::resource.terrains.fields.terrain_type'),
                            'value' => $record->terrainType?->getTranslation('type', app()->getLocale(), false)
                                ?: $record->terrainType?->getTranslation('type', 'nl', false),
                            'placeholder' => '—',
                        ],
                        $record->complex ? [
                            'label' => __('fieldops::resource.complexes.model_label'),
                            'value' => $record->complex->name,
                            'placeholder' => '—',
                            'url' => ComplexResource::getUrl('view', ['record' => $record->complex]),
                        ] : null,
                    ])),
                ])
                ->view('fieldops::filament.infolists.profile-header')
                ->columnSpanFull(),

            ViewEntry::make('map_panel')
                ->hiddenLabel()
                ->state(fn (Terrain $record) => static::buildMapPanelState($record))
                ->view('fieldops::filament.infolists.map-panel')
                ->columnSpanFull(),

            Section::make(__('fieldops::resource.media.section_label'))
                ->columnSpanFull()
                ->schema([
                    ViewEntry::make('photos')
                        ->label(__('fieldops::resource.media.photos'))
                        ->state(fn ($record) => $record->getMedia('photos'))
                        ->default(fn () => collect())
                        ->view('fieldops::filament.infolists.media-gallery'),
                    ViewEntry::make('documents')
                        ->label(__('fieldops::resource.media.documents'))
                        ->state(fn ($record) => $record->getMedia('documents'))
                        ->default(fn () => collect())
                        ->view('fieldops::filament.infolists.document-list'),
                ])
                ->collapsible()
                ->collapsed(fn ($record) => $record->getMedia('photos')->isEmpty() && $record->getMedia('documents')->isEmpty()),
        ]);
    }

    /**
     * @return array{title: string, subtitle: string, emptyTitle: string, emptyDescription: string, summary: array<int, array{label: string, value: int|string}>, markers: array<int, array<string, mixed>>}
     */
    protected static function buildMapPanelState(Terrain $record): array
    {
        $record->loadMissing(['terrainType', 'structures.structureType', 'electricalBoards.electricalBoardType']);

        $structureMarkers = $record->structures
            ->map(fn ($structure) => [
                'type' => 'structure',
                'label' => $structure->structureType?->getTranslation('name', app()->getLocale(), false)
                    ?: $structure->structureType?->getTranslation('name', 'nl', false)
                    ?: '#'.$structure->id,
                'description' => $structure->height_cm ? __('fieldops::resource.structures.fields.height_short').': '.StructureHeightSync::formatMetres($structure->height_cm) : null,
                'lat' => $structure->lat,
                'lng' => $structure->lng,
                'hasCoordinates' => static::hasCoordinates($structure),
                'url' => StructureResource::getUrl('view', ['record' => $structure]),
            ]);

        $boardMarkers = $record->electricalBoards
            ->map(fn ($board) => [
                'type' => 'electrical-board',
                'label' => $board->electricalBoardType?->getTranslation('name', app()->getLocale(), false)
                    ?: $board->electricalBoardType?->getTranslation('name', 'nl', false)
                    ?: '#'.$board->id,
                'description' => $board->getTranslation('location_description', app()->getLocale(), false)
                    ?: $board->getTranslation('location_description', 'nl', false),
                'lat' => $board->lat,
                'lng' => $board->lng,
                'hasCoordinates' => static::hasCoordinates($board),
                'url' => ElectricalBoardResource::getUrl('view', [
                    'record' => $board,
                    'via_terrain' => $record->id,
                ]),
            ]);

        $terrainMarker = static::hasCoordinates($record)
            ? collect([[
                'type' => 'terrain',
                'label' => TranslatedName::of($record, 'name')
                    ?: '#'.$record->id,
                'description' => $record->terrainType?->getTranslation('type', app()->getLocale(), false)
                    ?: $record->terrainType?->getTranslation('type', 'nl', false),
                'terrainTypeCode' => $record->terrainType?->code,
                'terrainTypeColor' => $record->terrainType?->pin_color,
                'lat' => $record->lat,
                'lng' => $record->lng,
                'hasCoordinates' => true,
                'url' => null,
            ]])
            : collect();

        $items = $terrainMarker
            ->concat($structureMarkers)
            ->concat($boardMarkers)
            ->values()
            ->all();

        return [
            'title' => __('fieldops::resource.terrains.map.panel_title'),
            'subtitle' => __('fieldops::resource.terrains.map.panel_subtitle'),
            'emptyTitle' => __('fieldops::resource.map_panel.empty_title'),
            'emptyDescription' => __('fieldops::resource.terrains.map.panel_empty_description'),
            'summary' => [
                ['value' => $record->structures->count(), 'label' => __('fieldops::resource.structures.plural_label')],
                ['value' => $record->electricalBoards->count(), 'label' => __('fieldops::resource.electrical_boards.plural_label')],
            ],
            'items' => $items,
            'markers' => array_values(array_filter($items, fn ($item) => ! empty($item['hasCoordinates']))),
        ];
    }

    protected static function hasCoordinates($record): bool
    {
        return is_numeric($record->lat ?? null) && is_numeric($record->lng ?? null);
    }

    /**
     * @return array{lat: float, lng: float, zoom: int, complex_label: ?string}
     */
    protected static function resolveLocationDefaultsForRequest(): array
    {
        $terrain = static::resolveTerrainForRequest();

        if ($terrain && static::hasCoordinates($terrain)) {
            return [
                'lat' => (float) $terrain->lat,
                'lng' => (float) $terrain->lng,
                'zoom' => 17,
                'complex_label' => $terrain->complex?->name,
            ];
        }

        return static::resolveLocationDefaults(
            request()->integer('complex_id') ?: $terrain?->complex_id,
        );
    }

    protected static function resolveTerrainForRequest(): ?Terrain
    {
        $record = request()->route('record');

        return $record instanceof Terrain
            ? $record
            : (is_numeric($record) ? Terrain::query()->find((int) $record) : null);
    }

    /**
     * @return array{lat: float, lng: float, zoom: int, complex_label: ?string}
     */
    protected static function resolveLocationDefaults(?int $complexId = null): array
    {
        $fallbackLat = (float) config('fieldops.default_map.lat');
        $fallbackLng = (float) config('fieldops.default_map.lng');
        $fallbackZoom = (int) config('fieldops.default_map.zoom');

        $complex = $complexId ? Complex::query()->find($complexId) : null;

        if ($complex && static::hasCoordinates($complex)) {
            return [
                'lat' => (float) $complex->lat,
                'lng' => (float) $complex->lng,
                'zoom' => 17,
                'complex_label' => $complex->name,
            ];
        }

        return [
            'lat' => $fallbackLat,
            'lng' => $fallbackLng,
            'zoom' => $fallbackZoom,
            'complex_label' => $complex?->name,
        ];
    }

    /**
     * @return array<string, array{label: string, initial: string, color: string, text: string}>
     */
    /**
     * `pin_color` (CLA-256) is the single source of truth for terrain pin color — shared
     * with the /terrain-types API payload consumed by the Claesen-Sport frontend, so both
     * apps render the same color per terrain type. Previously this cycled a hardcoded
     * palette by row index, which reshuffled every color whenever a type was inserted or
     * reordered.
     */
    protected static function resolveTerrainPinVariants(): array
    {
        $fallbackColor = '#00aeef';

        return TerrainType::query()
            ->orderBy('id')
            ->get()
            ->mapWithKeys(function (TerrainType $type) use ($fallbackColor): array {
                $label = $type->getTranslation('type', app()->getLocale(), false)
                    ?: $type->getTranslation('type', 'nl', false)
                    ?: '#'.$type->id;

                return [
                    (string) $type->id => [
                        'label' => $label,
                        'initial' => Str::of($label)->trim()->substr(0, 1)->upper()->value() ?: 'T',
                        'code' => $type->code,
                        'color' => $type->pin_color ?: $fallbackColor,
                        'text' => '#ffffff',
                    ],
                ];
            })
            ->prepend([
                'label' => __('fieldops::resource.terrains.fields.terrain_type'),
                'initial' => 'T',
                'color' => '#e6007e',
                'text' => '#ffffff',
            ], 'generic')
            ->all();
    }

    protected static function resolveTerrainPinVariant(?int $terrainTypeId): string
    {
        if (! $terrainTypeId) {
            return 'generic';
        }

        $exists = TerrainType::query()->whereKey($terrainTypeId)->exists();

        return $exists ? (string) $terrainTypeId : 'generic';
    }

    protected static function resolveTerrainPinVariantForRequest(): string
    {
        return static::resolveTerrainPinVariant(static::resolveTerrainForRequest()?->terrain_type_id);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('fieldops::resource.terrains.fields.name'))
                    ->getStateUsing(fn ($record) => TranslatedName::of($record, 'name')
                    )
                    ->searchable(),
                TextColumn::make('complex.name')
                    ->label(__('fieldops::resource.terrains.fields.complex'))
                    ->searchable()
                    ->sortable(),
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
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('complex_id')
                    ->label(__('fieldops::resource.terrains.fields.complex'))
                    ->options(Complex::orderBy('name')->pluck('name', 'id'))
                    ->searchable(),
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
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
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
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['complex', 'terrainType'])
            ->withoutGlobalScope(SoftDeletingScope::class);
    }

    public static function getRelations(): array
    {
        return [
            StructuresRelationManager::class,
            // Reused from StructureResource — same relationship name ("electricalBoards"),
            // same generic attach/detach behaviour, no Structure-specific logic inside.
            ElectricalBoardsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTerrains::route('/'),
            'create' => CreateTerrain::route('/create'),
            'view' => ViewTerrain::route('/{record}'),
            'edit' => EditTerrain::route('/{record}/edit'),
        ];
    }
}

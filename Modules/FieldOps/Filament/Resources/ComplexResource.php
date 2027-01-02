<?php

namespace Modules\FieldOps\Filament\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\EditComplex;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ListComplexes;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ViewComplex;
use Modules\FieldOps\Filament\Resources\Complexes\RelationManagers\ElectricalBoardsRelationManager;
use Modules\FieldOps\Filament\Resources\Complexes\RelationManagers\TerrainsRelationManager;
use Modules\FieldOps\Filament\Resources\Complexes\Support\ComplexListQuery;
use Modules\FieldOps\Filament\Resources\Complexes\Support\ComplexLocationState;
use Modules\FieldOps\Filament\Resources\Complexes\Support\DuplicateSiteActions;
use Modules\FieldOps\Filament\Resources\Complexes\Support\SportsSiteActions;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Services\ComplexCountsService;
use Modules\FieldOps\Services\ComplexLocationService;
use Modules\FieldOps\Services\ComplexMapService;
use Modules\FieldOps\Support\TranslatedName;
use Modules\FieldOps\Support\SportsReviewReason;

class ComplexResource extends Resource
{
    protected static ?string $model = Complex::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?int $navigationSort = 1;

    /** Minimum width of the «Why review» column of the «To review» tab (CLA-933). */
    private const REVIEW_REASON_MIN_WIDTH = '18rem';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * 022 F2: confirms the stored position without moving the pin. Shared by the
     * view and edit pages; only who can edit complexes in the back office
     * (admin / super_admin; a technician cannot reach this resource at all).
     */
    public static function confirmLocationAction(): Action
    {
        $canRun = fn (Complex $record): bool => static::canAccess() && static::canEdit($record);

        return Action::make('confirmLocation')
            ->label(__('fieldops::resource.complexes.actions.confirm_location'))
            ->icon(Heroicon::OutlinedMapPin)
            ->color('success')
            ->visible(fn (Complex $record): bool => ! $record->trashed()
                && app(ComplexLocationService::class)->canConfirm($record)
                && $canRun($record))
            ->action(function (Complex $record) use ($canRun): void {
                abort_unless($canRun($record), 403);

                if (! app(ComplexLocationService::class)->confirm($record)) {
                    return;
                }

                Notification::make()
                    ->title(__('fieldops::resource.complexes.notifications.location_confirmed'))
                    ->success()
                    ->send();
            });
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.field_operations');
    }

    public static function getNavigationLabel(): string
    {
        return __('fieldops::resource.complexes.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('fieldops::resource.complexes.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('fieldops::resource.complexes.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        $recordId = request()->route('record');
        $recordId = $recordId instanceof Complex
            ? $recordId->getKey()
            : (is_numeric($recordId) ? (int) $recordId : null);
        $locationDefaults = static::resolveLocationDefaults($recordId);

        return $schema->components([
            // CLA-936 (022 D1): name, client and address come from the ERP and the nightly update overwrites them,
            // so they are text here (no inputs) and never part of the saved data. Same as the API (UpdateComplexRequest).
            Section::make()
                ->columnSpanFull()
                ->schema([
                    ViewField::make('erp_block')
                        ->hiddenLabel()
                        ->dehydrated(false)
                        ->view('fieldops::filament.infolists.complex-erp-block')
                        ->viewData(fn (?Complex $record): array => ['erp' => static::erpBlockState($record)])
                        ->columnSpanFull(),
                ]),
            Section::make(__('fieldops::resource.complexes.fields.map'))
                ->columnSpanFull()
                ->schema([
                    // CLA-936 (022 D2): no number field. The picker writes map.getZoom() here only when the
                    // pin is placed or moved; EditComplex::mutateFormDataBeforeSave applies it only then.
                    Hidden::make('zoom'),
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
                    ViewField::make('location_map')
                        ->hiddenLabel()
                        ->dehydrated(false)
                        ->view('fieldops::filament.forms.complex-location-picker')
                        ->viewData([
                            'complexLabel' => $locationDefaults['complex_label'],
                            'defaultLat' => $locationDefaults['lat'],
                            'defaultLng' => $locationDefaults['lng'],
                            'defaultZoom' => $locationDefaults['zoom'],
                            'latInputId' => 'form.lat',
                            'lngInputId' => 'form.lng',
                            'zoomInputId' => 'form.zoom',
                            'centerLatInputId' => 'form.map_center_lat',
                            'centerLngInputId' => 'form.map_center_lng',
                        ])
                        ->columnSpanFull(),
                ])
                ->collapsible()
                ->collapsed(false),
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
                ->state(function (Complex $record) {
                    $address = collect([$record->street, $record->zipcode, $record->city])->filter()->implode(', ') ?: null;

                    return [
                        'eyebrow' => static::getModelLabel(),
                        'name' => $record->name,
                        'chips' => array_values(array_filter([
                            $record->client ? [
                                'label' => $record->client->name,
                                'color' => 'info',
                                'url' => FoClientResource::getUrl('view', ['record' => $record->client]),
                            ] : ['label' => __('fieldops::resource.complexes.fields.client').': —', 'color' => 'warning'],
                            $address ? [
                                'label' => $address,
                                'color' => 'gray',
                            ] : null,
                            // CLA-907: say it on the page when LightAtlas does not show this site.
                            $record->is_sports_facility ? null : [
                                'label' => __('fieldops::resource.complexes.status.hidden_in_lightatlas'),
                                'color' => 'danger',
                            ],
                            // CLA-938: «Duplicate of <kept>» (link) on a duplicate; its duplicates (links) on the site that stays.
                            ...DuplicateSiteActions::chips($record),
                            [
                                'label' => $record->location_confirmed_at
                                    ? __('fieldops::resource.complexes.status.location_confirmed')
                                    : __('fieldops::resource.complexes.status.location_unconfirmed'),
                                'color' => $record->location_confirmed_at ? 'success' : 'warning',
                            ],
                        ])),
                        'stat' => [
                            'value' => $record->terrains()->notArchived()->count(),
                            'label' => __('fieldops::resource.terrains.plural_label'),
                        ],
                        'meta' => [],
                    ];
                })
                ->view('fieldops::filament.infolists.profile-header')
                ->columnSpanFull(),

            ViewEntry::make('map_panel')
                ->hiddenLabel()
                ->state(fn (Complex $record) => static::buildMapPanelState($record))
                ->view('fieldops::filament.infolists.map-panel')
                ->columnSpanFull(),

            Section::make()
                ->columnSpanFull()
                ->schema([
                    ViewEntry::make('erp_block')
                        ->hiddenLabel()
                        ->state(fn (Complex $record): array => static::erpBlockState($record))
                        ->view('fieldops::filament.infolists.complex-erp-block')
                        ->columnSpanFull(),
                ]),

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
     * CLA-936: the «From the ERP» block of the view and edit pages. Name, client and address as read-only text
     * (a dash when empty) and the sentence that says where to change them.
     *
     * @return array{heading: string, note: string, rows: array<int, array{label: string, value: ?string}>}
     */
    public static function erpBlockState(?Complex $record): array
    {
        $address = collect([$record?->street, $record?->zipcode, $record?->city])->filter()->implode(', ');

        return [
            'heading' => __('fieldops::resource.complexes.erp.heading'),
            'note' => __('fieldops::resource.complexes.erp.note'),
            'rows' => [
                ['label' => __('fieldops::resource.complexes.fields.name'), 'value' => $record?->name],
                ['label' => __('fieldops::resource.complexes.fields.client'), 'value' => $record?->client?->name],
                ['label' => __('fieldops::resource.complexes.fields.address'), 'value' => $address !== '' ? $address : null],
            ],
        ];
    }

    /**
     * CLA-936: the summary of the site page — fields, poles, luminaires, electrical boards and open requests —
     * from the same grouped queries as the Sites list (and the LightAtlas map), so both agree.
     *
     * @return array<int, array{value: int, label: string}>
     */
    protected static function siteSummary(Complex $record): array
    {
        $id = (int) $record->id;
        $counts = app(ComplexCountsService::class);
        $site = $counts->forComplexes([$id], auth()->user())[$id];
        $boards = (int) ($counts->boards([$id])[$id] ?? 0);
        $requests = (int) (app(ComplexMapService::class)->openRequestCountsQuery([$id])->pluck('c', 'complex_id')[$id] ?? 0);

        return [
            ['value' => $site['terrains'], 'label' => __('fieldops::resource.complexes.summary.fields')],
            ['value' => $site['structures'], 'label' => __('fieldops::resource.complexes.summary.poles')],
            ['value' => $site['luminaires'], 'label' => __('fieldops::resource.complexes.summary.luminaires')],
            ['value' => $boards, 'label' => __('fieldops::resource.complexes.summary.electrical_boards')],
            ['value' => $requests, 'label' => __('fieldops::resource.complexes.summary.open_requests')],
        ];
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

    protected static function hasCoordinates($record): bool
    {
        return is_numeric($record->lat ?? null) && is_numeric($record->lng ?? null);
    }

    /**
     * @return array{title: string, subtitle: string, emptyTitle: string, emptyDescription: string, summary: array<int, array{label: string, value: int|string}>, markers: array<int, array<string, mixed>>}
     */
    protected static function buildMapPanelState(Complex $record): array
    {
        $record->loadMissing(['terrains.terrainType', 'electricalBoards.electricalBoardType']);

        $activeTerrains = $record->terrains->whereNull('archived_at');

        $terrainMarkers = $activeTerrains
            ->map(fn ($terrain) => [
                'type' => 'terrain',
                'label' => TranslatedName::of($terrain, 'name')
                    ?: '#'.$terrain->id,
                'description' => $terrain->terrainType?->getTranslation('type', app()->getLocale(), false)
                    ?: $terrain->terrainType?->getTranslation('type', 'nl', false),
                'terrainTypeCode' => $terrain->terrainType?->code,
                'terrainTypeColor' => $terrain->terrainType?->pin_color,
                'lat' => $terrain->lat,
                'lng' => $terrain->lng,
                'hasCoordinates' => static::hasCoordinates($terrain),
                'url' => TerrainResource::getUrl('view', ['record' => $terrain]),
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
                    'via_complex' => $record->id,
                ]),
            ]);

        $complexMarker = static::hasCoordinates($record)
            ? collect([[
                'type' => 'complex',
                'label' => $record->name,
                'locationState' => ComplexLocationState::for($record)->value,
                'description' => collect([$record->street, $record->zipcode, $record->city])->filter()->implode(', '),
                'lat' => $record->lat,
                'lng' => $record->lng,
                'hasCoordinates' => true,
                'url' => null,
            ]])
            : collect();

        $items = $complexMarker
            ->concat($terrainMarkers)
            ->concat($boardMarkers)
            ->values()
            ->all();

        return [
            'title' => __('fieldops::resource.complexes.fields.map'),
            'subtitle' => __('fieldops::resource.complexes.map.panel_subtitle'),
            'emptyTitle' => __('fieldops::resource.complexes.no_coordinates'),
            'emptyDescription' => __('fieldops::resource.complexes.map.panel_empty_description'),
            'summary' => static::siteSummary($record),
            'items' => $items,
            'markers' => array_values(array_filter($items, fn ($item) => ! empty($item['hasCoordinates']))),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            // CLA-908: every count of the page comes from this one query (no query per row).
            ->modifyQueryUsing(fn (Builder $query): Builder => ComplexListQuery::apply($query))
            ->defaultSort('name')
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([10, 25, 50, 100])
            ->searchPlaceholder(__('fieldops::resource.complexes.search_placeholder'))
            // On a phone each row becomes a card: the client (under the name) and the location stay in it.
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('name')
                    ->label(__('fieldops::resource.complexes.fields.name'))
                    ->weight(FontWeight::SemiBold)
                    // CLA-938: a small «Duplicate» badge under it when the site is marked as a duplicate.
                    ->description(fn (Complex $record) => DuplicateSiteActions::listDescription($record))
                    // The client is shown under the name, so it is searched with the name (and the city, below).
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

                        return $query->where(fn (Builder $inner) => $inner
                            ->where('fo_complexes.name', 'like', $like)
                            ->orWhereHas('client', fn (Builder $client) => $client->where('name', 'like', $like)));
                    })
                    // CLA-933: long names and cities wrap instead of widening the table past its room.
                    ->wrap()
                    ->sortable(),
                // CLA-912: why the site is in «To review» (group C or E of the ERP signals). Only that tab shows it.
                // CLA-933: it gets a minimum width (a sentence took 5–6 lines); the tab hides «Equipment» to make room.
                TextColumn::make('sports_facility_review_reason')
                    ->label(__('fieldops::resource.complexes.fields.review_reason'))
                    ->state(fn (Complex $record): ?string => $record->isToReview() ? $record->sports_facility_review_reason : null)
                    ->formatStateUsing(fn (?string $state): ?string => SportsReviewReason::label($state))
                    ->placeholder('—')
                    ->wrap()
                    ->extraHeaderAttributes(['style' => 'min-width: '.self::REVIEW_REASON_MIN_WIDTH])
                    ->extraCellAttributes(['style' => 'min-width: '.self::REVIEW_REASON_MIN_WIDTH])
                    ->visible(fn (\Livewire\Component $livewire): bool => SportsSiteActions::isToReviewTab($livewire)),
                TextColumn::make('city')
                    ->label(__('fieldops::resource.complexes.fields.city'))
                    ->placeholder('—')
                    ->wrap()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('location_state')
                    ->label(__('fieldops::resource.complexes.fields.location'))
                    ->state(fn (Complex $record): string => ComplexLocationState::for($record)->value)
                    ->formatStateUsing(fn (string $state): string => ComplexLocationState::from($state)->label())
                    ->icon(fn (string $state): string => ComplexLocationState::from($state)->icon())
                    ->color(fn (string $state): string => ComplexLocationState::from($state)->color())
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw(ComplexLocationState::sqlRank().' '.($direction === 'desc' ? 'desc' : 'asc'))),
                TextColumn::make('equipment')
                    ->label(__('fieldops::resource.complexes.fields.equipment'))
                    ->state(fn (Complex $record): array => array_keys(array_filter(
                        array_map(fn (string $attribute): int => (int) $record->{$attribute}, ComplexListQuery::EQUIPMENT),
                    )))
                    ->badge()
                    ->color('gray')
                    ->icon(fn (string $state): string => match ($state) {
                        'fields' => 'heroicon-m-squares-2x2',
                        'poles' => 'heroicon-m-light-bulb',
                        default => 'heroicon-m-bolt',
                    })
                    ->formatStateUsing(fn (string $state, Complex $record): string => trans_choice(
                        "fieldops::resource.complexes.equipment.{$state}",
                        $count = (int) $record->{ComplexListQuery::EQUIPMENT[$state]},
                        ['count' => $count],
                    ))
                    ->placeholder(__('fieldops::resource.complexes.equipment.none'))
                    // CLA-933: the badges wrap under each other when the room is short, and «To review» leaves the column out.
                    ->wrap()
                    ->visible(fn (\Livewire\Component $livewire): bool => ! SportsSiteActions::isToReviewTab($livewire))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw(ComplexListQuery::equipmentSql().' '.($direction === 'desc' ? 'desc' : 'asc'))),
                TextColumn::make('open_requests_count')
                    ->label(__('fieldops::resource.complexes.fields.open_requests'))
                    ->numeric()
                    ->badge()
                    ->color(fn (int|string|null $state): string => (int) $state > 0 ? 'danger' : 'gray')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw(ComplexListQuery::openRequestsSql().' '.($direction === 'desc' ? 'desc' : 'asc'))),
                IconColumn::make('is_sports_facility')
                    ->label(__('fieldops::resource.complexes.fields.is_sports_facility'))
                    ->boolean()
                    ->sortable()
                    // Click = the same action as the row/page button; it asks first only when hiding a site that holds something.
                    // CLA-933: not in «To review», where the row has «Sports site» / «Not a sports site» instead.
                    ->disabledClick(fn (\Livewire\Component $livewire): bool => SportsSiteActions::isToReviewTab($livewire))
                    ->action(SportsSiteActions::toggle()),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('client_id')
                    ->label(__('fieldops::resource.complexes.filters.client'))
                    ->relationship('client', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('equipment')
                    ->label(__('fieldops::resource.complexes.filters.equipment.label'))
                    ->trueLabel(__('fieldops::resource.complexes.filters.equipment.with'))
                    ->falseLabel(__('fieldops::resource.complexes.filters.equipment.without'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereRaw(ComplexListQuery::equipmentSql().' > 0'),
                        false: fn (Builder $query) => $query->whereRaw(ComplexListQuery::equipmentSql().' = 0'),
                        blank: fn (Builder $query) => $query,
                    ),
                TernaryFilter::make('open_requests')
                    ->label(__('fieldops::resource.complexes.filters.open_requests.label'))
                    ->trueLabel(__('fieldops::resource.complexes.filters.open_requests.with'))
                    ->falseLabel(__('fieldops::resource.complexes.filters.open_requests.without'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereRaw(ComplexListQuery::openRequestsSql().' > 0'),
                        false: fn (Builder $query) => $query->whereRaw(ComplexListQuery::openRequestsSql().' = 0'),
                        blank: fn (Builder $query) => $query,
                    ),
                TernaryFilter::make('is_sports_facility')
                    ->label(__('fieldops::resource.complexes.filters.sports_site.label'))
                    ->placeholder(__('fieldops::resource.complexes.filters.sports_site.all'))
                    ->trueLabel(__('fieldops::resource.complexes.filters.sports_site.sports'))
                    ->falseLabel(__('fieldops::resource.complexes.filters.sports_site.hidden'))
                    ->queries(
                        true: fn (Builder $query) => $query->where('is_sports_facility', true),
                        false: fn (Builder $query) => $query->where('is_sports_facility', false),
                        blank: fn (Builder $query) => $query,
                    ),
                // CLA-938 (019 phase 3): only the sites marked as a duplicate, none of them, or all (the default).
                TernaryFilter::make('duplicates')
                    ->label(fn (): string => __('fieldops::resource.complexes.duplicates.filter.label'))
                    ->placeholder(fn (): string => __('fieldops::resource.complexes.duplicates.filter.all'))
                    ->trueLabel(fn (): string => __('fieldops::resource.complexes.duplicates.filter.only'))
                    ->falseLabel(fn (): string => __('fieldops::resource.complexes.duplicates.filter.exclude'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('fo_complexes.duplicate_of_complex_id'),
                        false: fn (Builder $query) => $query->whereNull('fo_complexes.duplicate_of_complex_id'),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            // CLA-933: icon buttons (the label is the tooltip). With the words «Open» / «Edit» the row was wider than the
            // room at 1440 px with the menu open and both were cut off.
            ->recordActions([
                ViewAction::make()->label(__('fieldops::resource.complexes.actions.open'))->iconButton()
                    ->tooltip(fn (Action $action): ?string => $action->getLabel()),
                EditAction::make()->iconButton()
                    ->tooltip(fn (Action $action): ?string => $action->getLabel()),
                // Only for a site deleted before: S14 (8) removes the delete actions, not the way back.
                RestoreAction::make()->iconButton()
                    ->tooltip(fn (Action $action): ?string => $action->getLabel()),
                // «To review» tab only: the two decisions (the same as the bulk ones).
                SportsSiteActions::confirmSportsRow(),
                SportsSiteActions::confirmNotSportsRow(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    SportsSiteActions::confirmSportsBulk(),
                    SportsSiteActions::confirmNotSportsBulk(),
                    SportsSiteActions::hideBulk(),
                    SportsSiteActions::showBulk(),
                    // CLA-933: «To review» never lists a deleted site, so it keeps only the two confirm actions.
                    RestoreBulkAction::make()
                        ->visible(fn (\Livewire\Component $livewire): bool => ! SportsSiteActions::isToReviewTab($livewire)),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            TerrainsRelationManager::class,
            ElectricalBoardsRelationManager::class,
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScope(SoftDeletingScope::class);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListComplexes::route('/'),
            'view' => ViewComplex::route('/{record}'),
            'edit' => EditComplex::route('/{record}/edit'),
        ];
    }
}

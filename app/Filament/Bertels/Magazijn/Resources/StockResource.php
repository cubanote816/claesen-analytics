<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources;

use App\Filament\Bertels\Magazijn\Actions\AssignLocationAction;
use App\Filament\Bertels\Magazijn\Actions\CorrectCountAction;
use App\Filament\Bertels\Magazijn\Actions\RemoveLocationAction;
use App\Filament\Bertels\Magazijn\Actions\SendToCafcaAction;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ViewStock;
use App\Filament\Bertels\Magazijn\Resources\StockResource\RelationManagers\CafcaWritesRelationManager;
use App\Filament\Bertels\Magazijn\Resources\StockResource\RelationManagers\CountsRelationManager;
use App\Filament\Bertels\Magazijn\Resources\StockResource\RelationManagers\LocationChangesRelationManager;
use App\Filament\Bertels\Magazijn\Support\BertelsTable;
use App\Filament\Bertels\Magazijn\Support\TableSort;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Services\InventorySince;
use Modules\Magazijn\Services\LastCounted;
use Modules\Magazijn\Services\Zones;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * KNX-78: the counted warehouse stock of Electro Bertels (Modules/Magazijn), read only:
 * products come from CAFCA and counts only grow through StockCounter. No create, edit or delete.
 */
class StockResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'magazijn-stock';

    // Warehouse order: Stock 1, CAFCA sync 2, New products 3, Missing data 4, Zones 5, Archive 6 (distinct, so it never depends on registration order).
    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    public static function canAccess(): bool
    {
        return MagazijnAccess::allows();
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('magazijn_products.is_active', true)->with(['stock.user', 'appLocationBy', 'media', 'cafcaActivity.ownWrite']);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.magazijn');
    }

    public static function getNavigationLabel(): string
    {
        return __('magazijn.stock.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('magazijn.stock.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('magazijn.stock.plural_model_label');
    }

    /** MAG-12 S7: who counted — "Guest (LOGIN)" when the last count was a guest's, else the user's name. */
    public static function countedBy(Product $record, mixed $name): ?string
    {
        $guest = app(GuestMode::class);
        if ($record->stock?->user !== null && $guest->isGuestAccount($record->stock->user)) {
            $last = $record->counts()->latest('id')->first();

            return $last === null ? $name : ($guest->label($last) ?? $name);
        }

        return $name;
    }

    /** "12.500" → "12.5": quantities are stored with 3 decimals, some material is counted by the metre. */
    public static function formatQuantity(string|float|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = number_format((float) $value, 3, '.', '');

        return rtrim(rtrim($text, '0'), '.');
    }

    /** The location the table shows: the app's when CAFCA has none, else CAFCA's (same rule as Product::effectiveLocation). */
    private static function shownLocationSql(): Expression
    {
        return new Expression('case when magazijn_products.cafca_position is null and magazijn_products.app_position is not null then magazijn_products.app_position else magazijn_products.location end');
    }

    public static function table(Table $table): Table
    {
        $users = app(config('auth.providers.users.model'))->getTable();
        $media = app(config('media-library.media_model'))->getTable();
        $counter = "(select u.name from magazijn_stock_levels sl inner join `$users` u on u.id = sl.counted_by where sl.product_id = magazijn_products.id limit 1)";
        $counterEmail = "(select u.email from magazijn_stock_levels sl inner join `$users` u on u.id = sl.counted_by where sl.product_id = magazijn_products.id limit 1)";
        $guestLogin = '(select c.guest_cafca_login from magazijn_stock_counts c where c.product_id = magazijn_products.id order by c.id desc limit 1)';

        return BertelsTable::apply($table, 'stock')
            ->defaultSort('reference')
            ->recordActionsColumnLabel(__('magazijn.table.actions'))
            ->columns([
                // MAG-22: the photo of the article (taken in the app when something was missing), or the empty box
                ViewColumn::make('photo')
                    ->label(__('magazijn.suggestions.fields.photo'))
                    ->view('filament.bertels.columns.product-photo')
                    ->disabledClick() // MAG-30: the thumbnail opens the large photo, not the row
                    ->width('60px')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                        "exists (select 1 from `$media` where `$media`.model_type = ? and `$media`.model_id = magazijn_products.id and `$media`.collection_name = 'photos') ".TableSort::direction($direction),
                        [(new Product)->getMorphClass()],
                    )),
                TextColumn::make('barcode')
                    ->label(__('magazijn.fields.barcode'))
                    ->width('124px')
                    ->searchable()
                    ->copyable()
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast($query, 'magazijn_products.barcode', $direction)),
                TextColumn::make('reference')->label(__('magazijn.fields.reference'))->width('96px')->searchable()->sortable(),
                TextColumn::make('name')->label(__('magazijn.fields.name'))->weight('medium')->searchable()->sortable()->wrap(),
                // KNX-83 S6: the shown location; an amber badge when it comes from the app, not from CAFCA
                TextColumn::make('location')
                    ->label(__('magazijn.fields.location'))
                    ->width('92px')
                    ->getStateUsing(fn (Product $record): ?string => $record->effectiveLocation())
                    ->badge(fn (Product $record): bool => $record->hasAppLocation())
                    ->color(fn (Product $record): ?string => $record->hasAppLocation() ? 'warning' : null)
                    ->icon(fn (Product $record): ?Heroicon => $record->hasAppLocation() ? Heroicon::MapPin : null)
                    ->tooltip(fn (Product $record): ?string => static::appLocationTooltip($record))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q->whereLike('location', "%$search%")->orWhereLike('app_position', "%$search%")))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::natural($query, static::shownLocationSql(), $direction))
                    ->placeholder('—'),
                TextColumn::make('stock.quantity')
                    ->label(__('magazijn.fields.quantity'))
                    ->width('80px')
                    ->formatStateUsing(fn ($state): ?string => static::formatQuantity($state))
                    ->placeholder(__('magazijn.stock.not_counted'))
                    ->alignEnd()
                    // a counted 0 is a value; not counted is empty and stays last
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast(
                        $query,
                        StockLevel::query()->select('quantity')->whereColumn('magazijn_stock_levels.product_id', 'magazijn_products.id'),
                        $direction,
                    )),
                TextColumn::make('stock.user.name')
                    ->label(__('magazijn.fields.counted_by'))
                    ->width('104px')
                    ->formatStateUsing(fn ($state, Product $record): ?string => static::countedBy($record, $state))
                    ->placeholder('—')
                    // users by name, guest counts after them by the login of their last count, not counted last
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::ranked(
                        $query,
                        "case when $counter is null then 2 when $counterEmail = ? then 1 else 0 end",
                        "case when $counterEmail = ? then coalesce($guestLogin, $counter) else $counter end",
                        $direction,
                        [GuestMode::EMAIL],
                        [GuestMode::EMAIL],
                    )),
                // MAG-23 S7: the most recent of our last count and the last CAFCA stock-take, with its origin; empty ones stay last
                ViewColumn::make('last_counted')
                    ->label(__('magazijn.fields.last_counted'))
                    ->width('136px')
                    ->view('filament.bertels.columns.last-counted')
                    ->getStateUsing(fn (Product $record): ?array => LastCounted::for($record))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast($query, new Expression(LastCounted::atSql()), $direction)),
                // MAG-23 S4/S7: the date of the last stock_history row of any type (read incrementally from CAFCA)
                TextColumn::make('last_movement')
                    ->label(__('magazijn.fields.last_movement'))
                    ->width('96px')
                    ->getStateUsing(fn (Product $record): mixed => $record->cafcaActivity?->last_movement_at)
                    ->dateTime('d/m/Y')
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast($query, new Expression(LastCounted::movementAtSql()), $direction)),
            ])
            ->filters([
                SelectFilter::make('warehouse')
                    ->label(__('magazijn.fields.warehouse'))
                    ->placeholder(__('magazijn.table.all'))
                    ->options(fn (): array => Product::query()
                        ->where('is_active', true)
                        ->whereNotNull('warehouse')
                        ->distinct()
                        ->orderBy('warehouse')
                        ->pluck('warehouse', 'warehouse')
                        ->all()),
                // MAG-25 S5: one zone (a CAFCA warehouse or an own zone) by the shown-warehouse rule of MAG-24; the zone rows of Zones link here.
                SelectFilter::make('zone')
                    ->label(__('magazijn.filters.zone'))
                    ->placeholder(__('magazijn.table.all'))
                    ->options(fn (): array => collect(app(Zones::class)->definitions(withInactive: true))->pluck('name', 'name')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereRaw(Zones::zoneSql().' = ?', [trim((string) $data['value'])])
                        : $query),
                // MAG-23 S7: «Counted since» (a date). The Counted / Not counted yet tabs apply the date themselves.
                // MAG-25 S3: it starts with the central «Inventory since» date; the user can change or empty it.
                Filter::make('counted_since')
                    ->label(__('magazijn.filters.counted_since'))
                    ->schema([
                        DatePicker::make('counted_since')->label(__('magazijn.filters.counted_since'))->native(false)->displayFormat('d/m/Y')
                            ->default(fn (): ?string => app(InventorySince::class)->get()),
                    ])
                    ->query(function (Builder $query, array $data, HasTable $livewire): Builder {
                        $since = LastCounted::date($data['counted_since'] ?? null);

                        return $since === null || in_array($livewire->activeTab ?? 'all', ['counted', 'pending'], true)
                            ? $query
                            : LastCounted::scope($query, 'counted', $since);
                    })
                    ->indicateUsing(fn (array $data): ?string => ($since = LastCounted::date($data['counted_since'] ?? null)) === null
                        ? null
                        : __('magazijn.filters.counted_since').': '.LastCounted::startOf($since)->format('d/m/Y')),
                TernaryFilter::make('app_location')
                    ->label(__('magazijn.filters.app_location'))
                    ->placeholder(__('magazijn.table.all'))
                    ->trueLabel(__('magazijn.table.yes'))
                    ->falseLabel(__('magazijn.table.no'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNull('cafca_position')->whereNotNull('app_position'),
                        false: fn (Builder $query): Builder => $query->where(fn (Builder $q) => $q->whereNotNull('cafca_position')->orWhereNull('app_position')),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->recordActions([
                BertelsTable::iconAction(CorrectCountAction::make(), 'gray'),
                BertelsTable::iconAction(SendToCafcaAction::make(), 'primary'),
                BertelsTable::iconAction(AssignLocationAction::make(), 'gray'),
                BertelsTable::iconAction(RemoveLocationAction::make()->icon('heroicon-o-x-circle'), 'danger'),
            ])
            ->toolbarActions([
                SendToCafcaAction::bulk(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('magazijn.stock.product'))->columns(3)->schema([
                // MAG-30: the latest photo of the product, large on click; nothing when there is none
                ViewEntry::make('photo')
                    ->label(__('magazijn.suggestions.fields.photo'))
                    ->view('filament.bertels.entries.product-photo')
                    ->columnSpanFull()
                    ->visible(fn (Product $record): bool => $record->getMedia('photos')->isNotEmpty()),
                TextEntry::make('barcode')->label(__('magazijn.fields.barcode'))->placeholder('—'),
                TextEntry::make('reference')->label(__('magazijn.fields.reference')),
                TextEntry::make('name')->label(__('magazijn.fields.name')),
                TextEntry::make('brand')->label(__('magazijn.fields.brand'))->placeholder('—'),
                TextEntry::make('warehouse')->label(__('magazijn.fields.warehouse'))->getStateUsing(fn (Product $record): ?string => $record->effectiveWarehouse())->placeholder('—'),
                TextEntry::make('unit')->label(__('magazijn.fields.unit'))->placeholder('—'),
                TextEntry::make('location')
                    ->label(__('magazijn.fields.location'))
                    ->getStateUsing(fn (Product $record): ?string => $record->effectiveLocation())
                    ->badge(fn (Product $record): bool => $record->hasAppLocation())
                    ->color(fn (Product $record): ?string => $record->hasAppLocation() ? 'warning' : null)
                    ->placeholder('—'),
                TextEntry::make('app_location_info')
                    ->label(__('magazijn.fields.app_location'))
                    ->getStateUsing(fn (Product $record): ?string => static::appLocationTooltip($record))
                    ->visible(fn (Product $record): bool => $record->hasAppLocation()),
                TextEntry::make('other_locations')->label(__('magazijn.fields.other_locations'))->placeholder('—'),
            ]),
            Section::make(__('magazijn.stock.count'))->columns(3)->schema([
                TextEntry::make('stock.quantity')
                    ->label(__('magazijn.fields.quantity'))
                    ->formatStateUsing(fn ($state): ?string => static::formatQuantity($state))
                    ->placeholder(__('magazijn.stock.not_counted')),
                TextEntry::make('stock.user.name')->label(__('magazijn.fields.counted_by'))->formatStateUsing(fn ($state, Product $record): ?string => static::countedBy($record, $state))->placeholder('—'),
                TextEntry::make('stock.counted_at')->label(__('magazijn.fields.counted_at'))->dateTime('d/m/Y H:i')->placeholder('—'),
                // KNX-85: the state of the last attempt to send the count to CAFCA
                TextEntry::make('cafca_write_status')
                    ->label(__('magazijn.cafca.history.last'))
                    ->getStateUsing(fn (Product $record): ?string => static::lastCafcaWrite($record))
                    ->placeholder(__('magazijn.cafca.history.never')),
            ]),
        ]);
    }

    /** "Verzonden naar CAFCA op 24/12/2026 10:05 (HG)" — the last audit row of the product, null when none. */
    public static function lastCafcaWrite(Product $record): ?string
    {
        $write = $record->cafcaWrites()->latest('id')->first();

        return $write === null ? null : __("magazijn.cafca.history.statuses.{$write->status}").' — '.$write->created_at->setTimezone('Europe/Brussels')->format('d/m/Y H:i').' ('.$write->cafca_login.')';
    }

    /** "Toegewezen in de app (Magazijn) door Jan op 23/12/2026 10:00" — null when the location is not from the app. */
    public static function appLocationTooltip(Product $record): ?string
    {
        if (! $record->hasAppLocation()) {
            return null;
        }

        return __('magazijn.location.assigned_in_app', [
            'warehouse' => $record->app_warehouse ?? '—',
            'by' => $record->appLocationBy?->name ?? '—',
            'at' => $record->app_location_at?->setTimezone('Europe/Brussels')->format('d/m/Y H:i') ?? '—',
        ]);
    }

    public static function getRelations(): array
    {
        return [
            CountsRelationManager::class,
            LocationChangesRelationManager::class,
            CafcaWritesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStock::route('/'),
            'view' => ViewStock::route('/{record}'),
        ];
    }
}

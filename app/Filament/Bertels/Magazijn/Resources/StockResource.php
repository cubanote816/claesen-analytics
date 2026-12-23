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
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * KNX-78: the counted warehouse stock of Electro Bertels (Modules/Magazijn), read only:
 * products come from CAFCA and counts only grow through StockCounter. No create, edit or delete.
 */
class StockResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'magazijn-stock';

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
        return parent::getEloquentQuery()->where('magazijn_products.is_active', true)->with(['stock.user', 'appLocationBy']);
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

    /** MAG-12 S7: who counted — "Gast van NAME (LOGIN)" when the last count was a guest's, else the user's name. */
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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('reference')
            ->columns([
                TextColumn::make('barcode')->label(__('magazijn.fields.barcode'))->searchable()->sortable()->copyable()->placeholder('—'),
                TextColumn::make('reference')->label(__('magazijn.fields.reference'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('magazijn.fields.name'))->searchable()->sortable()->wrap(),
                // KNX-83 S6: the shown location; an amber badge when it comes from the app, not from CAFCA
                TextColumn::make('location')
                    ->label(__('magazijn.fields.location'))
                    ->getStateUsing(fn (Product $record): ?string => $record->effectiveLocation())
                    ->badge(fn (Product $record): bool => $record->hasAppLocation())
                    ->color(fn (Product $record): ?string => $record->hasAppLocation() ? 'warning' : null)
                    ->tooltip(fn (Product $record): ?string => static::appLocationTooltip($record))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q->whereLike('location', "%$search%")->orWhereLike('app_position', "%$search%")))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw('case when cafca_position is null and app_position is not null then app_position else location end '.($direction === 'desc' ? 'desc' : 'asc')))
                    ->placeholder('—'),
                TextColumn::make('stock.quantity')
                    ->label(__('magazijn.fields.quantity'))
                    ->formatStateUsing(fn ($state): ?string => static::formatQuantity($state))
                    ->placeholder(__('magazijn.stock.not_counted'))
                    ->alignEnd(),
                TextColumn::make('stock.user.name')->label(__('magazijn.fields.counted_by'))->formatStateUsing(fn ($state, Product $record): ?string => static::countedBy($record, $state))->placeholder('—'),
                TextColumn::make('stock.counted_at')
                    ->label(__('magazijn.fields.counted_at'))
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(
                        StockLevel::query()->select('counted_at')->whereColumn('magazijn_stock_levels.product_id', 'magazijn_products.id'),
                        $direction,
                    )),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('magazijn.filters.status'))
                    ->options([
                        'counted' => __('magazijn.filters.counted'),
                        'pending' => __('magazijn.filters.pending'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'counted' => $query->whereHas('stock'),
                        'pending' => $query->whereDoesntHave('stock'),
                        default => $query,
                    }),
                Filter::make('app_location')
                    ->label(__('magazijn.filters.app_location'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNull('cafca_position')->whereNotNull('app_position')),
                SelectFilter::make('warehouse')
                    ->label(__('magazijn.fields.warehouse'))
                    ->options(fn (): array => Product::query()
                        ->where('is_active', true)
                        ->whereNotNull('warehouse')
                        ->distinct()
                        ->orderBy('warehouse')
                        ->pluck('warehouse', 'warehouse')
                        ->all()),
            ])
            ->recordActions([
                AssignLocationAction::make(),
                RemoveLocationAction::make(),
                CorrectCountAction::make(),
                SendToCafcaAction::make(),
            ])
            ->toolbarActions([
                SendToCafcaAction::bulk(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('magazijn.stock.product'))->columns(3)->schema([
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

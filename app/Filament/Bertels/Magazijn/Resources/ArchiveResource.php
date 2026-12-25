<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources;

use App\Filament\Bertels\Magazijn\Resources\ArchiveResource\Pages\ListArchive;
use App\Filament\Bertels\Magazijn\Support\BertelsTable;
use App\Filament\Bertels\Magazijn\Support\TableSort;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Magazijn\Models\InventoryArchiveLine;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * KNX-82 S6: the archived Inventaris sheets (Modules/Magazijn), read only. Lines only come from
 * `magazijn:import-inventaris`; no create, edit, delete or detail page.
 */
class ArchiveResource extends Resource
{
    protected static ?string $model = InventoryArchiveLine::class;

    protected static ?string $slug = 'magazijn-archief';

    // Warehouse order: Stock 1, CAFCA sync 2, New products 3, Missing data 4, Zones 5, Archive 6 (distinct, so it never depends on registration order).
    protected static ?int $navigationSort = 6;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBoxArrowDown;

    public static function canAccess(): bool
    {
        return MagazijnAccess::allows();
    }

    public static function canViewAny(): bool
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

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.magazijn');
    }

    public static function getNavigationLabel(): string
    {
        return __('magazijn.archive.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('magazijn.archive.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('magazijn.archive.plural_model_label');
    }

    public static function table(Table $table): Table
    {
        $nullable = fn (string $column): \Closure => fn (Builder $query, string $direction): Builder => TableSort::nullsLast($query, "magazijn_inventory_archive_lines.$column", $direction);

        return BertelsTable::apply($table, 'archive')
            ->defaultSort('sheet_row')
            ->columns([
                TextColumn::make('year')->label(__('magazijn.archive.fields.year'))->width('64px')->numeric(thousandsSeparator: '')->sortable(),
                TextColumn::make('sheet_row')->label(__('magazijn.archive.fields.sheet_row'))->width('96px')->sortable(),
                TextColumn::make('block')
                    ->label(__('magazijn.archive.fields.block'))
                    // one-line badge: «Buiten CAFCA» / «Outside CAFCA»
                    ->width('138px')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("magazijn.archive.blocks.$state"))
                    // «Outside CAFCA» is not a warning: neutral
                    ->color(fn (string $state): string => $state === 'outside' ? 'gray' : 'success')
                    ->sortable(),
                TextColumn::make('warehouse')->label(__('magazijn.fields.warehouse'))->width('100px')->searchable()->sortable(query: $nullable('warehouse'))->placeholder('—'),
                TextColumn::make('position')
                    ->label(__('magazijn.archive.fields.position'))
                    ->width('84px')
                    ->searchable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::natural($query, 'magazijn_inventory_archive_lines.position', $direction))
                    ->placeholder('—'),
                TextColumn::make('reference')->label(__('magazijn.fields.reference'))->width('114px')->searchable()->sortable(query: $nullable('reference'))->placeholder('—'),
                TextColumn::make('description')->label(__('magazijn.fields.name'))->weight('medium')->searchable()->sortable(query: $nullable('description'))->wrap()->placeholder('—'),
                TextColumn::make('unit_price')->label(__('magazijn.archive.fields.unit_price'))->width('92px')->money('EUR')->alignEnd()->sortable(query: $nullable('unit_price'))->placeholder('—'),
                TextColumn::make('quantity')
                    ->label(__('magazijn.fields.quantity'))
                    ->width('88px')
                    ->formatStateUsing(fn ($state): ?string => StockResource::formatQuantity($state))
                    ->alignEnd()
                    ->sortable(query: $nullable('quantity'))
                    ->placeholder('—'),
                TextColumn::make('total')->label(__('magazijn.archive.fields.total'))->width('80px')->money('EUR')->alignEnd()->sortable(query: $nullable('total'))->placeholder('—'),
                TextColumn::make('product_id')
                    ->label(__('magazijn.archive.fields.matched'))
                    ->width('100px')
                    ->badge()
                    ->getStateUsing(fn (InventoryArchiveLine $record): bool => $record->product_id !== null)
                    ->formatStateUsing(fn (bool $state): string => __($state ? 'magazijn.table.yes' : 'magazijn.table.no'))
                    ->icon(fn (bool $state): Heroicon => $state ? Heroicon::Check : Heroicon::XMark)
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    // with or without a product: without first when ascending
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw('(magazijn_inventory_archive_lines.product_id is not null) '.TableSort::direction($direction))),
            ])
            ->filters([
                SelectFilter::make('year')
                    ->label(__('magazijn.archive.fields.year'))
                    ->placeholder(__('magazijn.table.all'))
                    ->options(fn (): array => InventoryArchiveLine::query()->distinct()->orderByDesc('year')->pluck('year', 'year')->all()),
                SelectFilter::make('block')
                    ->label(__('magazijn.archive.fields.block'))
                    ->placeholder(__('magazijn.table.all'))
                    ->options(fn (): array => [
                        'cafca' => __('magazijn.archive.blocks.cafca'),
                        'outside' => __('magazijn.archive.blocks.outside'),
                    ]),
                SelectFilter::make('warehouse')
                    ->label(__('magazijn.fields.warehouse'))
                    ->placeholder(__('magazijn.table.all'))
                    ->options(fn (): array => InventoryArchiveLine::query()
                        ->whereNotNull('warehouse')
                        ->distinct()
                        ->orderBy('warehouse')
                        ->pluck('warehouse', 'warehouse')
                        ->all()),
                TernaryFilter::make('matched')
                    ->label(__('magazijn.archive.fields.matched'))
                    ->placeholder(__('magazijn.table.all'))
                    ->trueLabel(__('magazijn.table.yes'))
                    ->falseLabel(__('magazijn.table.no'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('product_id'),
                        false: fn (Builder $query): Builder => $query->whereNull('product_id'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArchive::route('/'),
        ];
    }
}

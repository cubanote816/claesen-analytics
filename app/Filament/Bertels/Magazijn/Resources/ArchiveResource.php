<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources;

use App\Filament\Bertels\Magazijn\Resources\ArchiveResource\Pages\ListArchive;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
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

    protected static ?int $navigationSort = 3;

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
        return $table
            ->defaultSort('sheet_row')
            ->columns([
                TextColumn::make('year')->label(__('magazijn.archive.fields.year'))->numeric(thousandsSeparator: '')->sortable(),
                TextColumn::make('sheet_row')->label(__('magazijn.archive.fields.sheet_row'))->sortable(),
                TextColumn::make('block')
                    ->label(__('magazijn.archive.fields.block'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("magazijn.archive.blocks.$state"))
                    ->color(fn (string $state): string => $state === 'outside' ? 'warning' : 'success'),
                TextColumn::make('warehouse')->label(__('magazijn.fields.warehouse'))->searchable()->sortable()->placeholder('—'),
                TextColumn::make('position')->label(__('magazijn.archive.fields.position'))->searchable()->placeholder('—'),
                TextColumn::make('reference')->label(__('magazijn.fields.reference'))->searchable()->sortable()->placeholder('—'),
                TextColumn::make('description')->label(__('magazijn.fields.name'))->searchable()->wrap()->placeholder('—'),
                TextColumn::make('unit_price')->label(__('magazijn.archive.fields.unit_price'))->money('EUR')->alignEnd()->placeholder('—'),
                TextColumn::make('quantity')
                    ->label(__('magazijn.fields.quantity'))
                    ->formatStateUsing(fn ($state): ?string => StockResource::formatQuantity($state))
                    ->alignEnd()
                    ->placeholder('—'),
                TextColumn::make('total')->label(__('magazijn.archive.fields.total'))->money('EUR')->alignEnd()->placeholder('—'),
                IconColumn::make('product_id')
                    ->label(__('magazijn.archive.fields.matched'))
                    ->boolean()
                    ->getStateUsing(fn (InventoryArchiveLine $record): bool => $record->product_id !== null),
            ])
            ->filters([
                SelectFilter::make('year')
                    ->label(__('magazijn.archive.fields.year'))
                    ->options(fn (): array => InventoryArchiveLine::query()->distinct()->orderByDesc('year')->pluck('year', 'year')->all()),
                SelectFilter::make('block')
                    ->label(__('magazijn.archive.fields.block'))
                    ->options(fn (): array => [
                        'cafca' => __('magazijn.archive.blocks.cafca'),
                        'outside' => __('magazijn.archive.blocks.outside'),
                    ]),
                SelectFilter::make('warehouse')
                    ->label(__('magazijn.fields.warehouse'))
                    ->options(fn (): array => InventoryArchiveLine::query()
                        ->whereNotNull('warehouse')
                        ->distinct()
                        ->orderBy('warehouse')
                        ->pluck('warehouse', 'warehouse')
                        ->all()),
                TernaryFilter::make('matched')
                    ->label(__('magazijn.archive.fields.matched'))
                    ->placeholder(__('magazijn.archive.matched.all'))
                    ->trueLabel(__('magazijn.archive.matched.yes'))
                    ->falseLabel(__('magazijn.archive.matched.no'))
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

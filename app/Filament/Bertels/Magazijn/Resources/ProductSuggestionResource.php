<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources;

use App\Filament\Bertels\Magazijn\Actions\MarkSuggestionEnteredAction;
use App\Filament\Bertels\Magazijn\Actions\RejectSuggestionAction;
use App\Filament\Bertels\Magazijn\Resources\ProductSuggestionResource\Pages\ListProductSuggestions;
use App\Filament\Bertels\Magazijn\Support\BertelsTable;
use App\Filament\Bertels\Magazijn\Support\TableSort;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\ProductSuggestion;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * MAG-21 S7: the barcodes and brands the warehouse found while counting (Modules/Magazijn), waiting for the
 * office to enter them in CAFCA by hand. Suggestions are never created, edited or deleted here: the office only
 * closes them (entered in CAFCA, rejected); the CAFCA copy closes the ones CAFCA filled itself.
 */
class ProductSuggestionResource extends Resource
{
    protected static ?string $model = ProductSuggestion::class;

    protected static ?string $slug = 'magazijn-aanvullingen';

    // Warehouse order: Stock 1, CAFCA sync 2, New products 3, Missing data 4, Zones 5, Archive 6 (distinct, so it never depends on registration order).
    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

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
        return parent::getEloquentQuery()->with(['product.media', 'suggester']);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.magazijn');
    }

    public static function getNavigationLabel(): string
    {
        return __('magazijn.suggestions.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('magazijn.suggestions.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('magazijn.suggestions.plural_model_label');
    }

    /** What CAFCA has now for the suggested field (the barcode or the brand of the mirror), null when empty. */
    public static function cafcaValue(ProductSuggestion $record): ?string
    {
        $value = trim((string) ($record->field === 'barcode' ? $record->product?->barcode : $record->product?->brand));

        return $value === '' ? null : $value;
    }

    public static function table(Table $table): Table
    {
        $users = app(config('auth.providers.users.model'))->getTable();
        $media = app(config('media-library.media_model'))->getTable();
        $products = (new Product)->getTable();

        return BertelsTable::apply($table, 'suggestions')
            ->defaultSort('suggested_at', 'desc')
            ->recordActionsColumnLabel(__('magazijn.suggestions.fields.resolve'))
            ->columns([
                ViewColumn::make('photo')
                    ->label(__('magazijn.suggestions.fields.photo'))
                    ->view('filament.bertels.columns.product-photo')
                    ->disabledClick() // MAG-30: the thumbnail opens the large photo, not the row
                    ->width('64px')
                    // with or without a photo of the product: without first when ascending
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                        "exists (select 1 from `$media` where `$media`.model_type = ? and `$media`.model_id = magazijn_product_suggestions.product_id and `$media`.collection_name = 'photos') ".TableSort::direction($direction),
                        [(new Product)->getMorphClass()],
                    )),
                TextColumn::make('product.reference')
                    ->label(__('magazijn.suggestions.fields.reference'))
                    ->width('120px')
                    ->searchable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast($query, new Expression("(select `$products`.reference from `$products` where `$products`.id = magazijn_product_suggestions.product_id)"), $direction)),
                TextColumn::make('product.name')
                    ->label(__('magazijn.fields.name'))
                    ->weight('medium')
                    ->wrap()
                    ->searchable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast($query, new Expression("(select `$products`.name from `$products` where `$products`.id = magazijn_product_suggestions.product_id)"), $direction)),
                TextColumn::make('field')
                    ->label(__('magazijn.suggestions.fields.field'))
                    ->width('96px')
                    ->formatStateUsing(fn (string $state): string => __("magazijn.suggestions.field_names.$state"))
                    ->sortable(),
                TextColumn::make('cafca_value')
                    ->label(__('magazijn.suggestions.fields.cafca_value'))
                    ->width('140px')
                    ->getStateUsing(fn (ProductSuggestion $record): ?string => static::cafcaValue($record))
                    ->placeholder('—')
                    // the barcode or the brand of the product, by the field of the row; empty (or blank) last
                    ->sortable(query: fn (Builder $query, string $direction): Builder => TableSort::nullsLast(
                        $query,
                        new Expression("(select case when magazijn_product_suggestions.field = 'barcode' then nullif(trim(`$products`.barcode), '') else nullif(trim(`$products`.brand), '') end from `$products` where `$products`.id = magazijn_product_suggestions.product_id)"),
                        $direction,
                    )),
                TextColumn::make('value')
                    ->label(__('magazijn.suggestions.fields.value'))
                    ->width('150px')
                    ->weight('medium')
                    ->searchable()
                    ->copyable()
                    ->sortable(),
                TextColumn::make('source')
                    ->label(__('magazijn.suggestions.fields.source'))
                    ->width('92px')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (string $state): string => __("magazijn.suggestions.sources.$state"))
                    ->sortable(),
                TextColumn::make('suggester.name')
                    ->label(__('magazijn.suggestions.fields.suggested_by'))
                    ->width('116px')
                    ->formatStateUsing(fn ($state, Model $record): ?string => app(GuestMode::class)->label($record) ?? $state)
                    ->placeholder('—')
                    // users by name, guests after them by the login they chose, nobody last
                    ->sortable(query: function (Builder $query, string $direction) use ($users): Builder {
                        $name = "(select `$users`.name from `$users` where `$users`.id = magazijn_product_suggestions.suggested_by)";

                        return TableSort::ranked(
                            $query,
                            "case when magazijn_product_suggestions.guest_cafca_user_id is not null then 1 when $name is not null then 0 else 2 end",
                            "case when magazijn_product_suggestions.guest_cafca_user_id is not null then coalesce(magazijn_product_suggestions.guest_cafca_login, '') else $name end",
                            $direction,
                        );
                    }),
                TextColumn::make('suggested_at')
                    ->label(__('magazijn.suggestions.fields.suggested_at'))
                    ->width('110px')
                    ->dateTime('d/m/Y')
                    ->description(fn (ProductSuggestion $record): ?string => $record->suggested_at?->format('H:i'))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderBy('magazijn_product_suggestions.suggested_at', TableSort::direction($direction))
                        ->orderBy('magazijn_product_suggestions.id', TableSort::direction($direction))),
                TextColumn::make('status')
                    ->label(__('magazijn.suggestions.fields.status'))
                    ->width('150px')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("magazijn.suggestions.statuses.$state"))
                    ->description(fn (ProductSuggestion $record): ?string => $record->reason)
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        ProductSuggestion::PENDING => Heroicon::Clock,
                        ProductSuggestion::ENTERED => Heroicon::Check,
                        ProductSuggestion::FILLED_BY_SYNC => Heroicon::ArrowPath,
                        default => Heroicon::XMark,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        ProductSuggestion::PENDING => 'warning',
                        ProductSuggestion::REJECTED => 'danger',
                        default => 'success',
                    })
                    // logical order, not alphabetical
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                        'field(magazijn_product_suggestions.status, '.implode(', ', array_fill(0, count(ProductSuggestion::STATUSES), '?')).') '.TableSort::direction($direction),
                        ProductSuggestion::STATUSES,
                    )),
            ])
            ->filters([
                SelectFilter::make('field')
                    ->label(__('magazijn.suggestions.fields.field'))
                    ->placeholder(__('magazijn.table.all'))
                    ->options(fn (): array => collect(ProductSuggestion::FIELDS)->mapWithKeys(fn (string $field): array => [$field => __("magazijn.suggestions.field_names.$field")])->all()),
                SelectFilter::make('source')
                    ->label(__('magazijn.suggestions.fields.source'))
                    ->placeholder(__('magazijn.table.all'))
                    ->options(fn (): array => collect(ProductSuggestion::SOURCES)->mapWithKeys(fn (string $source): array => [$source => __("magazijn.suggestions.sources.$source")])->all()),
            ])
            ->recordActions([
                BertelsTable::iconAction(MarkSuggestionEnteredAction::make(), 'success'),
                BertelsTable::iconAction(RejectSuggestionAction::make(), 'danger'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductSuggestions::route('/'),
        ];
    }
}

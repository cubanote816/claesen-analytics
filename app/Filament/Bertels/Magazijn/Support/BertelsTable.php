<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Support;

use Filament\Actions\Action;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;

/**
 * MAG-17 B1: the common pattern of the warehouse tables (New products, Stock, Archive): filters in sight
 * above the table, search first, one empty-state text, icon-only row actions. The look itself lives in
 * resources/views/filament/bertels/content-theme.blade.php, scoped to `.bertels-table`.
 */
final class BertelsTable
{
    /** @param string $name 'products' | 'stock' | 'archive': a hook for the per-table minimum width and the key of the saved column widths */
    public static function apply(Table $table, string $name): Table
    {
        return $table
            // MAG-25 S6: `data-bertels-resize` is what the column resizer (resources/views/filament/bertels/resizable-columns) looks for; its value keys the widths in the browser
            ->extraAttributes(['class' => "bertels-table bertels-table-$name", 'data-bertels-resize' => $name])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->searchPlaceholder(__('magazijn.table.search'))
            ->emptyStateHeading(__('magazijn.table.empty'))
            ->emptyStateDescription(null)
            // «Clear filters» only while a filter or a search is active; it clears both
            ->filtersResetAction(fn (Action $action): Action => $action
                ->label(__('magazijn.table.clear_filters'))
                ->color('gray')
                ->link()
                ->visible(fn (HasTable $livewire): bool => $livewire->getTable()->getActiveFiltersCount() > 0 || filled($livewire->getTableSearch()))
                ->action(function (HasTable $livewire): void {
                    $livewire->resetTableFiltersForm();
                    $livewire->resetTableSearch();
                }));
    }

    /** B1.7: icon only, with a tooltip and an accessible name (the label). */
    public static function iconAction(Action $action, ?string $color = null): Action
    {
        // `$current` is the per-record clone Filament injects, so labels that read the record still work.
        $action = $action
            ->iconButton()
            ->tooltip(fn (Action $current): string => (string) $current->getLabel())
            ->extraAttributes(fn (Action $current): array => ['aria-label' => (string) $current->getLabel()]);

        return $color === null ? $action : $action->color($color);
    }
}

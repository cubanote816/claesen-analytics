<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Support;

use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Table;
use Filament\Tables\View\TablesRenderHook;

/**
 * MAG-17 B1 for the ListRecords pages of New products, Stock and Archive (and, MAG-18 C, the CAFCA sync page): the «Warehouse > page»
 * breadcrumb and the «Sorted by X, ascending» note in the footer of the table card.
 */
trait BertelsTablePage
{
    /** Livewire calls boot<TraitName>() on every request, so the hook also exists on updates. */
    public function bootBertelsTablePage(): void
    {
        FilamentView::registerRenderHook(
            TablesRenderHook::CONTENT_AFTER,
            fn (array $data): string => count($data['records'] ?? []) === 0 ? '' : view('filament.bertels.table-sorted-by', ['text' => static::sortedBy($data['table'])])->render(),
            scopes: static::class,
        );
    }

    /**
     * B1.5: the default sort shows as the active one (white header, arrow) until the user picks another.
     * Filament only knows the explicit sort, so the default is reported here and everything else
     * (header classes, aria-sort, the query) follows.
     */
    #[Unexposed]
    public function getTableSortColumn(): ?string
    {
        return parent::getTableSortColumn() ?? $this->getTable()->getDefaultSortColumn();
    }

    #[Unexposed]
    public function getTableSortDirection(): ?string
    {
        return parent::getTableSortColumn() === null ? $this->getTable()->getDefaultSortDirection() : parent::getTableSortDirection();
    }

    /** With no explicit sort the first click on any column (also the default one) sorts it ascending: the native cycle. */
    #[Exposed]
    public function sortTable(?string $column = null, ?string $direction = null): void
    {
        if ($direction === null && blank($this->tableSort)) {
            $direction = 'asc';
        }

        parent::sortTable($column, $direction);
    }

    /** @return array<int, string> */
    public function getBreadcrumbs(): array
    {
        // a resource list takes the label of its resource; a plain page (CAFCA sync) has its own
        $label = method_exists(static::class, 'getResource') ? static::getResource()::getNavigationLabel() : static::getNavigationLabel();

        return [__('navigation.groups.magazijn'), $label];
    }

    /** "Sorted by Reported on, descending": the active sort (the default one counts), else null. */
    public static function sortedBy(Table $table): ?string
    {
        $livewire = $table->getLivewire();
        $column = $livewire->getTableSortColumn();
        $direction = $livewire->getTableSortDirection();
        $label = $column === null ? null : $table->getColumn($column)?->getLabel();

        if ($label === null || $direction === null) {
            return null;
        }

        return __('magazijn.table.sorted_by', [
            'column' => $label,
            'direction' => __($direction === 'desc' ? 'magazijn.table.descending' : 'magazijn.table.ascending'),
        ]);
    }
}

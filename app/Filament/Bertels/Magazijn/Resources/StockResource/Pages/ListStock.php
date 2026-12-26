<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\StockResource\Pages;

use App\Filament\Bertels\Magazijn\Actions\ExportStockAction;
use App\Filament\Bertels\Magazijn\Resources\StockResource;
use App\Filament\Bertels\Magazijn\Support\BertelsTablePage;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Modules\Magazijn\Services\LastCounted;

class ListStock extends ListRecords
{
    use BertelsTablePage;

    protected static string $resource = StockResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportStockAction::make(),
        ];
    }

    /**
     * MAG-17 B4: All (default), Counted, Not counted yet. MAG-23 S7: both use the combined last count (app or CAFCA) and
     * follow the «Counted since» filter: Counted = counted since that day, Not counted yet = not counted since that day.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make()->label(__('magazijn.table.all')),
            'counted' => Tab::make()
                ->label(__('magazijn.filters.counted'))
                ->modifyQueryUsing(fn (Builder $query): Builder => LastCounted::scope($query, 'counted', $this->countedSince())),
            'pending' => Tab::make()
                ->label(__('magazijn.filters.pending'))
                ->modifyQueryUsing(fn (Builder $query): Builder => LastCounted::scope($query, 'pending', $this->countedSince())),
        ];
    }

    private function countedSince(): ?string
    {
        return LastCounted::date($this->getTableFilterState('counted_since')['counted_since'] ?? null);
    }
}

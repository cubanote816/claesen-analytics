<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\StockResource\Pages;

use App\Filament\Bertels\Magazijn\Actions\ExportStockAction;
use App\Filament\Bertels\Magazijn\Resources\StockResource;
use App\Filament\Bertels\Magazijn\Support\BertelsTablePage;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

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

    /** MAG-17 B4: All (default), Counted, Not counted yet. @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make()->label(__('magazijn.table.all')),
            'counted' => Tab::make()
                ->label(__('magazijn.filters.counted'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('stock')),
            'pending' => Tab::make()
                ->label(__('magazijn.filters.pending'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereDoesntHave('stock')),
        ];
    }
}

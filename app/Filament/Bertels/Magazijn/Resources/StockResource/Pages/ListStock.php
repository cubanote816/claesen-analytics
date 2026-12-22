<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\StockResource\Pages;

use App\Filament\Bertels\Magazijn\Actions\ExportStockAction;
use App\Filament\Bertels\Magazijn\Resources\StockResource;
use Filament\Resources\Pages\ListRecords;

class ListStock extends ListRecords
{
    protected static string $resource = StockResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportStockAction::make(),
        ];
    }
}

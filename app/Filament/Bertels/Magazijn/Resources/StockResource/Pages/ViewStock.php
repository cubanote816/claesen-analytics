<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\StockResource\Pages;

use App\Filament\Bertels\Magazijn\Actions\AssignLocationAction;
use App\Filament\Bertels\Magazijn\Actions\CorrectCountAction;
use App\Filament\Bertels\Magazijn\Actions\RemoveLocationAction;
use App\Filament\Bertels\Magazijn\Actions\SendToCafcaAction;
use App\Filament\Bertels\Magazijn\Resources\StockResource;
use Filament\Resources\Pages\ViewRecord;

class ViewStock extends ViewRecord
{
    protected static string $resource = StockResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AssignLocationAction::make(),
            RemoveLocationAction::make(),
            CorrectCountAction::make(),
            SendToCafcaAction::make(),
        ];
    }
}

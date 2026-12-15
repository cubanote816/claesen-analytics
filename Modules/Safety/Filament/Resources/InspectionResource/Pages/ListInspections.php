<?php

namespace Modules\Safety\Filament\Resources\InspectionResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Safety\Filament\Resources\InspectionResource;

class ListInspections extends ListRecords
{
    protected static string $resource = InspectionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            //
        ];
    }

    /**
     * CLA-829: the statistics cards (SafetyStatsWidget) and the trend chart
     * (InspectionsTrendChartWidget) are hidden from the list at the owner's request.
     * The widget classes stay; add them back here to show them again.
     */
    protected function getHeaderWidgets(): array
    {
        return [];
    }
}

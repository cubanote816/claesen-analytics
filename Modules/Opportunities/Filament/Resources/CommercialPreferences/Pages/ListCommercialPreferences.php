<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Opportunities\Filament\Resources\CommercialPreferenceResource;

class ListCommercialPreferences extends ListRecords
{
    protected static string $resource = CommercialPreferenceResource::class;
}

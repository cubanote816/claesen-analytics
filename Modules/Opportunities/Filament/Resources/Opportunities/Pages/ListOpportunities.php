<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\Opportunities\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Opportunities\Filament\Resources\OpportunityResource;

class ListOpportunities extends ListRecords
{
    protected static string $resource = OpportunityResource::class;
}

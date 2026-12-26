<?php

declare(strict_types=1);

namespace Modules\Prospects\Filament\Resources\WorksLeads\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Prospects\Filament\Resources\WorksLeads\WorksLeadResource;

class ListWorksLeads extends ListRecords
{
    protected static string $resource = WorksLeadResource::class;
}

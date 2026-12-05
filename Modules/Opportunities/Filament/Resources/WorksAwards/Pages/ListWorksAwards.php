<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\WorksAwards\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Opportunities\Filament\Resources\WorksAwardResource;

class ListWorksAwards extends ListRecords
{
    protected static string $resource = WorksAwardResource::class;
}

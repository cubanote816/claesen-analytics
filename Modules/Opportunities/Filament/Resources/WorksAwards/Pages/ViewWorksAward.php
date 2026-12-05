<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\WorksAwards\Pages;

use Filament\Resources\Pages\ViewRecord;
use Modules\Opportunities\Filament\Resources\WorksAwardResource;

class ViewWorksAward extends ViewRecord
{
    protected static string $resource = WorksAwardResource::class;
}

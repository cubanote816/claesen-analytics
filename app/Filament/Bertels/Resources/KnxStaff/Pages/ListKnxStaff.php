<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\KnxStaff\Pages;

use App\Filament\Bertels\Resources\KnxStaff\KnxStaffResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListKnxStaff extends ListRecords
{
    protected static string $resource = KnxStaffResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

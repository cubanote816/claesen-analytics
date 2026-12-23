<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\ArchiveResource\Pages;

use App\Filament\Bertels\Magazijn\Actions\ExportArchiveAction;
use App\Filament\Bertels\Magazijn\Resources\ArchiveResource;
use Filament\Resources\Pages\ListRecords;

class ListArchive extends ListRecords
{
    protected static string $resource = ArchiveResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportArchiveAction::make(),
        ];
    }
}

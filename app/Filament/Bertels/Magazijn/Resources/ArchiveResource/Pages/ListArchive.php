<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\ArchiveResource\Pages;

use App\Filament\Bertels\Magazijn\Actions\ExportArchiveAction;
use App\Filament\Bertels\Magazijn\Resources\ArchiveResource;
use App\Filament\Bertels\Magazijn\Support\BertelsTablePage;
use Filament\Resources\Pages\ListRecords;

class ListArchive extends ListRecords
{
    use BertelsTablePage;

    protected static string $resource = ArchiveResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportArchiveAction::make(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages;

use App\Filament\Bertels\Magazijn\Actions\RefreshCandidateSuggestionsAction;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource;
use Filament\Resources\Pages\ListRecords;

class ListCandidates extends ListRecords
{
    protected static string $resource = CandidateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RefreshCandidateSuggestionsAction::make(),
        ];
    }
}

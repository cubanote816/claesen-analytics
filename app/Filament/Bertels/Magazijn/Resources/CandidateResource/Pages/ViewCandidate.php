<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages;

use App\Filament\Bertels\Magazijn\Actions\MarkCandidateCreatedAction;
use App\Filament\Bertels\Magazijn\Actions\MarkCandidateDuplicateAction;
use App\Filament\Bertels\Magazijn\Actions\MarkCandidateExistingAction;
use App\Filament\Bertels\Magazijn\Actions\RejectCandidateAction;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource;
use Filament\Resources\Pages\ViewRecord;

class ViewCandidate extends ViewRecord
{
    protected static string $resource = CandidateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            MarkCandidateExistingAction::make(),
            MarkCandidateCreatedAction::make(),
            MarkCandidateDuplicateAction::make(),
            RejectCandidateAction::make(),
        ];
    }
}

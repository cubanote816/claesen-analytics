<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Services\CandidateResolver;
use Modules\Magazijn\Support\MagazijnAccess;

/** MAG-11 S5: "Aangemaakt in CAFCA" — the office created it by hand; the CAFCA sync brings the product. */
class MarkCandidateCreatedAction
{
    public static function make(): Action
    {
        return Action::make('mark_created_in_cafca')
            ->label(fn (): string => __('magazijn.candidates.actions.mark_created_in_cafca'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn (Candidate $record): bool => MagazijnAccess::allows() && $record->isPending())
            ->requiresConfirmation()
            ->modalHeading(fn (Candidate $record): string => __('magazijn.candidates.actions.mark_created_in_cafca').' — '.$record->description)
            ->modalDescription(fn (): string => __('magazijn.candidates.modal.created_description'))
            ->action(function (Candidate $record, $livewire): void {
                abort_unless(MagazijnAccess::allows(), 403);

                app(CandidateResolver::class)->markCreatedInCafca($record, auth()->user());

                if ($livewire instanceof ViewRecord) {
                    $livewire->getRecord()->refresh();
                }

                Notification::make()->title(__('magazijn.candidates.notifications.created_title'))->success()->send();
            });
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Services\CandidateResolver;
use Modules\Magazijn\Support\MagazijnAccess;

/** MAG-11 S5: "Afwijzen" — the candidate is not wanted in CAFCA; the reason is kept. */
class RejectCandidateAction
{
    public static function make(): Action
    {
        return Action::make('reject')
            ->label(fn (): string => __('magazijn.candidates.actions.reject'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (Candidate $record): bool => MagazijnAccess::allows() && $record->isPending())
            ->modalHeading(fn (Candidate $record): string => __('magazijn.candidates.actions.reject').' — '.$record->description)
            ->modalDescription(fn (): string => __('magazijn.candidates.modal.reject_description'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.candidates.actions.reject_submit'))
            ->schema([
                Textarea::make('reason')
                    ->label(fn (): string => __('magazijn.candidates.fields.reason'))
                    ->required()
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->action(function (array $data, Candidate $record, $livewire): void {
                abort_unless(MagazijnAccess::allows(), 403);

                app(CandidateResolver::class)->reject($record, auth()->user(), (string) $data['reason']);

                if ($livewire instanceof ViewRecord) {
                    $livewire->getRecord()->refresh();
                }

                Notification::make()->title(__('magazijn.candidates.notifications.rejected_title'))->success()->send();
            });
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Services\CandidateResolver;
use Modules\Magazijn\Support\MagazijnAccess;

/** MAG-32 S5: "Telling ongeldig maken" — a count entered twice by mistake; it stays in the history with who/when/why. */
class VoidCandidateCountAction
{
    public static function make(): Action
    {
        return Action::make('void_count')
            ->label(fn (): string => __('magazijn.candidates.actions.void_count'))
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn (CandidateCount $record): bool => MagazijnAccess::allows() && ! $record->isVoided() && $record->candidate->isPending())
            ->modalHeading(fn (): string => __('magazijn.candidates.actions.void_count'))
            ->modalDescription(fn (): string => __('magazijn.candidates.modal.void_description'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.candidates.actions.void_count_submit'))
            ->schema([
                Textarea::make('reason')
                    ->label(fn (): string => __('magazijn.candidates.fields.reason'))
                    ->required()
                    ->maxLength(500)
                    ->rows(3)
                    ->dehydrateStateUsing(fn (?string $state): string => trim((string) $state)),
            ])
            ->action(function (array $data, CandidateCount $record): void {
                abort_unless(MagazijnAccess::allows(), 403);

                app(CandidateResolver::class)->voidCount($record, auth()->user(), (string) $data['reason']);

                Notification::make()->title(__('magazijn.candidates.notifications.voided_title'))->success()->send();
            });
    }
}

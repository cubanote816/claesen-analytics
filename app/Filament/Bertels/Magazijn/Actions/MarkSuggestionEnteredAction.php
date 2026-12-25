<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Modules\Magazijn\Exceptions\SuggestionNotPendingException;
use Modules\Magazijn\Models\ProductSuggestion;
use Modules\Magazijn\Services\ProductSuggestions;
use Modules\Magazijn\Support\MagazijnAccess;

/** MAG-21 S7: "Ingevoerd in CAFCA" — the office typed the value in CAFCA by hand; nothing is written to CAFCA from here. */
class MarkSuggestionEnteredAction
{
    public static function make(): Action
    {
        return Action::make('mark_entered')
            ->label(fn (): string => __('magazijn.suggestions.actions.mark_entered'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn (ProductSuggestion $record): bool => MagazijnAccess::allows() && $record->isPending())
            ->requiresConfirmation()
            ->modalHeading(fn (ProductSuggestion $record): string => __('magazijn.suggestions.actions.mark_entered').' — '.$record->product?->reference)
            ->modalDescription(fn (): string => __('magazijn.suggestions.modal.entered_description'))
            ->action(function (ProductSuggestion $record): void {
                abort_unless(MagazijnAccess::allows(), 403);

                try {
                    app(ProductSuggestions::class)->markEntered($record, auth()->user());
                } catch (SuggestionNotPendingException) {
                    Notification::make()->title(__('magazijn.suggestions.not_pending'))->warning()->send();

                    return;
                }

                Notification::make()->title(__('magazijn.suggestions.notifications.entered_title'))->success()->send();
            });
    }
}

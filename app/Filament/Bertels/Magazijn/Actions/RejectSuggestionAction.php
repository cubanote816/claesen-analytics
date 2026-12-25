<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Modules\Magazijn\Exceptions\SuggestionNotPendingException;
use Modules\Magazijn\Models\ProductSuggestion;
use Modules\Magazijn\Services\ProductSuggestions;
use Modules\Magazijn\Support\MagazijnAccess;

/** MAG-21 S7: "Afwijzen" — the value is not used; the reason is kept. */
class RejectSuggestionAction
{
    public static function make(): Action
    {
        return Action::make('reject')
            ->label(fn (): string => __('magazijn.suggestions.actions.reject'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (ProductSuggestion $record): bool => MagazijnAccess::allows() && $record->isPending())
            ->modalHeading(fn (ProductSuggestion $record): string => __('magazijn.suggestions.actions.reject').' — '.$record->product?->reference)
            ->modalDescription(fn (): string => __('magazijn.suggestions.modal.reject_description'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.suggestions.actions.reject_submit'))
            ->schema([
                Textarea::make('reason')
                    ->label(fn (): string => __('magazijn.suggestions.fields.reason'))
                    ->required()
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->action(function (array $data, ProductSuggestion $record): void {
                abort_unless(MagazijnAccess::allows(), 403);

                try {
                    app(ProductSuggestions::class)->reject($record, auth()->user(), (string) $data['reason']);
                } catch (SuggestionNotPendingException) {
                    Notification::make()->title(__('magazijn.suggestions.not_pending'))->warning()->send();

                    return;
                }

                Notification::make()->title(__('magazijn.suggestions.notifications.rejected_title'))->success()->send();
            });
    }
}

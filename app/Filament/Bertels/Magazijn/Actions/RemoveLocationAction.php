<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\AppLocation;
use Modules\Magazijn\Support\MagazijnAccess;

/** KNX-83 S5: take the location assigned from the app away again (the history keeps it). */
class RemoveLocationAction
{
    public static function make(): Action
    {
        return Action::make('remove_location')
            ->label(fn (): string => __('magazijn.actions.remove_location'))
            ->icon('heroicon-o-trash')
            ->color('gray')
            ->visible(fn (Product $record): bool => MagazijnAccess::allows() && $record->hasAppLocation())
            ->requiresConfirmation()
            ->modalHeading(fn (Product $record): string => __('magazijn.actions.remove_location').' — '.$record->reference)
            ->modalDescription(fn (): string => __('magazijn.location.remove_description'))
            ->action(function (Product $record, $livewire): void {
                abort_unless(MagazijnAccess::allows(), 403);

                try {
                    app(AppLocation::class)->remove($record, auth()->user());
                } catch (ValidationException $e) {
                    Notification::make()->title(__('magazijn.location.rejected_title'))->body(collect($e->errors())->flatten()->implode(' '))->danger()->send();

                    return;
                }

                if ($livewire instanceof ViewRecord) {
                    $livewire->getRecord()->refresh()->load('stock.user', 'appLocationBy');
                    $livewire->dispatch('magazijn-location-changed');
                }

                Notification::make()->title(__('magazijn.location.removed_title'))->success()->send();
            });
    }
}

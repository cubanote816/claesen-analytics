<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\AppLocation;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * KNX-83 S5: give an article without a CAFCA position a location from the app, or change it.
 * Everything goes through AppLocation (the app's API uses it too): eligibility, validation and
 * the history. The office then enters it in CAFCA and the next sync takes over.
 */
class AssignLocationAction
{
    public static function make(): Action
    {
        return Action::make('assign_location')
            ->label(fn (Product $record): string => $record->hasAppLocation() ? __('magazijn.actions.change_location') : __('magazijn.actions.assign_location'))
            ->icon('heroicon-o-map-pin')
            ->color('warning')
            ->visible(fn (Product $record): bool => MagazijnAccess::allows() && app(AppLocation::class)->eligible($record))
            ->modalHeading(fn (Product $record): string => ($record->hasAppLocation() ? __('magazijn.actions.change_location') : __('magazijn.actions.assign_location')).' — '.$record->reference)
            ->modalDescription(fn (): string => __('magazijn.location.modal_description'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.actions.assign_location_submit'))
            ->fillForm(fn (Product $record): array => [
                'warehouse' => $record->hasAppLocation() ? $record->app_warehouse : $record->warehouse,
                'position' => $record->hasAppLocation() ? $record->app_position : null,
            ])
            ->schema([
                Select::make('warehouse')
                    ->label(fn (): string => __('magazijn.fields.warehouse'))
                    ->options(function (): array {
                        $names = app(AppLocation::class)->warehouses();

                        return array_combine($names, $names);
                    })
                    ->required()
                    ->in(fn (): array => app(AppLocation::class)->warehouses()),
                TextInput::make('position')
                    ->label(fn (): string => __('magazijn.fields.position'))
                    ->required()
                    ->maxLength(AppLocation::MAX_POSITION),
            ])
            ->action(function (array $data, Product $record, $livewire): void {
                abort_unless(MagazijnAccess::allows(), 403);

                try {
                    app(AppLocation::class)->assign($record, auth()->user(), $data['warehouse'] ?? null, $data['position'] ?? null);
                } catch (ValidationException $e) {
                    Notification::make()->title(__('magazijn.location.rejected_title'))->body(collect($e->errors())->flatten()->implode(' '))->danger()->send();

                    return;
                }

                if ($livewire instanceof ViewRecord) {
                    $livewire->getRecord()->refresh()->load('stock.user', 'appLocationBy');
                    $livewire->dispatch('magazijn-location-changed');
                }

                Notification::make()->title(__('magazijn.location.saved_title'))->success()->send();
            });
    }
}

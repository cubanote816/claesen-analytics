<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use App\Filament\Bertels\Magazijn\Resources\StockResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Str;
use Modules\Magazijn\Exceptions\StockChangedException;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\StockCounter;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * KNX-78 S5: change the counted quantity from the office. Only the quantity; it goes through
 * StockCounter::record with the version the modal opened with, so a count made meanwhile by
 * somebody else saves nothing. The history keeps the office user; nothing is edited or deleted.
 */
class CorrectCountAction
{
    public static function make(): Action
    {
        return Action::make('correct_count')
            ->label(fn (): string => __('magazijn.actions.correct_count'))
            ->icon('heroicon-o-pencil-square')
            ->visible(fn (): bool => MagazijnAccess::allows())
            ->modalHeading(fn (Product $record): string => __('magazijn.actions.correct_count').' — '.$record->reference)
            ->modalSubmitActionLabel(fn (): string => __('magazijn.actions.correct_count_submit'))
            ->fillForm(fn (Product $record): array => [
                'quantity' => $record->stock?->quantity === null ? null : StockResource::formatQuantity($record->stock->quantity),
                'expected_version' => $record->stock?->version ?? 0,
            ])
            ->schema([
                TextInput::make('quantity')
                    ->label(fn (): string => __('magazijn.fields.quantity'))
                    // Same rules as StoreCountRequest (the API): up to 3 decimals, 0..999999
                    ->required()
                    ->numeric()
                    ->rules(['decimal:0,3', 'min:0', 'max:999999']),
                Hidden::make('expected_version'),
            ])
            ->action(function (array $data, Product $record, $livewire): void {
                abort_unless(MagazijnAccess::allows(), 403);

                try {
                    app(StockCounter::class)->record(
                        $record,
                        auth()->user(),
                        (string) $data['quantity'],
                        (int) $data['expected_version'],
                        (string) Str::uuid(),
                    );
                } catch (StockChangedException) {
                    Notification::make()
                        ->title(__('magazijn.notifications.stock_changed_title'))
                        ->body(__('magazijn.notifications.stock_changed_body'))
                        ->danger()
                        ->send();

                    return;
                }

                // The record page keeps the product it loaded: show the new count and the new version.
                if ($livewire instanceof ViewRecord) {
                    $livewire->getRecord()->refresh()->load('stock.user');
                }

                Notification::make()
                    ->title(__('magazijn.notifications.count_saved_title'))
                    ->success()
                    ->send();
            });
    }
}

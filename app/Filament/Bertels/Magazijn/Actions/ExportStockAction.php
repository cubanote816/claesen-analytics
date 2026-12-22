<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Modules\Magazijn\Services\StockExport;
use Modules\Magazijn\Support\MagazijnAccess;

/** KNX-78 S4: the same Excel the app downloads (StockExport), counted products or all of them. */
class ExportStockAction
{
    public static function make(): Action
    {
        return Action::make('export')
            ->label(fn (): string => __('magazijn.actions.export'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn (): bool => MagazijnAccess::allows())
            ->modalHeading(fn (): string => __('magazijn.actions.export'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.actions.export_submit'))
            ->schema([
                Select::make('scope')
                    ->label(fn (): string => __('magazijn.export.scope'))
                    ->options(fn (): array => [
                        'counted' => __('magazijn.export.counted'),
                        'all' => __('magazijn.export.all'),
                    ])
                    ->default('counted')
                    ->required()
                    ->in(['counted', 'all'])
                    ->native(false),
            ])
            ->action(function (array $data) {
                abort_unless(MagazijnAccess::allows(), 403);

                $path = tempnam(sys_get_temp_dir(), 'stock');

                try {
                    app(StockExport::class)->write($path, $data['scope'] === 'counted');
                } catch (\Throwable $e) {
                    @unlink($path);

                    throw $e;
                }

                return response()
                    ->download($path, 'bertels-voorraad-'.now()->format('Y-m-d-Hi').'.xlsx', [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->deleteFileAfterSend();
            });
    }
}

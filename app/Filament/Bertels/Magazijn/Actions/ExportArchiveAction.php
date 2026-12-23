<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Modules\Magazijn\Models\InventoryArchiveLine;
use Modules\Magazijn\Services\ArchiveExport;
use Modules\Magazijn\Support\MagazijnAccess;

/** KNX-82 S6: one archived year in the professional Excel layout (ArchiveExport). */
class ExportArchiveAction
{
    /** @return array<int, int> */
    private static function years(): array
    {
        return InventoryArchiveLine::query()->distinct()->orderByDesc('year')->pluck('year', 'year')->all();
    }

    public static function make(): Action
    {
        return Action::make('export')
            ->label(fn (): string => __('magazijn.archive.actions.export'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn (): bool => MagazijnAccess::allows())
            ->modalHeading(fn (): string => __('magazijn.archive.actions.export'))
            ->modalSubmitActionLabel(fn (): string => __('magazijn.actions.export_submit'))
            ->schema([
                Select::make('year')
                    ->label(fn (): string => __('magazijn.archive.fields.year'))
                    ->options(fn (): array => static::years())
                    ->default(fn () => array_key_first(static::years()))
                    ->required()
                    ->in(fn (): array => array_keys(static::years()))
                    ->native(false),
            ])
            ->action(function (array $data) {
                abort_unless(MagazijnAccess::allows(), 403);

                $year = (int) $data['year'];
                $path = tempnam(sys_get_temp_dir(), 'archive');

                try {
                    app(ArchiveExport::class)->write($path, $year);
                } catch (\Throwable $e) {
                    @unlink($path);

                    throw $e;
                }

                return response()
                    ->download($path, "bertels-inventaris-archief-$year.xlsx", [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->deleteFileAfterSend();
            });
    }
}

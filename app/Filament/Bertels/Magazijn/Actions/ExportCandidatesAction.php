<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\BulkAction;
use Illuminate\Support\Collection;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Services\CandidateExport;
use Modules\Magazijn\Support\MagazijnAccess;

/** MAG-11 S5: the selected candidates as an Excel in CAFCA entry order (CandidateExport), for the manual creation. */
class ExportCandidatesAction
{
    public static function bulk(): BulkAction
    {
        return BulkAction::make('export')
            ->label(fn (): string => __('magazijn.candidates.actions.export'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn (): bool => MagazijnAccess::allows())
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) {
                abort_unless(MagazijnAccess::allows(), 403);

                $path = tempnam(sys_get_temp_dir(), 'candidates');

                try {
                    app(CandidateExport::class)->write($path, $records->map(fn (Candidate $candidate): int => $candidate->id)->values()->all());
                } catch (\Throwable $e) {
                    @unlink($path);

                    throw $e;
                }

                return response()
                    ->download($path, 'bertels-nieuwe-producten-'.now()->format('Y-m-d-Hi').'.xlsx', [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->deleteFileAfterSend();
            });
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Services\CandidateMatcher;
use Modules\Magazijn\Support\MagazijnAccess;

/** MAG-11 S5: look again for "Lijkt op…" after the CAFCA sync brought new products. Read only on CAFCA. */
class RefreshCandidateSuggestionsAction
{
    public static function make(): Action
    {
        return Action::make('refresh_suggestions')
            ->label(fn (): string => __('magazijn.candidates.actions.refresh_suggestions'))
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(fn (): bool => MagazijnAccess::allows())
            ->action(function (): void {
                abort_unless(MagazijnAccess::allows(), 403);

                $matcher = app(CandidateMatcher::class);
                $count = 0;
                Candidate::where('status', Candidate::PENDING)->lazyById(100)->each(function (Candidate $candidate) use ($matcher, &$count): void {
                    $matcher->refresh($candidate);
                    $count++;
                });

                Notification::make()->title(__('magazijn.candidates.notifications.suggestions_title', ['count' => $count]))->success()->send();
            });
    }
}

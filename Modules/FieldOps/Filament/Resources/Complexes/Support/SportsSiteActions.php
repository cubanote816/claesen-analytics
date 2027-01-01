<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Resources\Complexes\Support;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Services\ComplexSportsFacilityService;

/**
 * CLA-907 (019 phase 1): the «Sports site» switch — one action for a single site (list column, view and edit
 * page) and two bulk actions. They only call ComplexSportsFacilityService::setForComplexes(), which records who
 * and when and never deletes anything; the dialog shows impactFor() when hiding a site that holds something.
 * Only admin and super_admin see them (same gate as the page, S14 (4)); deleted sites are left alone.
 */
final class SportsSiteActions
{
    public const TOGGLE = 'toggleSportsSite';

    public const HIDE_BULK = 'hideInLightAtlas';

    public const SHOW_BULK = 'showInLightAtlas';

    public static function toggle(): Action
    {
        // One impact lookup per record and request: the dialog asks several times (confirm?, heading, text).
        $impacts = [];
        $impactOf = function (Complex $record) use (&$impacts): SportsSiteImpact {
            return $impacts[$record->getKey()] ??= SportsSiteImpact::for([$record->getKey()]);
        };
        $hiding = fn (?Complex $record): bool => $record !== null && $record->is_sports_facility;

        return Action::make(self::TOGGLE)
            ->label(fn (?Complex $record): string => $hiding($record)
                ? __('fieldops::resource.complexes.actions.hide')
                : __('fieldops::resource.complexes.actions.show'))
            ->icon(fn (?Complex $record): string => $hiding($record) ? 'heroicon-o-eye-slash' : 'heroicon-o-eye')
            ->color(fn (?Complex $record): string => $hiding($record) ? 'warning' : 'success')
            ->visible(fn (?Complex $record): bool => ComplexResource::canAccess() && ! $record?->trashed())
            // Only hiding a site that holds something asks first; showing it again never does. A modal heading or
            // description opens the dialog by itself, so it is hidden explicitly when there is nothing to warn about.
            ->modalHidden(fn (?Complex $record): bool => ! ($hiding($record) && ! $impactOf($record)->isEmpty()))
            ->modalHeading(__('fieldops::resource.complexes.sports_site.hide_heading'))
            ->modalDescription(fn (?Complex $record): ?string => $hiding($record) ? $impactOf($record)->describe() : null)
            ->modalSubmitActionLabel(__('fieldops::resource.complexes.actions.hide'))
            ->action(function (Complex $record): void {
                abort_unless(ComplexResource::canAccess(), 403);

                $show = ! $record->is_sports_facility;
                app(ComplexSportsFacilityService::class)->setForComplexes([$record->getKey()], $show, auth()->user());
                $record->refresh();

                self::notify($show, 1);
            });
    }

    public static function hideBulk(): BulkAction
    {
        return BulkAction::make(self::HIDE_BULK)
            ->label(__('fieldops::resource.complexes.actions.hide'))
            ->icon('heroicon-o-eye-slash')
            ->color('warning')
            ->visible(fn (): bool => ComplexResource::canAccess())
            ->accessSelectedRecords()
            ->requiresConfirmation()
            ->modalHeading(__('fieldops::resource.complexes.sports_site.hide_heading'))
            ->modalDescription(function (Collection $records): string {
                $ids = self::idsToChange($records, hide: true);

                return SportsSiteImpact::for($ids)->describe()
                    ?? trans_choice('fieldops::resource.complexes.sports_site.hide_plain', count($ids), ['count' => count($ids)]);
            })
            ->modalSubmitActionLabel(__('fieldops::resource.complexes.actions.hide'))
            ->action(fn (Collection $records) => self::applyBulk($records, hide: true))
            ->deselectRecordsAfterCompletion();
    }

    public static function showBulk(): BulkAction
    {
        return BulkAction::make(self::SHOW_BULK)
            ->label(__('fieldops::resource.complexes.actions.show'))
            ->icon('heroicon-o-eye')
            ->color('success')
            ->visible(fn (): bool => ComplexResource::canAccess())
            ->accessSelectedRecords()
            ->action(fn (Collection $records) => self::applyBulk($records, hide: false))
            ->deselectRecordsAfterCompletion();
    }

    /**
     * Sites the bulk action really changes: not deleted, and not already in the wanted state (so an unchanged
     * site keeps the name and date of the decision that put it there).
     *
     * @return array<int, int>
     */
    private static function idsToChange(Collection $records, bool $hide): array
    {
        return $records
            ->reject(fn (Complex $record): bool => $record->trashed() || $record->is_sports_facility !== $hide)
            ->map(fn (Complex $record): int => (int) $record->getKey())
            ->values()
            ->all();
    }

    private static function applyBulk(Collection $records, bool $hide): void
    {
        abort_unless(ComplexResource::canAccess(), 403);

        $ids = self::idsToChange($records, $hide);
        $written = app(ComplexSportsFacilityService::class)->setForComplexes($ids, ! $hide, auth()->user());

        self::notify(! $hide, $written);
    }

    private static function notify(bool $shown, int $count): void
    {
        Notification::make()
            ->success()
            ->title(trans_choice(
                $shown
                    ? 'fieldops::resource.complexes.sports_site.shown_notification'
                    : 'fieldops::resource.complexes.sports_site.hidden_notification',
                $count,
                ['count' => $count],
            ))
            ->send();
    }
}

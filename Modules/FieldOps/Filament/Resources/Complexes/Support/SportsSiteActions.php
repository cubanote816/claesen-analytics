<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Resources\Complexes\Support;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ListComplexes;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Services\ComplexSportsFacilityService;

/**
 * CLA-907 (019 phase 1): the «Sports site» switch — one action for a single site (list column, view and edit
 * page) and two bulk actions. They only call ComplexSportsFacilityService::setForComplexes(), which records who
 * and when and never deletes anything; the dialog shows impactFor() when hiding a site that holds something.
 * Only admin and super_admin see them (same gate as the page, S14 (4)); deleted sites are left alone.
 *
 * CLA-912 adds the two «confirm» bulk actions of the «To review» tab: «Sports site» and «Not a sports site». They
 * record the manual decision through the same service (who and when), which takes the site out of «To review»; the
 * second one hides it and warns with the same impact text as hiding. They only act on sites that are in «To review».
 *
 * CLA-933: in the «To review» tab those two are the ONLY actions, in bulk and on the row (they used to sit next to
 * «Hide in LightAtlas», which does the same as «Not a sports site»). So there «Hide / Show in LightAtlas» (bulk), the
 * restore bulk action and the click on the «Sports site» column are off; the row gets the two confirm actions as icon
 * buttons. Every other tab keeps what it had.
 */
final class SportsSiteActions
{
    public const TOGGLE = 'toggleSportsSite';

    public const HIDE_BULK = 'hideInLightAtlas';

    public const SHOW_BULK = 'showInLightAtlas';

    public const CONFIRM_SPORTS_BULK = 'confirmSportsSite';

    public const CONFIRM_NOT_SPORTS_BULK = 'confirmNotSportsSite';

    public const CONFIRM_SPORTS_ROW = 'confirmSportsSiteRow';

    public const CONFIRM_NOT_SPORTS_ROW = 'confirmNotSportsSiteRow';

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
            ->visible(fn (?Complex $record, \Livewire\Component $livewire): bool => ComplexResource::canAccess()
                && ! $record?->trashed()
                && ! self::isToReviewTab($livewire))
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
            ->visible(fn (\Livewire\Component $livewire): bool => ComplexResource::canAccess() && ! self::isToReviewTab($livewire))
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
            ->visible(fn (\Livewire\Component $livewire): bool => ComplexResource::canAccess() && ! self::isToReviewTab($livewire))
            ->accessSelectedRecords()
            ->action(fn (Collection $records) => self::applyBulk($records, hide: false))
            ->deselectRecordsAfterCompletion();
    }

    /** «To review» tab: the office confirms the sites are sports facilities. They stay shown; the decision is recorded. */
    public static function confirmSportsBulk(): BulkAction
    {
        return BulkAction::make(self::CONFIRM_SPORTS_BULK)
            ->label(__('fieldops::resource.complexes.actions.confirm_sports'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn (\Livewire\Component $livewire): bool => self::inToReviewTab($livewire))
            ->accessSelectedRecords()
            ->action(fn (Collection $records) => self::applyConfirm($records, sports: true))
            ->deselectRecordsAfterCompletion();
    }

    /** «To review» tab: the office confirms the sites are NOT sports facilities. They are hidden in LightAtlas (CLA-907 warning). */
    public static function confirmNotSportsBulk(): BulkAction
    {
        return BulkAction::make(self::CONFIRM_NOT_SPORTS_BULK)
            ->label(__('fieldops::resource.complexes.actions.confirm_not_sports'))
            ->icon('heroicon-o-eye-slash')
            ->color('warning')
            ->visible(fn (\Livewire\Component $livewire): bool => self::inToReviewTab($livewire))
            ->accessSelectedRecords()
            ->requiresConfirmation()
            ->modalHeading(__('fieldops::resource.complexes.sports_site.confirm_not_sports_heading'))
            ->modalDescription(function (Collection $records): string {
                $ids = self::idsToConfirm($records);

                return SportsSiteImpact::for($ids)->describe()
                    ?? trans_choice('fieldops::resource.complexes.sports_site.hide_plain', count($ids), ['count' => count($ids)]);
            })
            ->modalSubmitActionLabel(__('fieldops::resource.complexes.actions.confirm_not_sports'))
            ->action(fn (Collection $records) => self::applyConfirm($records, sports: false))
            ->deselectRecordsAfterCompletion();
    }

    /** «To review» tab: the row version of «Sports site» (icon button; the label is its tooltip). */
    public static function confirmSportsRow(): Action
    {
        $label = __('fieldops::resource.complexes.actions.confirm_sports');

        return Action::make(self::CONFIRM_SPORTS_ROW)
            ->label($label)
            ->tooltip($label)
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->iconButton()
            ->visible(fn (Complex $record, \Livewire\Component $livewire): bool => self::inToReviewTab($livewire) && $record->isToReview())
            ->action(fn (Complex $record) => self::applyConfirm(collect([$record]), sports: true));
    }

    /** «To review» tab: the row version of «Not a sports site»; it warns first with the impact text of hiding. */
    public static function confirmNotSportsRow(): Action
    {
        $label = __('fieldops::resource.complexes.actions.confirm_not_sports');

        return Action::make(self::CONFIRM_NOT_SPORTS_ROW)
            ->label($label)
            ->tooltip($label)
            ->icon('heroicon-o-eye-slash')
            ->color('warning')
            ->iconButton()
            ->visible(fn (Complex $record, \Livewire\Component $livewire): bool => self::inToReviewTab($livewire) && $record->isToReview())
            ->requiresConfirmation()
            ->modalHeading(__('fieldops::resource.complexes.sports_site.confirm_not_sports_heading'))
            ->modalDescription(function (Complex $record): string {
                $ids = self::idsToConfirm(collect([$record]));

                return SportsSiteImpact::for($ids)->describe()
                    ?? trans_choice('fieldops::resource.complexes.sports_site.hide_plain', count($ids), ['count' => count($ids)]);
            })
            ->modalSubmitActionLabel($label)
            ->action(fn (Complex $record) => self::applyConfirm(collect([$record]), sports: false));
    }

    /** True on the list page while its «To review» tab is open (no access check: see inToReviewTab()). */
    public static function isToReviewTab(\Livewire\Component $livewire): bool
    {
        return $livewire instanceof ListComplexes && $livewire->activeTab === ListComplexes::TAB_TO_REVIEW;
    }

    private static function inToReviewTab(\Livewire\Component $livewire): bool
    {
        return ComplexResource::canAccess() && self::isToReviewTab($livewire);
    }

    /**
     * Sites a confirmation really decides: the ones still in «To review» (a review reason, nobody decided by hand,
     * not deleted), so a decision somebody else already made keeps its name and date.
     *
     * @return array<int, int>
     */
    private static function idsToConfirm(Collection $records): array
    {
        return $records
            ->filter(fn (Complex $record): bool => $record->isToReview())
            ->map(fn (Complex $record): int => (int) $record->getKey())
            ->values()
            ->all();
    }

    private static function applyConfirm(Collection $records, bool $sports): void
    {
        abort_unless(ComplexResource::canAccess(), 403);

        $ids = self::idsToConfirm($records);
        $written = app(ComplexSportsFacilityService::class)->setForComplexes($ids, $sports, auth()->user());

        Notification::make()
            ->success()
            ->title(trans_choice(
                $sports
                    ? 'fieldops::resource.complexes.sports_site.confirm_sports_notification'
                    : 'fieldops::resource.complexes.sports_site.confirm_not_sports_notification',
                $written,
                ['count' => $written],
            ))
            ->send();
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

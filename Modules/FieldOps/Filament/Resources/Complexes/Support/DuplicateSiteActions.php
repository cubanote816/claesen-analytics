<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Resources\Complexes\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Services\ComplexDuplicateService;

/**
 * CLA-938 (019 phase 3, slice R2): «Duplicate of…» and «Not a duplicate», on the view and edit pages of a site, and the
 * chip, the list badge and the candidates they use. They only call ComplexDuplicateService (markAsDuplicate / unmark /
 * candidatesFor / impactFor), which keeps every rule (S18 (1): both sites with equipment is refused, nothing is moved or
 * deleted) and records who and when. Only who can edit complexes in the backoffice (admin / super_admin) sees or runs them.
 *
 * Every text is a closure: Filament builds the actions before Livewire puts the language of the page back.
 */
final class DuplicateSiteActions
{
    public const MARK = 'markDuplicate';

    public const UNMARK = 'unmarkDuplicate';

    /** Most sites a search returns. */
    private const SEARCH_LIMIT = 50;

    /** Most duplicates a kept site lists as chips before «+N more». */
    public const CHIP_LIMIT = 5;

    public static function mark(): Action
    {
        // One impact lookup per record and request: the dialog asks for its text more than once.
        $impacts = [];

        return Action::make(self::MARK)
            ->label(fn (): string => __('fieldops::resource.complexes.actions.mark_duplicate'))
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->visible(fn (?Complex $record): bool => self::canEdit($record) && ! $record->trashed() && ! $record->isDuplicate())
            ->modalHeading(fn (): string => __('fieldops::resource.complexes.duplicates.mark_heading'))
            ->modalDescription(function (Complex $record) use (&$impacts): string {
                return $impacts[$record->getKey()] ??= self::impactText($record);
            })
            ->modalSubmitActionLabel(fn (): string => __('fieldops::resource.complexes.actions.mark_duplicate'))
            ->schema([
                Select::make('kept_complex_id')
                    ->label(fn (): string => __('fieldops::resource.complexes.duplicates.kept_label'))
                    ->helperText(fn (): string => __('fieldops::resource.complexes.duplicates.kept_help'))
                    ->required()
                    ->searchable()
                    ->options(fn (Complex $record): array => self::candidateOptions($record))
                    ->getSearchResultsUsing(fn (string $search, Complex $record): array => self::searchResults($record, $search))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => self::optionLabel($value)),
            ])
            ->action(function (Complex $record, array $data, Action $action): void {
                abort_unless(self::canEdit($record), 403);

                $kept = Complex::withTrashed()->find($data['kept_complex_id'] ?? null);

                try {
                    if ($kept === null) {
                        throw ValidationException::withMessages([
                            ComplexDuplicateService::ERROR_KEY => __('fieldops::resource.complexes.duplicates.errors.deleted'),
                        ]);
                    }

                    app(ComplexDuplicateService::class)->markAsDuplicate($record, $kept, auth()->user());
                } catch (ValidationException $e) {
                    // The service refused and wrote nothing: say why and keep the dialog open.
                    Notification::make()
                        ->danger()
                        ->title(__('fieldops::resource.complexes.duplicates.refused'))
                        ->body((string) collect($e->errors())->flatten()->first())
                        ->persistent()
                        ->send();

                    $action->halt();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title(__('fieldops::resource.complexes.duplicates.marked_notification', [
                        'name' => $record->name,
                        'kept' => $kept->name,
                    ]))
                    ->send();
            });
    }

    public static function unmark(): Action
    {
        return Action::make(self::UNMARK)
            ->label(fn (): string => __('fieldops::resource.complexes.actions.unmark_duplicate'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->visible(fn (?Complex $record): bool => self::canEdit($record) && $record->isDuplicate())
            ->requiresConfirmation()
            ->modalHeading(fn (): string => __('fieldops::resource.complexes.duplicates.unmark_heading'))
            ->modalDescription(fn (): string => __('fieldops::resource.complexes.duplicates.unmark_description'))
            ->modalSubmitActionLabel(fn (): string => __('fieldops::resource.complexes.actions.unmark_duplicate'))
            ->action(function (Complex $record): void {
                abort_unless(self::canEdit($record), 403);

                app(ComplexDuplicateService::class)->unmark($record, auth()->user());
                $record->refresh();

                Notification::make()
                    ->success()
                    ->title(__('fieldops::resource.complexes.duplicates.unmarked_notification', ['name' => $record->name]))
                    ->send();
            });
    }

    /**
     * The sites at the same address (ComplexDuplicateService::candidatesFor), as select options: id => «name · client · city».
     *
     * @return array<int, string>
     */
    public static function candidateOptions(Complex $complex): array
    {
        return app(ComplexDuplicateService::class)->candidatesFor($complex)
            ->mapWithKeys(fn (Complex $candidate): array => [$candidate->getKey() => self::label($candidate)])
            ->all();
    }

    /**
     * Any other live site that is not a duplicate itself, found by name, street, city or client name (the LIKE
     * wildcards the person types are plain text). The service still judges the pair when the action runs.
     *
     * @return array<int, string>
     */
    public static function searchResults(Complex $complex, string $search): array
    {
        $search = trim($search);

        if ($search === '') {
            return [];
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return Complex::query()
            ->notDuplicates()
            ->whereKeyNot($complex->getKey())
            ->where(fn ($query) => $query
                ->where('fo_complexes.name', 'like', $like)
                ->orWhere('fo_complexes.street', 'like', $like)
                ->orWhere('fo_complexes.city', 'like', $like)
                ->orWhereHas('client', fn ($client) => $client->where('name', 'like', $like)))
            ->with('client:id,name')
            ->orderBy('fo_complexes.name')
            ->orderBy('fo_complexes.id')
            ->limit(self::SEARCH_LIMIT)
            ->get()
            ->mapWithKeys(fn (Complex $found): array => [$found->getKey() => self::label($found)])
            ->all();
    }

    private static function optionLabel(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        $complex = Complex::withTrashed()->with('client:id,name')->find((int) $value);

        return $complex ? self::label($complex) : null;
    }

    /** «Name · Client · City»: what tells two sites apart in a list (a part that is empty is left out). */
    private static function label(Complex $complex): string
    {
        return collect([$complex->name, $complex->client?->name, $complex->city])
            ->filter(fn (?string $part): bool => filled($part))
            ->implode(' · ');
    }

    /** What is hidden with the site, from ComplexDuplicateService::impactFor() (the same counts as hiding it). */
    private static function impactText(Complex $record): string
    {
        $counts = app(ComplexDuplicateService::class)->impactFor([$record->getKey()])[$record->getKey()] ?? [];

        $items = [];
        foreach (SportsSiteImpact::COUNTS as $key => $language) {
            if ((int) ($counts[$key] ?? 0) > 0) {
                $items[] = trans_choice(
                    "fieldops::resource.complexes.sports_site.counts.{$language}",
                    (int) $counts[$key],
                    ['count' => (int) $counts[$key]],
                );
            }
        }

        return $items === []
            ? __('fieldops::resource.complexes.duplicates.impact_none')
            : __('fieldops::resource.complexes.duplicates.impact', ['items' => implode(', ', $items)]);
    }

    /**
     * Chips of the site page: «Duplicate of <kept>» (a link to the site that stays) on a duplicate, and one
     * «Duplicate: <name>» link per duplicate (the first few, then «+N more») on the site that stays.
     *
     * @return array<int, array{label: string, color: string, url: string}|array{label: string, color: string}>
     */
    public static function chips(Complex $record): array
    {
        $chips = [];

        if ($record->isDuplicate()) {
            $kept = Complex::withTrashed()->find($record->duplicate_of_complex_id, ['id', 'name']);

            if ($kept !== null) {
                $chips[] = [
                    'label' => __('fieldops::resource.complexes.duplicates.chip_of', ['name' => $kept->name]),
                    'color' => 'warning',
                    'url' => ComplexResource::getUrl('view', ['record' => $kept]),
                ];
            }
        }

        $query = Complex::query()->where('duplicate_of_complex_id', $record->getKey());
        $total = (clone $query)->count();

        if ($total > 0) {
            foreach ($query->orderBy('name')->orderBy('id')->limit(self::CHIP_LIMIT)->get(['id', 'name']) as $duplicate) {
                $chips[] = [
                    'label' => __('fieldops::resource.complexes.duplicates.chip_has', ['name' => $duplicate->name]),
                    'color' => 'gray',
                    'url' => ComplexResource::getUrl('view', ['record' => $duplicate]),
                ];
            }

            if ($total > self::CHIP_LIMIT) {
                $chips[] = [
                    'label' => trans_choice('fieldops::resource.complexes.duplicates.chip_more', $total - self::CHIP_LIMIT, ['count' => $total - self::CHIP_LIMIT]),
                    'color' => 'gray',
                ];
            }
        }

        return $chips;
    }

    /**
     * Text under the name in the list: the client, and a small badge when the site is a duplicate. A site that is
     * not a duplicate gets the plain client name, as before.
     */
    public static function listDescription(Complex $record): string|Htmlable|null
    {
        $client = $record->client?->name;

        if (! $record->isDuplicate()) {
            return $client;
        }

        $badge = \Illuminate\Support\Facades\Blade::render(
            '<x-filament::badge size="sm" color="warning">{{ $label }}</x-filament::badge>',
            ['label' => __('fieldops::resource.complexes.duplicates.badge')],
        );

        return new HtmlString(
            ($client !== null ? e($client) : '').'<span class="block mt-1">'.$badge.'</span>'
        );
    }

    private static function canEdit(?Complex $record): bool
    {
        return $record !== null && ComplexResource::canAccess() && ComplexResource::canEdit($record);
    }
}

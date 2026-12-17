<?php

declare(strict_types=1);

namespace Modules\Website\Models\Concerns;

use Illuminate\Support\Collection as SupportCollection;
use Modules\Intelligence\Models\TranslationState;

/**
 * Where the human source of a `value` {nl,fr,en,de} lives (CLA-823). Used by the models whose
 * text is typed once and relocated by the AI engine (SiteSetting, ContentEntry); the using class
 * defines LOCALES and getTranslations().
 */
trait ResolvesSourceLocale
{
    /** @return SupportCollection<string, TranslationState> locale => state of this row's `value` */
    public function translationStates(): SupportCollection
    {
        if (! $this->exists) {
            return collect();
        }

        return TranslationState::query()
            ->where('translatable_type', $this->getMorphClass())
            ->where('translatable_id', $this->getKey())
            ->where('attribute', 'value')
            ->get()
            ->keyBy('locale');
    }

    /**
     * The locale the source text (the last human save) lives in; null when the row holds no text or
     * is not translatable.
     *
     * The source slot is the one filled slot with no translation state: every translation the
     * engine writes has a state row, the source never has. A row without a known source (legacy
     * data typed in four boxes) has several such slots: nl, else the first filled one. When every
     * filled slot has a state, the source recorded by those states wins.
     *
     * @param  SupportCollection<string, TranslationState>|null  $states  preloaded by the caller
     */
    public function sourceLocale(?SupportCollection $states = null): ?string
    {
        $filled = array_keys(array_filter(
            $this->getTranslations('value'),
            fn (string $text): bool => trim($text) !== '',
        ));

        if ($filled === []) {
            return null;
        }

        $states ??= $this->translationStates();
        $filled = array_values(array_unique(array_intersect(array_merge(static::LOCALES, $filled), $filled)));
        $withoutState = array_values(array_filter($filled, fn (string $locale): bool => ! $states->has($locale)));

        if (count($withoutState) === 1) {
            return $withoutState[0];
        }

        if ($withoutState === []) {
            foreach ($filled as $locale) {
                $recorded = $states->get($locale)?->source_locale;

                if (is_string($recorded) && in_array($recorded, $filled, true)) {
                    return $recorded;
                }
            }
        }

        $candidates = $withoutState ?: $filled;

        return in_array('nl', $candidates, true) ? 'nl' : $candidates[0];
    }

    public function sourceText(?SupportCollection $states = null): ?string
    {
        $locale = $this->sourceLocale($states);

        return $locale === null ? null : $this->getTranslations('value')[$locale];
    }
}

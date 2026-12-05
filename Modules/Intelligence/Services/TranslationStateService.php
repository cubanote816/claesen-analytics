<?php

declare(strict_types=1);

namespace Modules\Intelligence\Services;

use Illuminate\Database\Eloquent\Model;
use Modules\Intelligence\Models\TranslationState;

/**
 * CLA-611: read/write access to the per-(attribute, locale) translation
 * state, plus the derived public-visibility rule (gap G2 and the "estado
 * público derivado, no declarado" requirement).
 *
 * An entity is "approved" in a locale ONLY when every tracked translatable
 * attribute of that entity is reviewed|published — computed from the state
 * rows on every read, never a hand-editable flag.
 */
class TranslationStateService
{
    /**
     * @return array<string, string> attribute => status for the given locale
     */
    public function statusesForAttributeLocales(Model $model, array $attributes, string $locale): array
    {
        return TranslationState::query()
            ->where('translatable_type', $model->getMorphClass())
            ->where('translatable_id', $model->getKey())
            ->whereIn('attribute', $attributes)
            ->where('locale', $locale)
            ->pluck('status', 'attribute')
            ->all();
    }

    /**
     * Worst status across the given attributes for one locale — the public
     * per-locale translation_status of an entity. Attributes WITHOUT any
     * state row count as machine when they carry a value and missing when
     * they don't (legacy data: never silently approved).
     *
     * @param  array<string>  $attributes
     */
    public function entityStatusForLocale(Model $model, array $attributes, string $locale): string
    {
        $states = $this->statusesForAttributeLocales($model, $attributes, $locale);
        $statuses = [];

        foreach ($attributes as $attribute) {
            $statuses[] = $states[$attribute]
                ?? $this->legacyStatusFor($model, $attribute, $locale);
        }

        return TranslationState::worstOf($statuses);
    }

    private function legacyStatusFor(Model $model, string $attribute, string $locale): string
    {
        $hasValue = method_exists($model, 'getTranslation')
            && filled($model->getTranslation($attribute, $locale, false));

        return $hasValue ? TranslationState::STATUS_MACHINE : TranslationState::STATUS_MISSING;
    }

    public function recordState(
        Model $model,
        string $attribute,
        string $locale,
        string $status,
        ?string $sourceLocale = null,
        ?string $sourceHash = null,
        ?int $glossaryVersion = null,
        ?string $error = null,
    ): TranslationState {
        $state = TranslationState::query()->updateOrCreate(
            [
                'translatable_type' => $model->getMorphClass(),
                'translatable_id' => $model->getKey(),
                'attribute' => $attribute,
                'locale' => $locale,
            ],
            array_filter([
                'site_id' => $model->getAttribute('site_id'),
                'status' => $status,
                'source_locale' => $sourceLocale,
                'source_hash' => $sourceHash,
                'glossary_version' => $glossaryVersion,
            ], fn ($value) => $value !== null) + [
                // CLA-694: always written, so a later success clears the
                // reason of an earlier failure instead of keeping it.
                'error' => $error,
            ]
        );

        // CLA-780 S7: a failure that repeats with the same error changes no column, so
        // updated_at would never move and the oldest-first nightly retry would keep picking the
        // same rows. Touch it so a persistently failing row goes to the back of the queue.
        if ($status === TranslationState::STATUS_FAILED && ! $state->wasRecentlyCreated && ! $state->wasChanged()) {
            $state->touch();
        }

        return $state;
    }

    /**
     * CLA-780 S5: recordState() unless a human approved the locale (reviewed|published). The state
     * row is read FOR UPDATE, so called inside LockedTranslationWriter's transaction an approval
     * cannot slip in between the check and the write. Returns null when it left the state alone.
     */
    public function recordStateUnlessApproved(
        Model $model,
        string $attribute,
        string $locale,
        string $status,
        ?string $sourceLocale = null,
        ?string $sourceHash = null,
        ?int $glossaryVersion = null,
        ?string $error = null,
    ): ?TranslationState {
        $current = TranslationState::query()
            ->where('translatable_type', $model->getMorphClass())
            ->where('translatable_id', $model->getKey())
            ->where('attribute', $attribute)
            ->where('locale', $locale)
            ->lockForUpdate()
            ->value('status');

        if (in_array($current, [TranslationState::STATUS_REVIEWED, TranslationState::STATUS_PUBLISHED], true)) {
            return null;
        }

        return $this->recordState($model, $attribute, $locale, $status, $sourceLocale, $sourceHash, $glossaryVersion, $error);
    }

    /**
     * CLA-780 S5: has a human approved this locale (reviewed|published)? AI writers must not
     * replace the value or the state of an approved locale.
     */
    public function isApproved(Model $model, string $attribute, string $locale): bool
    {
        return in_array(
            $this->stateFor($model, $attribute, $locale)?->status,
            [TranslationState::STATUS_REVIEWED, TranslationState::STATUS_PUBLISHED],
            true
        );
    }

    public function stateFor(Model $model, string $attribute, string $locale): ?TranslationState
    {
        return TranslationState::query()
            ->where('translatable_type', $model->getMorphClass())
            ->where('translatable_id', $model->getKey())
            ->where('attribute', $attribute)
            ->where('locale', $locale)
            ->first();
    }
}

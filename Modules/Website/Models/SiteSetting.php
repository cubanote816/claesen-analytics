<?php

declare(strict_types=1);

namespace Modules\Website\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Concerns\BelongsToSite;
use Modules\Core\Services\OrganizationContext;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Traits\HasAiTranslations;
use Modules\Website\Database\Factories\SiteSettingFactory;
use Modules\Website\Services\PublicLocalePolicy;
use Modules\Website\Services\StaticSitePublicationService;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * F3/CLA-469 of the multi-organization program — docs/ai/adr-multi-organization.md.
 *
 * A whitelisted key/value settings row per site — see the create-table
 * migration's docblock. `key` is validated at the application layer against
 * config('website.site_settings.allowed_keys'), never a DB enum.
 *
 * `value` is always stored as JSON; `resolvedValue()`/`setResolvedValue()`
 * interpret it according to `type` ('translatable' => locale-keyed array,
 * handled through this model's own accessor rather than Spatie's
 * HasTranslations trait, because a single model here represents settings of
 * different types — HasTranslations expects every translatable attribute to
 * always be translatable, which isn't true of this table's `value` column).
 *
 * CLA-823 — a `translatable` key is typed ONCE (the "source text"); the AI engine
 * (HasAiTranslations) detects its language, relocates it to that locale and translates
 * the other three. Other types never reach the translator. The model duck-types the
 * Spatie reads the engine and Translation review make (getTranslations / getTranslation /
 * setTranslation on `value`) instead of using HasTranslations, for the reason above.
 *
 * Review mode is fixed to `review` (company facts such as opening hours must not go live
 * on a machine guess): a translation is served on /v1/website/settings only after an
 * editor approves it in Translation review. See publicValue().
 */
class SiteSetting extends Model
{
    use BelongsToSite;
    use HasAiTranslations {
        scheduleTranslationJob as protected scheduleAiTranslationJob;
    }
    use HasFactory;
    use LogsActivity;

    /** The four locales of the system, in the order a source is looked up (nl first). */
    public const LOCALES = ['nl', 'fr', 'en', 'de'];

    /** Setting-level review default (CLA-823): every translatable key waits for approval. */
    public const TRANSLATION_MODE_REVIEW = 'review';

    public const TYPE_TRANSLATABLE = 'translatable';

    public const TYPE_TEXT = 'text';

    public const TYPE_JSON = 'json';

    protected $table = 'website_site_settings';

    protected $fillable = [
        'site_id',
        'key',
        'value',
        'type',
    ];

    protected $casts = [
        'value' => 'array',
    ];

    protected static function newFactory(): SiteSettingFactory
    {
        return SiteSettingFactory::new();
    }

    protected static function booted(): void
    {
        static::saved(fn (self $setting) => self::forgetCacheFor($setting->site_id));
        static::deleted(fn (self $setting) => self::forgetCacheFor($setting->site_id));
    }

    private static function cacheKeyFor(int $siteId): string
    {
        return "website.site-settings.{$siteId}";
    }

    private static function forgetCacheFor(int $siteId): void
    {
        Cache::forget(self::cacheKeyFor($siteId));
    }

    /**
     * Cached-per-site read for the public API. Site scoping happens BOTH
     * through BelongsToSite's global scope (inert while
     * config('organizations.enforce') is off, ADR D4) AND an explicit
     * `site_id` filter keyed to the resolved site — the resolved site id is
     * already needed for the cache key, so the read never mixes two sites'
     * settings under one key NOR under one result set, regardless of the
     * enforcement flag (CLA-479 dynamic part: a ?site= request resolves a
     * second site today even with enforcement off).
     *
     * CLA-522 pattern, applied here for the same reason: this app's real
     * cache store is 'database' and unserialize()s with a narrow
     * allowed_classes list (config/cache.php's serializable_classes, dates
     * only since CLA-649), which can never reconstruct an Eloquent
     * Collection — Cache::remember()-ing one directly comes back as
     * __PHP_Incomplete_Class on the very next request. Caching the plain
     * array form and rehydrating to a real Collection on read survives
     * that lockdown; PHPUnit's 'array' cache store never round-trips
     * through real serialization, which is why this was invisible to
     * every test in CLA-469's original closure.
     */
    public static function cachedForCurrentSite(): Collection
    {
        $siteId = app(OrganizationContext::class)->siteId();

        if ($siteId === null) {
            return static::query()->get();
        }

        $rows = Cache::remember(
            self::cacheKeyFor($siteId),
            3600,
            fn () => static::query()
                ->where('site_id', $siteId)
                ->get()
                ->map->getAttributes()->all()
        );

        return static::hydrate($rows);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * The type => value-shape map this model's `key`/`type` must obey.
     * Adding a new allowed key is a config change, never a migration.
     */
    public static function allowedKeys(): array
    {
        return config('website.site_settings.allowed_keys', []);
    }

    public static function isAllowedKey(string $key): bool
    {
        return array_key_exists($key, self::allowedKeys());
    }

    public static function typeForKey(string $key): ?string
    {
        return self::allowedKeys()[$key] ?? null;
    }

    /**
     * Resolves `value` for the current app locale when `type` is
     * 'translatable' (falls back to the first available translation rather
     * than null, same tolerance Spatie\Translatable applies), or returns it
     * verbatim for 'text'/'json'.
     */
    public function resolvedValue(): mixed
    {
        if ($this->type !== self::TYPE_TRANSLATABLE) {
            return $this->value;
        }

        $translations = is_array($this->value) ? $this->value : [];

        return $translations[app()->getLocale()]
            ?? $translations[config('app.fallback_locale')]
            ?? Arr::first($translations);
    }

    // ─── CLA-823: AI translation of `translatable` keys ──────────────────────

    public static function translationMode(): string
    {
        return self::TRANSLATION_MODE_REVIEW;
    }

    /** Only a translatable key that holds text goes to the translator; no other type ever does. */
    public function getAiTranslatableAttributes(): array
    {
        return $this->type === self::TYPE_TRANSLATABLE ? ['value'] : [];
    }

    public function getAiTranslationContext(): string
    {
        return "Company fact of an electrical contractor's website ({$this->key}: opening hours or the country of the address). Plain text only: never add HTML or Markdown; keep numbers, times and proper nouns unchanged.";
    }

    /** The engine relocates even a one-word text ("Belgique", "By appointment") to its detected locale. */
    public function aiRelocationMinWords(): int
    {
        return 1;
    }

    private static bool $aiTranslationSuppressed = false;

    /** Run `$callback` without queueing the translation job (seeders/importers that store all four). */
    public static function withoutAiTranslation(\Closure $callback): mixed
    {
        $previous = self::$aiTranslationSuppressed;
        self::$aiTranslationSuppressed = true;

        try {
            return $callback();
        } finally {
            self::$aiTranslationSuppressed = $previous;
        }
    }

    protected static function scheduleTranslationJob(object $model): void
    {
        if (! self::$aiTranslationSuppressed) {
            static::scheduleAiTranslationJob($model);
        }
    }

    /**
     * The engine reads the locale map of an attribute (Spatie's HasTranslations shape).
     *
     * @return array<string, string>
     */
    public function getTranslations(?string $key = null, ?array $allowedLocales = null): array
    {
        if (($key !== null && $key !== 'value') || $this->type !== self::TYPE_TRANSLATABLE) {
            return [];
        }

        $value = $this->value;

        return is_array($value)
            ? array_filter($value, fn ($text, $locale): bool => is_string($text) && in_array($locale, $allowedLocales ?? array_keys($value), true), ARRAY_FILTER_USE_BOTH)
            : [];
    }

    public function getTranslation(string $key, string $locale, bool $useFallbackLocale = true): ?string
    {
        $translations = $this->getTranslations($key);

        if (array_key_exists($locale, $translations)) {
            return $translations[$locale];
        }

        return $useFallbackLocale ? ($translations[config('app.fallback_locale')] ?? null) : null;
    }

    public function setTranslation(string $key, string $locale, mixed $value): static
    {
        if ($key === 'value' && $this->type === self::TYPE_TRANSLATABLE) {
            $this->value = [...$this->getTranslations('value'), $locale => $value];
        }

        return $this;
    }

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
        $filled = array_values(array_intersect(array_merge(self::LOCALES, $filled), $filled));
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

    /**
     * What the editor typed, saved as the new human source. One text, no locale: it is stored in
     * the slot of the language it was most likely written in (the row's current source, else the
     * editor's panel locale) and the engine — queued by the model event, with relocation on —
     * detects the real language, moves the text there and translates the other three.
     *
     * The previous translations and their states are dropped with the old text: they translate a
     * text that no longer exists, and an approved one must never be served for the new one. An
     * unchanged text writes nothing (translations and approvals survive a re-save).
     */
    public static function saveSourceText(int $siteId, string $key, string $text): self
    {
        $text = trim($text);
        $row = static::query()->where('site_id', $siteId)->where('key', $key)->first();

        if ($row !== null && trim((string) $row->sourceText()) === $text && $row->type === self::TYPE_TRANSLATABLE) {
            return $row;
        }

        $guess = $row?->sourceLocale();
        $guess ??= in_array(app()->getLocale(), self::LOCALES, true) ? app()->getLocale() : 'nl';
        $previousLocale = app()->getLocale();

        // The engine takes the source locale from the app locale at save time.
        app()->setLocale($guess);

        try {
            return DB::transaction(function () use ($siteId, $key, $text, $guess, $row): self {
                if ($row !== null) {
                    TranslationState::query()
                        ->where('translatable_type', $row->getMorphClass())
                        ->where('translatable_id', $row->getKey())
                        ->where('attribute', 'value')
                        ->delete();
                }

                return static::query()->updateOrCreate(
                    ['site_id' => $siteId, 'key' => $key],
                    ['value' => $text === '' ? [] : [$guess => $text], 'type' => self::TYPE_TRANSLATABLE],
                );
            });
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    /**
     * The value for the public API (GET /v1/website/settings) in the request locale.
     *
     * Non-translatable: verbatim. Translatable: a locale is served only when it has no state row
     * (the human source, typed by a person) or an approved one (reviewed/published); any other
     * state (machine, stale, needs_review, failed) is never served, not even as the source.
     * Strict sites (Electro Bertels) omit the key when the REQUESTED locale is not served (absent,
     * empty, unapproved). On tolerant sites (Claesen) a requested locale holding an unapproved
     * draft walks locale → nl → en → first served one; anything else resolves as before.
     *
     * @param  SupportCollection<string, TranslationState>|null  $states
     */
    public function publicValue(?SupportCollection $states = null): mixed
    {
        if ($this->type !== self::TYPE_TRANSLATABLE) {
            return $this->resolvedValue();
        }

        $states ??= $this->translationStates();
        $all = $this->getTranslations('value');

        $served = array_filter($all, fn (string $text, string $locale): bool => in_array(
            $states->get($locale)?->status,
            [null, TranslationState::STATUS_REVIEWED, TranslationState::STATUS_PUBLISHED],
            true,
        ), ARRAY_FILTER_USE_BOTH);

        $locale = app()->getLocale();

        if (! filled($served[$locale] ?? null) && PublicLocalePolicy::isStrict()) {
            return null;
        }

        if (filled($all[$locale] ?? null) && ! array_key_exists($locale, $served)) {
            return PublicLocalePolicy::resolve($served, $locale);
        }

        return $served[$locale]
            ?? $served[config('app.fallback_locale')]
            ?? Arr::first($served);
    }

    /**
     * Called by TranslateModelAttributesJob after it wrote translations quietly (no model events):
     * the site has something new to publish and the cached settings are stale.
     *
     * @param  array<string, list<string>>  $locales
     */
    public function afterAiTranslationsWritten(array $locales): void
    {
        self::forgetCacheFor($this->site_id);
        app(StaticSitePublicationService::class)->markContentChanged($this->site_id);
    }
}

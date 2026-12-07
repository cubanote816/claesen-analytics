<?php

declare(strict_types=1);

namespace Modules\Website\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Models\Concerns\BelongsToSite;
use Modules\Core\Models\Concerns\SiteImageConversions;
use Modules\Core\Models\Site;
use Modules\Core\Services\OrganizationContext;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Intelligence\Traits\HasAiTranslations;
use Modules\Website\Database\Factories\AnnouncementFactory;
use Modules\Website\Services\StaticSitePublicationService;
use Modules\Website\Support\AnnouncementCtaUrlNormalizer;
use Modules\Website\Support\AnnouncementHtml;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * F3/CLA-469 of the multi-organization program — docs/ai/adr-multi-organization.md.
 *
 * A short-lived public notice per site — see the create-table migration's
 * docblock for how this differs from SiteSetting. `status` is the editorial
 * gate; `starts_at`/`ends_at` is the separate date window. scopeInPublicFeed()
 * (CLA-790 S3) serves published announcements that have not expired — a
 * future `starts_at` is included on purpose (the browser filters by date);
 * draft/archived ones are never public.
 */
class Announcement extends Model implements HasMedia
{
    use BelongsToSite;
    use HasAiTranslations;
    use HasFactory;
    use HasTranslations;
    use InteractsWithMedia;
    use LogsActivity;
    use SiteImageConversions;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    public const TYPE_BAR = 'bar';

    public const TYPE_MODAL = 'modal';

    public const TYPES = [self::TYPE_BAR, self::TYPE_MODAL];

    public const TRANSLATION_MODE_AUTO = 'auto';

    public const TRANSLATION_MODE_REVIEW = 'review';

    public const TRANSLATION_MODES = [self::TRANSLATION_MODE_AUTO, self::TRANSLATION_MODE_REVIEW];

    public const IMAGE_COLLECTION = 'image';

    protected $table = 'website_announcements';

    protected $fillable = [
        'site_id',
        'type',
        'title',
        'message',
        'cta_label',
        'cta_url',
        'cta_new_tab',
        'translation_mode',
        'trigger_scroll',
        'dismissible',
        'priority',
        'starts_at',
        'ends_at',
        'status',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'cta_new_tab' => 'boolean',
        'trigger_scroll' => 'integer',
        'dismissible' => 'boolean',
        'priority' => 'integer',
    ];

    protected $attributes = [
        'type' => self::TYPE_BAR,
        'trigger_scroll' => 40,
        'cta_new_tab' => false,
        'translation_mode' => self::TRANSLATION_MODE_AUTO,
        'dismissible' => true,
        'priority' => 0,
    ];

    public $translatable = ['message', 'title', 'cta_label'];

    /**
     * AI-translated attributes: the message and the button text, plus the title
     * of a modal (a bar has none).
     *
     * @return array<int, string>
     */
    public function getAiTranslatableAttributes(): array
    {
        return $this->type === self::TYPE_MODAL
            ? ['message', 'cta_label', 'title']
            : ['message', 'cta_label'];
    }

    public function getAiTranslationContext(): string
    {
        return 'Website announcement. The "message" attribute is HTML: translate only the text and keep every HTML tag and attribute exactly as it is.';
    }

    /**
     * Post-write hook of TranslateModelAttributesJob. The job writes straight to the
     * column (no model events), so do here what a human save does: re-sanitize the
     * HTML the model returned, forget the feed cache and mark the site pending.
     * saveQuietly() fires no events, so this cannot re-dispatch a translation.
     *
     * @param  array<string, array<int, string>>  $locales  attribute => locales written
     */
    public function afterAiTranslationsWritten(array $locales): void
    {
        foreach ($locales['message'] ?? [] as $locale) {
            $html = $this->getTranslation('message', $locale, false);

            if (is_string($html) && $html !== '') {
                $this->setTranslation('message', $locale, AnnouncementHtml::sanitize($html));
            }
        }

        if ($this->isDirty('message')) {
            $this->saveQuietly();
        }

        self::forgetCacheFor($this->site_id);
        app(StaticSitePublicationService::class)->markContentChanged($this->site_id);
    }

    private function approveHumanEditedLocale(): void
    {
        $locale = app()->getLocale();
        $service = app(TranslationStateService::class);

        foreach ($this->getAiTranslatableAttributes() as $attribute) {
            if (! $this->isDirty($attribute)) {
                continue;
            }

            $before = json_decode((string) $this->getRawOriginal($attribute), true)[$locale] ?? null;

            if ($before === ($this->getTranslations($attribute)[$locale] ?? null)
                || $service->stateFor($this, $attribute, $locale) === null) {
                continue;
            }

            $service->recordState($this, $attribute, $locale, TranslationState::STATUS_REVIEWED, $locale);
        }
    }

    protected static function newFactory(): AnnouncementFactory
    {
        return AnnouncementFactory::new();
    }

    protected static function booted(): void
    {
        static::saving(function (self $announcement): void {
            foreach ($announcement->getTranslations('message') as $locale => $html) {
                if (is_string($html)) {
                    $announcement->setTranslation('message', $locale, AnnouncementHtml::sanitize($html));
                }
            }

            // A bar has no title (the form hides it): switching a modal to a bar
            // must not leave the old title behind for the API to serve.
            if ($announcement->type === self::TYPE_BAR) {
                foreach (array_keys($announcement->getTranslations('title')) as $locale) {
                    $announcement->forgetTranslation('title', $locale);
                }
            }

            // S9: a button URL that points at the site itself is stored as a path.
            if (is_string($announcement->cta_url) && $announcement->cta_url !== '') {
                $announcement->cta_url = AnnouncementCtaUrlNormalizer::normalize(
                    $announcement->cta_url,
                    AnnouncementCtaUrlNormalizer::ownHosts(
                        Site::query()->whereKey($announcement->site_id)->value('domain'),
                        (array) config('website.own_hosts', []),
                    ),
                );
            }
        });
        // A person editing a locale that was machine-translated makes it the source text:
        // the review gate must serve it as-is. AI writes are raw/quiet and never get here.
        static::updated(fn (self $announcement) => $announcement->approveHumanEditedLocale());
        static::saved(fn (self $announcement) => self::forgetCacheFor($announcement->site_id));
        static::deleted(fn (self $announcement) => self::forgetCacheFor($announcement->site_id));
    }

    private static function cacheKeyFor(int $siteId): string
    {
        return "website.announcements.feed.{$siteId}";
    }

    private static function forgetCacheFor(int $siteId): void
    {
        Cache::forget(self::cacheKeyFor($siteId));
    }

    /**
     * Cached-per-site read for the public API. A short TTL (rather than
     * settings' longer one) bounds how stale an ends_at expiry edge can
     * appear without needing a scheduled cache-clear job — any
     * save/delete already forgets it immediately regardless.
     *
     * CLA-522 pattern — see SiteSetting::cachedForCurrentSite()'s docblock
     * for the full explanation: this app's real cache store can never
     * unserialize an Eloquent Collection back correctly, so the plain
     * array form is what actually gets cached, rehydrated on read.
     */
    public static function cachedActiveForCurrentSite(): Collection
    {
        $siteId = app(OrganizationContext::class)->siteId();

        if ($siteId === null) {
            return static::query()->inPublicFeed()->get()->load('media');
        }

        $rows = Cache::remember(
            self::cacheKeyFor($siteId),
            300,
            fn () => static::query()->inPublicFeed()->get()->map->getAttributes()->all()
        );

        // Hydrated models carry no relations: eager-load media once so the
        // serializer does not query per row.
        return static::hydrate($rows)->load('media');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->registerSiteImageConversions();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::IMAGE_COLLECTION)
            ->useDisk('local')
            ->storeConversionsOnDisk('public')
            ->singleFile()
            ->acceptsMimeTypes(self::MEDIA_MIME_TYPES);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Public feed (CLA-790 S3): published and not expired at $at (defaults
     * to now()). `starts_at` is deliberately not filtered. Highest priority
     * first, then id.
     */
    public function scopeInPublicFeed(Builder $query, ?Carbon $at = null): Builder
    {
        $at ??= now();

        return $query->where('status', self::STATUS_PUBLISHED)
            ->where(function (Builder $query) use ($at): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $at);
            })
            ->orderByDesc('priority')
            ->orderBy('id');
    }
}

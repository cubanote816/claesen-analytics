<?php

declare(strict_types=1);

namespace Modules\Website\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Models\Concerns\BelongsToSite;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Intelligence\Traits\HasAiTranslations;
use Modules\Website\Content\ContentSchema;
use Modules\Website\Database\Factories\ContentEntryFactory;
use Modules\Website\Models\Concerns\ResolvesSourceLocale;
use Modules\Website\Services\StaticSitePublicationService;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * CLA-798: one editable website copy field (see ContentSchema and the
 * create-table migration). `value` is {nl,fr,en,de} for a translatable field;
 * any other kind stores {"nl": value} and is never AI-translated.
 */
class ContentEntry extends Model
{
    use BelongsToSite;
    use HasAiTranslations {
        scheduleTranslationJob as protected scheduleAiTranslationJob;
    }
    use HasFactory;
    use HasTranslations;
    use LogsActivity;
    use ResolvesSourceLocale;

    public const SOURCE_LOCALE = 'nl';

    public const LOCALES = ['nl', 'fr', 'en', 'de'];

    /** item_index of a field that is not a repeater item; repeater items start at 1. */
    public const NO_ITEM = 0;

    public const TRANSLATION_MODE_AUTO = 'auto';

    public const TRANSLATION_MODE_REVIEW = 'review';

    public const TRANSLATION_MODES = [self::TRANSLATION_MODE_AUTO, self::TRANSLATION_MODE_REVIEW];

    protected $table = 'website_content_entries';

    protected $fillable = [
        'site_id',
        'page',
        'section',
        'key',
        'item_index',
        'value',
        'translation_mode',
        'sort',
    ];

    protected $casts = [
        'item_index' => 'integer',
        'sort' => 'integer',
    ];

    protected $attributes = [
        'item_index' => self::NO_ITEM,
        'translation_mode' => self::TRANSLATION_MODE_AUTO,
        'sort' => 0,
    ];

    public array $translatable = ['value'];

    /**
     * Only a translatable field goes to the translator; an unknown address
     * (not in the registry) or a url/number/enum/untranslated field never does.
     *
     * @return array<int, string>
     */
    public function getAiTranslatableAttributes(): array
    {
        return ContentSchema::field($this->page, $this->section, $this->key)?->translatable === true
            ? ['value']
            : [];
    }

    /** The engine relocates even a one-word text ("Contact", "Offerte") to its detected locale. */
    public function aiRelocationMinWords(): int
    {
        return 1;
    }

    /**
     * CLA-823 L6: the text in `$sourceSlot` is being changed, so every approved (reviewed/published)
     * translation of this row becomes stale: the engine then relocates the text to its detected
     * language and retranslates all three, instead of keeping an approved text of the old meaning.
     *
     * @param  \Illuminate\Support\Collection<string, TranslationState>  $states  this row's `value` states by locale
     */
    public function markApprovedTranslationsStale(string $sourceSlot, \Illuminate\Support\Collection $states): void
    {
        $service = app(TranslationStateService::class);

        foreach ($states as $locale => $state) {
            if ($locale === $sourceSlot
                || ! in_array($state->status, [TranslationState::STATUS_REVIEWED, TranslationState::STATUS_PUBLISHED], true)) {
                continue;
            }

            $service->recordState($this, 'value', $locale, TranslationState::STATUS_STALE, $state->source_locale, $state->source_hash, $state->glossary_version);
        }
    }

    public function getAiTranslationContext(): string
    {
        return "Website page copy ({$this->page} page, {$this->section} section) for an outdoor lighting contractor. Plain text only: never add HTML or Markdown; keep proper nouns and numbers unchanged.";
    }

    private static bool $aiTranslationSuppressed = false;

    /**
     * Run `$callback` with the AI translation job not queued for rows saved inside it (the
     * importer stores FR/EN/DE itself and the job would overwrite them). Every other model
     * event (observer, activity log) still fires; only the trait's dispatch is skipped.
     */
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

    protected static function newFactory(): ContentEntryFactory
    {
        return ContentEntryFactory::new();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            // `value` holds every locale: logged through the translation accessor only the
            // current locale's text is compared, so an NL edit made while the panel runs in
            // another locale looked unchanged and left no activity (and no badge count).
            ->useAttributeRawValues(['value'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * The AI translator writes FR/EN/DE quietly, after the NL change already marked the site. A
     * publication made in between would ship without them, so the written translations mark the
     * site pending again (same as Announcement). Called by TranslateModelAttributesJob.
     *
     * @param  array<string, list<string>>  $locales
     */
    public function afterAiTranslationsWritten(array $locales): void
    {
        app(StaticSitePublicationService::class)->markContentChanged($this->site_id);
    }
}

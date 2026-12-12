<?php

declare(strict_types=1);

namespace Modules\Website\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Models\Concerns\BelongsToSite;
use Modules\Intelligence\Traits\HasAiTranslations;
use Modules\Website\Content\ContentSchema;
use Modules\Website\Database\Factories\ContentEntryFactory;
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
    use HasAiTranslations;
    use HasFactory;
    use HasTranslations;
    use LogsActivity;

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

    public function getAiTranslationContext(): string
    {
        return "Website page copy ({$this->page} page, {$this->section} section) for an outdoor lighting contractor. Plain text only: never add HTML or Markdown; keep proper nouns and numbers unchanged.";
    }

    protected static function newFactory(): ContentEntryFactory
    {
        return ContentEntryFactory::new();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}

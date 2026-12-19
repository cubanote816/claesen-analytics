<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Website\Pages\Concerns;

use App\Filament\Clusters\Website\Actions\PublishSiteNowAction;
use App\Filament\Clusters\Website\Concerns\ShowsSitePublicationState;
use App\Filament\Clusters\Website\WebsiteAccess;
use App\Filament\Clusters\Website\WebsiteCluster;
use App\Filament\Clusters\Website\WebsiteNavigationBadges;
use App\Filament\Clusters\Website\WebsiteNavigationGroups;
use App\Filament\Clusters\Website\Pages\TranslationReviewPage;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Site;
use Modules\Intelligence\Models\TranslationState;
use Modules\Website\Content\ContentSchema;
use Modules\Website\Content\Field;
use Modules\Website\Content\FieldKind;
use Modules\Website\Models\ContentEntry;

/**
 * CLA-798 T3: the editor of one web page's copy, generated from `ContentSchema`.
 *
 * One neutral input per text (CLA-823): the editor types in any of the four languages. The text is
 * saved in the slot of its most likely language (the row's current source, else the panel locale)
 * and the AI engine, queued by the model event, detects the real language, relocates the text and
 * writes the other three, which are reviewed in Translation review. A non-translatable field
 * (url, number, enum, untranslated name) lives in nl. The form state is
 * `{section: {field: value, repeater: [{field: value}, ...]}}`; `flatten()` turns it (and the
 * stored rows, read through their source text) into `address => value`, the one shape that
 * `hasUnsavedChanges()` and `save()` both compare, so the bar and the save cannot disagree.
 */
trait BuildsContentPage
{
    use InteractsWithForms;
    use ShowsSitePublicationState;

    public ?array $data = [];

    /** The ContentSchema page this class edits. */
    abstract public static function contentPage(): string;

    public static function getNavigationLabel(): string
    {
        return __(ContentSchema::pageLabelKey(static::contentPage()));
    }

    public static function getNavigationGroup(): ?string
    {
        return WebsiteNavigationGroups::label(WebsiteNavigationGroups::CONTENT);
    }

    public static function getNavigationSort(): ?int
    {
        return 10 + (int) array_search(static::contentPage(), ContentSchema::pages(), true);
    }

    /** Cambios sin publicar de esta página, con la misma cuenta que las secciones de Ajustes. */
    public static function getNavigationBadge(): ?string
    {
        $pending = WebsiteNavigationBadges::forContentPage(static::contentPage());

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    /**
     * Claesen only: Electro Bertels keeps its page copy in Git (decision D-F,
     * odd/tasks/website-content-seeders.md), so the editor never opens in its panel.
     */
    public static function canAccess(): bool
    {
        return parent::canAccess()
            && \Filament\Facades\Filament::getCurrentOrDefaultPanel()?->getId() !== 'bertels'
            && Site::forPanel() !== null
            && WebsiteAccess::allowsCurrentUser();
    }

    public function getTitle(): string
    {
        return static::getNavigationLabel();
    }

    public function getSubheading(): ?string
    {
        return __('website.content.editor.description');
    }

    public function getBreadcrumbs(): array
    {
        $cluster = WebsiteCluster::class;

        return [
            $cluster::getUrl() => $cluster::getNavigationLabel(),
            WebsiteNavigationGroups::label(WebsiteNavigationGroups::CONTENT),
            static::getNavigationLabel(),
        ];
    }

    public function mount(): void
    {
        $this->fillFromStored();
    }

    public function form(Schema $schema): Schema
    {
        $components = [
            Section::make(__('website.content.editor.translation_title'))
                ->description(__('website.content.editor.source_note'))
                ->schema([
                    Toggle::make('review_translations')
                        ->label(__('website.content.editor.review_translations'))
                        ->helperText(__('website.content.editor.review_translations_helper')),
                ]),
        ];

        foreach (ContentSchema::sections(static::contentPage()) as $section) {
            $inner = array_map(fn (Field $field) => self::input($field), array_values($section->fields));

            foreach ($section->repeaters as $repeater) {
                $inner[] = Repeater::make($repeater->key)
                    ->label(__($repeater->labelKey))
                    ->schema(array_map(fn (Field $field) => self::input($field), array_values($repeater->fields)))
                    ->columns(2)
                    ->minItems($repeater->min)
                    ->maxItems($repeater->max)
                    ->defaultItems($repeater->min)
                    // A positional list is tied to the website's items: no reorder, no delete.
                    ->reorderable(! $repeater->positional)
                    ->reorderableWithButtons(! $repeater->positional)
                    ->deletable(! $repeater->positional)
                    ->collapsible()
                    ->addActionLabel(__('website.content.editor.add_item'))
                    ->columnSpanFull();
            }

            $components[] = Section::make(__($section->labelKey))
                ->statePath($section->key)
                ->schema($inner)
                ->columns(2)
                ->collapsible()
                // The site chrome has ~130 fields: its sections start closed.
                ->collapsed(static::contentPage() === 'ui');
        }

        return $schema->schema($components)->statePath('data');
    }

    /** One input per field, by kind; the rules are the registry's own (max length, url, no `<`/`>`). */
    private static function input(Field $field): TextInput|Textarea|Select
    {
        $label = $field->label();

        $input = match ($field->kind) {
            FieldKind::Paragraph => Textarea::make($field->key)->rows(3)->columnSpanFull(),
            FieldKind::Enum => Select::make($field->key)
                ->options(collect($field->options)->mapWithKeys(fn (string $option): array => [
                    $option => __("website.content.options.{$option}"),
                ])->all())
                ->native(false),
            FieldKind::Number => TextInput::make($field->key)->numeric(),
            default => TextInput::make($field->key),
        };

        return $input
            ->label($label)
            ->required($field->required)
            ->rules($field->rules('v')['v.nl']);
    }

    public function hasUnsavedChanges(): bool
    {
        $state = $this->form->getRawState();

        return array_filter($this->flatten($state)) != array_filter($this->storedValues())
            || (bool) ($state['review_translations'] ?? true) !== $this->storedReview();
    }

    public function discard(): void
    {
        $this->fillFromStored();

        Notification::make()->title(__('website.settings_bar.discarded'))->success()->send();
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $siteId = Site::forPanelOrFail()->id;
        $page = static::contentPage();
        $mode = ($state['review_translations'] ?? true)
            ? ContentEntry::TRANSLATION_MODE_REVIEW
            : ContentEntry::TRANSLATION_MODE_AUTO;
        $desired = $this->flatten($state);

        // Only this page of this site, and only rows that exist in the registry. A row whose value
        // is unchanged is not saved at all, so the AI translator and the activity log fire only for
        // real changes; the translator itself runs from the model events (HasAiTranslations).
        $translatableChanged = false;

        DB::transaction(function () use ($desired, $siteId, $page, $mode, &$translatableChanged): void {
            $existing = $this->storedEntries($siteId);
            $states = $this->statesOf($existing);
            $texts = $this->textsOf($existing, $states);
            $order = 0;

            foreach ($desired as $address => $value) {
                $order++;
                $entry = $existing->get($address);

                if ($value === null) {
                    $entry?->delete();

                    continue;
                }

                if ($entry === null) {
                    [$section, $key, $item] = explode('|', $address);
                    $translatableChanged = $translatableChanged || ContentSchema::field($page, $section, $key)?->translatable === true;
                    $slot = self::slotFor($page, $section, $key, null);
                    self::inLocale($slot, fn () => ContentEntry::query()->create([
                        'site_id' => $siteId, 'page' => $page, 'section' => $section, 'key' => $key,
                        'item_index' => (int) $item, 'value' => [$slot => $value],
                        'translation_mode' => $mode, 'sort' => $order,
                    ]));

                    continue;
                }

                // The text lives in the entry's source slot; the save runs with that slot as the
                // app locale because the engine invalidates and translates relative to it.
                $translatable = ContentSchema::field($page, $entry->section, $entry->key)?->translatable === true;
                $rowStates = ($states->get($entry->getKey()) ?? collect())->keyBy('locale');
                $slot = self::slotFor($page, $entry->section, $entry->key, $translatable ? $entry->sourceLocale($rowStates) : null);
                if (($texts[$address] ?? null) !== $value) {
                    // L6: a changed text sends its approved translations back to the AI (stale), which
                    // relocates and retranslates them; unchanged rows and non-translatable fields keep their states.
                    if ($translatable) {
                        $entry->markApprovedTranslationsStale($slot, $rowStates);
                    }
                    $entry->setTranslation('value', $slot, $value);
                    $translatableChanged = $translatableChanged || $translatable;
                }
                $entry->translation_mode = $mode;

                if ($entry->isDirty()) {
                    self::inLocale($slot, fn () => $entry->save());
                }
            }

            // Repeater items beyond the new count (or a removed item): not in `desired` any more.
            foreach ($existing->diffKeys($desired) as $entry) {
                $entry->delete();
            }
        });

        $notification = Notification::make()->title(__('website.content.editor.saved'))->success();

        // CLA-862: changed texts are translated asynchronously, so the editor is offered (never
        // redirected to) the review of this page.
        if ($translatableChanged) {
            $notification->actions([
                Action::make('review_translations')
                    ->label(__('website.content.editor.review_translations_action'))
                    ->button()
                    ->url(TranslationReviewPage::getUrl(['filters' => ['page' => ['value' => $page]]])),
            ]);
        }

        $notification->send();
    }

    private function fillFromStored(): void
    {
        $entries = $this->storedEntries(Site::forPanelOrFail()->id);
        $texts = $this->textsOf($entries);
        $state = [
            'review_translations' => $this->storedReview($entries),
        ];

        foreach (ContentSchema::sections(static::contentPage()) as $section) {
            foreach ($section->fields as $field) {
                $state[$section->key][$field->key] = $texts[self::address($section->key, $field->key, ContentEntry::NO_ITEM)] ?? null;
            }

            foreach ($section->repeaters as $repeater) {
                $rows = [];
                foreach ($entries as $entry) {
                    if ($entry->section === $section->key && str_starts_with($entry->key, "{$repeater->key}.")) {
                        $rows[$entry->item_index][substr($entry->key, strlen($repeater->key) + 1)] = $texts[self::address($entry->section, $entry->key, $entry->item_index)] ?? null;
                    }
                }
                ksort($rows);
                $state[$section->key][$repeater->key] = array_values($rows);
            }
        }

        $this->form->fill($state);
    }

    /** @return \Illuminate\Support\Collection<string, ContentEntry> keyed by address */
    private function storedEntries(int $siteId): \Illuminate\Support\Collection
    {
        $page = static::contentPage();

        return ContentEntry::query()
            ->where('site_id', $siteId)
            ->where('page', $page)
            ->get()
            ->filter(fn (ContentEntry $e): bool => ContentSchema::isValidAddress($page, $e->section, $e->key, $e->item_index))
            ->keyBy(fn (ContentEntry $e): string => self::address($e->section, $e->key, $e->item_index));
    }

    /** @return array<string, ?string> */
    private function storedValues(): array
    {
        return $this->textsOf($this->storedEntries(Site::forPanelOrFail()->id));
    }

    /** Review unless some stored row is explicitly auto; a page with no rows defaults to review. */
    private function storedReview(?\Illuminate\Support\Collection $entries = null): bool
    {
        $entries ??= $this->storedEntries(Site::forPanelOrFail()->id);

        return ! $entries->contains(fn (ContentEntry $e): bool => $e->translation_mode === ContentEntry::TRANSLATION_MODE_AUTO);
    }

    /**
     * Form state -> `address => nl value` (null when empty). Repeater rows come keyed by uuid, so
     * the item_index is the row's position (1..n): reordering rewrites indexes, nothing else.
     *
     * @return array<string, ?string>
     */
    private function flatten(array $state): array
    {
        $out = [];

        foreach (ContentSchema::sections(static::contentPage()) as $section) {
            $values = $state[$section->key] ?? [];

            foreach ($section->fields as $field) {
                $out[self::address($section->key, $field->key, ContentEntry::NO_ITEM)] = self::clean($values[$field->key] ?? null);
            }

            foreach ($section->repeaters as $repeater) {
                $rows = array_values(array_filter(is_array($values[$repeater->key] ?? null) ? $values[$repeater->key] : [], 'is_array'));

                foreach ($rows as $position => $row) {
                    foreach ($repeater->fields as $field) {
                        $out[self::address($section->key, "{$repeater->key}.{$field->key}", $position + 1)] = self::clean($row[$field->key] ?? null);
                    }
                }
            }
        }

        return $out;
    }

    private static function address(string $section, string $key, int $item): string
    {
        return "{$section}|{$key}|{$item}";
    }

    private static function clean(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }

    /**
     * `address => the text the editor sees`: the source text of a translatable field, the nl value
     * of any other. The translation states of every row load in one query.
     *
     * @param  \Illuminate\Support\Collection<string, ContentEntry>  $entries
     * @return array<string, ?string>
     */
    private function textsOf(\Illuminate\Support\Collection $entries, ?\Illuminate\Support\Collection $states = null): array
    {
        $states ??= $this->statesOf($entries);

        return $entries->map(function (ContentEntry $e) use ($states): ?string {
            if (ContentSchema::field($e->page, $e->section, $e->key)?->translatable !== true) {
                return $e->getTranslations('value')[ContentEntry::SOURCE_LOCALE] ?? null;
            }

            return $e->sourceText(($states->get($e->getKey()) ?? collect())->keyBy('locale'));
        })->all();
    }

    /** @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, TranslationState>> the `value` states of every row, by row id, in one query */
    private function statesOf(\Illuminate\Support\Collection $entries): \Illuminate\Support\Collection
    {
        return TranslationState::query()
            ->where('translatable_type', (new ContentEntry)->getMorphClass())
            ->whereIn('translatable_id', $entries->modelKeys())
            ->where('attribute', 'value')
            ->get()
            ->groupBy('translatable_id');
    }

    /** The slot a text is stored in: the source of an existing row, else the panel locale, else nl. */
    private static function slotFor(string $page, string $section, string $key, ?string $source): string
    {
        if (ContentSchema::field($page, $section, $key)?->translatable !== true) {
            return ContentEntry::SOURCE_LOCALE;
        }

        if ($source !== null) {
            return $source;
        }

        return in_array(app()->getLocale(), ContentEntry::LOCALES, true) ? app()->getLocale() : ContentEntry::SOURCE_LOCALE;
    }

    /** Run `$callback` with `$locale` as the app locale (the engine's source locale), then restore it. */
    private static function inLocale(string $locale, \Closure $callback): mixed
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $callback();
        } finally {
            app()->setLocale($previous);
        }
    }
}

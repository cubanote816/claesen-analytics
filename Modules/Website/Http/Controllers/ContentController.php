<?php

declare(strict_types=1);

namespace Modules\Website\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Modules\Core\Services\OrganizationContext;
use Modules\Intelligence\Models\TranslationState;
use Modules\Website\Content\ContentSchema;
use Modules\Website\Content\Field;
use Modules\Website\Models\ContentEntry;

/**
 * CLA-798 T2: GET /v1/website/content[?page=home] — the editable page copy of the
 * resolved site, in the request locale, as page > section > field (a repeater is
 * a list of {field: value} items ordered by item_index).
 *
 * Shape follows SiteContentController::settings: `data` is the map (an object even
 * when empty) and empty values are omitted — so are empty sections and pages — so
 * the website's per-key fallback to its local copy keeps working. `locale` is the
 * resolved request locale, as in LegalDocumentController.
 *
 * Isolation: rows are filtered by the resolved site id explicitly (not only by
 * BelongsToSite, inert while organizations.enforce is off). Only addresses that
 * ContentSchema still knows are served; an orphan row is skipped.
 *
 * Locale (CLA-798 S6): a translatable field is served only in the requested
 * locale, never in another one, on every site. A missing text is omitted so the
 * website keeps its own local copy for that key ("Mientras no se aprueben, la web
 * usa su copia local"). PublicLocalePolicy's fallback chain is deliberately not
 * used here: the consumer has a complete local copy, and a nl fallback would
 * replace its French text with Dutch.
 *
 * Review gate (same rule as AnnouncementResource::translated): in `review` mode a
 * locale whose TranslationState is not reviewed/published is not served — whichever locale it
 * is: the typed text may have been relocated (CLA-823), so nl can be a machine draft.
 * A locale without a state row was typed by a person and is served.
 * Non-translatable kinds return the stored value in every locale.
 *
 * Placeholders (CLA-798 T8, only fields with registered placeholders): a non-source locale whose `{name}` token set differs from the real
 * source text (the slot with no translation state) is treated like an unapproved translation and omitted.
 */
class ContentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = $request->query('page');

        if ($page !== null && (! is_string($page) || ! in_array($page, ContentSchema::pages(), true))) {
            abort(404);
        }

        $locale = app()->getLocale();
        $entries = ContentEntry::query()
            ->when(
                ($siteId = app(OrganizationContext::class)->siteId()) !== null,
                fn ($query) => $query->where('site_id', $siteId)
            )
            ->when($page !== null, fn ($query) => $query->where('page', $page))
            ->get();

        $blocked = $this->unreviewed($entries);
        $values = [];
        foreach ($entries as $entry) {
            $value = $this->valueOf($entry, $locale, $blocked[$entry->getKey()] ?? []);
            if ($value !== null) {
                $values[$entry->page][$entry->section][$entry->key][$entry->item_index] = $value;
            }
        }

        $data = [];
        foreach ($page !== null ? [$page] : ContentSchema::pages() as $name) {
            $sections = [];
            foreach (ContentSchema::sections($name) as $section) {
                $served = [];
                foreach (array_keys($section->fields) as $key) {
                    $value = $values[$name][$section->key][$key][ContentEntry::NO_ITEM] ?? null;
                    if ($value !== null) {
                        $served[$key] = $value;
                    }
                }
                foreach ($section->repeaters as $repeater) {
                    // Positions are kept: the website merges items by position over its local
                    // copy, so an item with nothing served (pending, missing) is sent as {}
                    // and the website keeps its local item there. Trailing empties are cut.
                    $items = [];
                    $last = 0;
                    for ($index = 1; $index <= $repeater->max; $index++) {
                        $item = [];
                        foreach (array_keys($repeater->fields) as $field) {
                            $value = $values[$name][$section->key]["{$repeater->key}.{$field}"][$index] ?? null;
                            if ($value !== null) {
                                $item[$field] = $value;
                            }
                        }
                        $items[] = $item === [] ? new \stdClass : $item;
                        if ($item !== []) {
                            $last = $index;
                        }
                    }
                    if ($last > 0) {
                        $served[$repeater->key] = array_slice($items, 0, $last);
                    }
                }
                if ($served !== []) {
                    $sections[$section->key] = $served;
                }
            }
            if ($sections !== []) {
                $data[$name] = $sections;
            }
        }

        return response()->json(['data' => (object) $data, 'locale' => $locale]);
    }

    /** @param list<string> $blocked locales whose text is an unapproved AI draft */
    private function valueOf(ContentEntry $entry, string $locale, array $blocked): ?string
    {
        $field = ContentSchema::field($entry->page, $entry->section, $entry->key);

        if ($field === null || ! ContentSchema::isValidAddress($entry->page, $entry->section, $entry->key, $entry->item_index)) {
            return null;
        }

        $translations = $entry->getTranslations('value');

        if (! $field->translatable) {
            $value = $translations[ContentEntry::SOURCE_LOCALE] ?? null;

            return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : null;
        }

        if (in_array($locale, $blocked, true)) {
            return null;
        }

        $value = $translations[$locale] ?? null;

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        // T8/L20: only a field with registered placeholders is filtered: a translation that lost or
        // invented a `{name}` token would print it raw (or crash the website's formatter), so it is
        // served only when it keeps the source text's token set. Ordinary copy is served as stored.
        if ($field->placeholders === []) {
            return $value;
        }

        // Only these few fields read their translation states, so the N+1 stays bounded.
        $states = $entry->translationStates();

        // CLA-850: only a human source (a slot without a translation state) is the reference; when
        // every filled slot is a translation, the field's registered placeholders are.
        $sourceLocale = $entry->sourceLocale($states);
        $source = $sourceLocale !== null && ! $states->has($sourceLocale) ? $entry->sourceText($states) : null;

        if ($source !== null && $locale === $sourceLocale) {
            return $value;
        }

        $expected = is_string($source) && trim($source) !== '' ? Field::tokens($source) : $field->placeholders;
        sort($expected);

        return Field::tokens($value) === $expected ? $value : null;
    }

    /**
     * For each review-mode entry, the locales whose text is still an
     * unapproved AI draft. One query for the whole response.
     *
     * @param  Collection<int, ContentEntry>  $entries
     * @return array<int, list<string>>
     */
    private function unreviewed(Collection $entries): array
    {
        $review = $entries->where('translation_mode', ContentEntry::TRANSLATION_MODE_REVIEW);

        if ($review->isEmpty()) {
            return [];
        }

        $blocked = [];

        TranslationState::query()
            ->where('translatable_type', $review->first()->getMorphClass())
            ->whereIn('translatable_id', $review->modelKeys())
            ->where('attribute', 'value')
            ->whereNotIn('status', [TranslationState::STATUS_REVIEWED, TranslationState::STATUS_PUBLISHED])
            ->get(['translatable_id', 'locale'])
            ->each(function (TranslationState $state) use (&$blocked): void {
                $blocked[(int) $state->translatable_id][] = (string) $state->locale;
            });

        return $blocked;
    }
}

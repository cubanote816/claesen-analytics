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
use Modules\Website\Models\ContentEntry;
use Modules\Website\Services\PublicLocalePolicy;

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
 * Review gate (same rule as AnnouncementResource::translated): in `review` mode a
 * non-source locale whose TranslationState is not reviewed/published is not served
 * in that locale. It is treated as an absent translation, so PublicLocalePolicy
 * decides: tolerant sites (Claesen) fall back to nl, strict sites omit the key
 * (never another locale's text, CLA-611 G9). A locale without a state row was
 * typed by a person and is served. Non-translatable kinds return the stored value.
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
                    $items = [];
                    for ($index = 1; $index <= $repeater->max; $index++) {
                        $item = [];
                        foreach (array_keys($repeater->fields) as $field) {
                            $value = $values[$name][$section->key]["{$repeater->key}.{$field}"][$index] ?? null;
                            if ($value !== null) {
                                $item[$field] = $value;
                            }
                        }
                        if ($item !== []) {
                            $items[] = $item;
                        }
                    }
                    if ($items !== []) {
                        $served[$repeater->key] = $items;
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

        // Every unapproved locale goes, not only the requested one: the locale
        // policy may fall back to another locale, and that text must be approved too.
        foreach ($blocked as $blockedLocale) {
            unset($translations[$blockedLocale]);
        }

        $value = PublicLocalePolicy::resolve($translations, $locale);

        return $value !== null && trim($value) !== '' ? $value : null;
    }

    /**
     * For each review-mode entry, the non-source locales whose text is still an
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
            ->where('locale', '!=', ContentEntry::SOURCE_LOCALE)
            ->whereNotIn('status', [TranslationState::STATUS_REVIEWED, TranslationState::STATUS_PUBLISHED])
            ->get(['translatable_id', 'locale'])
            ->each(function (TranslationState $state) use (&$blocked): void {
                $blocked[(int) $state->translatable_id][] = (string) $state->locale;
            });

        return $blocked;
    }
}

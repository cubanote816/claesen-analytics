<?php

declare(strict_types=1);

namespace Modules\Website\App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Intelligence\Models\TranslationState;
use Modules\Website\Models\Announcement;

/**
 * CLA-790 S2 — public shape of an announcement, in the request locale.
 *
 * Optional fields (title, image, cta_label, cta_url) are included only when
 * non-empty; cta_new_tab only together with a CTA; trigger_scroll only for modals. Image URLs are conversion URLs
 * only — the original lives on a private disk and is never serialized.
 *
 * @mixin Announcement
 */
class AnnouncementResource extends JsonResource
{
    public function toArray($request): array
    {
        $data = [
            'id' => $this->id,
            'type' => $this->type,
            'message' => $this->translated('message'),
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'dismissible' => (bool) $this->dismissible,
        ];

        if ($this->type === Announcement::TYPE_MODAL) {
            $data['trigger_scroll'] = (int) $this->trigger_scroll;
        }

        $optional = [
            'title' => $this->translated('title'),
            'image' => $this->imageUrls(),
            'cta_label' => $this->translated('cta_label'),
            'cta_url' => $this->cta_url,
        ];

        foreach ($optional as $key => $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                $data[$key] = $value;
            }
        }

        // The flag only means something next to a button.
        if (isset($data['cta_label'], $data['cta_url'])) {
            $data['cta_new_tab'] = (bool) $this->cta_new_tab;
        }

        return $data;
    }

    /**
     * The value in the request locale. In `review` mode a locale that holds an
     * AI translation nobody approved yet (a TranslationState other than
     * reviewed/published) is served in the source language instead. A locale with
     * no state row was typed by a person and is served as-is.
     */
    private function translated(string $attribute): ?string
    {
        $locale = app()->getLocale();
        $value = $this->getTranslation($attribute, $locale);

        if ($this->translation_mode !== Announcement::TRANSLATION_MODE_REVIEW) {
            return $value;
        }

        $state = TranslationState::query()
            ->where('translatable_type', $this->getMorphClass())
            ->where('translatable_id', $this->getKey())
            ->where('attribute', $attribute)
            ->where('locale', $locale)
            ->first();

        if ($state === null || in_array($state->status, [TranslationState::STATUS_REVIEWED, TranslationState::STATUS_PUBLISHED], true)) {
            return $value;
        }

        $source = $state->source_locale ?: (string) config('app.fallback_locale');

        if ($source === $locale) {
            return $value;
        }

        return $this->getTranslation($attribute, $source);
    }

    /**
     * @return array{optimized: string, optimized_avif: string, thumb: string}|null
     */
    private function imageUrls(): ?array
    {
        $optimized = $this->getFirstMediaUrl(Announcement::IMAGE_COLLECTION, 'optimized');

        if ($optimized === '') {
            return null;
        }

        return [
            'optimized' => $optimized,
            'optimized_avif' => $this->getFirstMediaUrl(Announcement::IMAGE_COLLECTION, 'optimized_avif'),
            'thumb' => $this->getFirstMediaUrl(Announcement::IMAGE_COLLECTION, 'thumb'),
        ];
    }
}

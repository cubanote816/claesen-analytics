<?php

namespace Modules\Website\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;
use Modules\Website\Models\Project;
use Modules\Website\Services\StaticSitePublicationService;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class GenerateGalleryMediaMetadataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const LOCALES = ['nl', 'en', 'fr', 'de'];

    public function __construct(private readonly int $mediaId) {}

    public function handle(TextGenerationManager $manager): void
    {
        $notifyFrontend = false;
        $siteId = null;

        try {
            $media = Media::find($this->mediaId);
            if (!$media) {
                return;
            }

            // F3/CLA-472: a queued job has no HTTP-resolved or authenticated
            // site context (unlike Modules\Website\Observers\MediaObserver,
            // which always runs inline within an authenticated admin
            // request) — the magic $media->model accessor would otherwise
            // throw Modules\Core\Exceptions\MissingOrganizationContext once
            // organizations.enforce is on. Bypassing the scope here is safe:
            // $media->model_id already names the exact row, a lookup by
            // primary key has nothing left for site isolation to protect.
            $project = $media->model()->withoutGlobalScope('site')->first();
            if (!$project instanceof Project) {
                return;
            }

            $siteId = $project->site_id;

            // Media confirmed as a Project gallery item — frontend must be notified regardless of outcome
            $notifyFrontend = true;

            $rawCaption = $media->getCustomProperty('caption');
            $rawAlt     = $media->getCustomProperty('alt');

            // Normalize: plain strings are legacy values — promote to source candidates
            $captionArray = is_array($rawCaption) ? $rawCaption : [];
            $altArray     = is_array($rawAlt)     ? $rawAlt     : [];

            if ($this->isComplete($captionArray, $altArray)) {
                return;
            }

            // Use explicit source fields first; fall back to legacy plain strings
            $userCaption = $media->getCustomProperty('caption_source') ?: null;
            $userAlt     = $media->getCustomProperty('alt_source') ?: null;

            if (!$userCaption && is_string($rawCaption) && !empty($rawCaption)) {
                $userCaption = $rawCaption;
            }
            if (!$userAlt && is_string($rawAlt) && !empty($rawAlt)) {
                $userAlt = $rawAlt;
            }

            $projectContext = [
                'title'       => $project->getTranslation('title', 'nl') ?: $project->getTranslation('title', 'en'),
                'category'    => $project->category instanceof \BackedEnum ? $project->category->value : (string) $project->category,
                'client'      => $project->getTranslation('client', 'nl') ?: $project->getTranslation('client', 'en'),
                'location'    => $project->getTranslation('location', 'nl') ?: $project->getTranslation('location', 'en'),
                'year'        => $project->year,
                'description' => $project->getTranslation('description', 'nl') ?: $project->getTranslation('description', 'en'),
            ];

            $localesList = implode(', ', self::LOCALES);
            $contextStr = json_encode($projectContext, JSON_UNESCAPED_UNICODE);
            $captionInstruction = ! empty(trim((string) $userCaption))
                ? "Caption source (translate only, do not change meaning): \"{$userCaption}\""
                : 'Generate a concise, descriptive caption (max 15 words) based on the project context.';
            $altInstruction = ! empty(trim((string) $userAlt))
                ? "Alt text source (translate only, do not change meaning): \"{$userAlt}\""
                : 'Generate a concise SEO-friendly alt text (max 12 words) based on the project context.';

            $prompt = <<<PROMPT
You are writing image metadata for a Belgian exterior lighting contractor's portfolio website.
Project context: {$contextStr}

Task 1 — Caption: {$captionInstruction}
Task 2 — Alt text: {$altInstruction}

Return JSON exactly like this, with all {$localesList} locales filled:
{"caption":{"nl":"...","en":"...","fr":"...","de":"..."},"alt":{"nl":"...","en":"...","fr":"...","de":"..."}}
PROMPT;

            $text = $manager->generate(
                new TextGenerationRequest(task: AiFeature::GalleryMetadata->task(), prompt: $prompt)
            )->text ?? '';
            $raw = json_decode(str_replace(['```json', '```'], '', $text), true) ?? [];
            $empty = array_fill_keys(self::LOCALES, '');
            $result = [
                'caption' => array_merge($empty, (isset($raw['caption']) && is_array($raw['caption'])) ? $raw['caption'] : []),
                'alt'     => array_merge($empty, (isset($raw['alt'])     && is_array($raw['alt']))     ? $raw['alt']     : []),
            ];

            $media->setCustomProperty('caption', $result['caption']);
            $media->setCustomProperty('alt', $result['alt']);
            $media->saveQuietly();

        } catch (\Exception $e) {
            Log::error("GenerateGalleryMediaMetadataJob failed for media #{$this->mediaId}: ".class_basename($e));
        } finally {
            if ($notifyFrontend) {
                // Marks the site dirty; it does not publish. The gallery's metadata just
                // changed, so the site is now different from what is live — but a human
                // decides when that goes out, not the caption generator.
                app(StaticSitePublicationService::class)->markContentChanged($siteId);
            }
        }
    }

    private function isComplete(array $caption, array $alt): bool
    {
        foreach (self::LOCALES as $locale) {
            if (empty($caption[$locale] ?? '') || empty($alt[$locale] ?? '')) {
                return false;
            }
        }

        return true;
    }
}

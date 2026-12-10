<?php

declare(strict_types=1);

namespace Modules\Website\Observers;

use Modules\Website\Models\ContentEntry;
use Modules\Website\Services\StaticSitePublicationService;

/**
 * CLA-798 T4: a website copy edit marks its site pending. It does not publish.
 *
 * Same deliberate-publishing model and the same shape as AnnouncementObserver: bound to
 * created/updated/deleted, because `updated` only fires for a dirty row, so saving the editor
 * with nothing changed (its save() skips unchanged rows anyway) never raises a false "pending".
 * A translation or translation_mode change is an ordinary attribute update, so it is covered.
 * The AI translator writes FR/EN/DE quietly, but it only runs after an NL change that already
 * marked the site.
 */
class ContentEntryObserver
{
    public function __construct(
        private readonly StaticSitePublicationService $publicationService,
    ) {}

    public function created(ContentEntry $entry): void
    {
        $this->publicationService->markContentChanged($entry->site_id);
    }

    public function updated(ContentEntry $entry): void
    {
        $this->publicationService->markContentChanged($entry->site_id);
    }

    public function deleted(ContentEntry $entry): void
    {
        $this->publicationService->markContentChanged($entry->site_id);
    }
}

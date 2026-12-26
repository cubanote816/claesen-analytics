<?php

namespace Modules\Website\Observers;

use Modules\Website\Models\Announcement;
use Modules\Website\Services\StaticSitePublicationService;

/**
 * CLA-790 / S5: an announcement edit marks its site dirty. It does not publish.
 *
 * The public site consumes /v1/website/announcements at build time, so what an editor
 * saves here is not live until the site is rebuilt. Same deliberate-publishing model as
 * ProjectObserver and SiteSettingObserver: the explicit "Publish now" action is the only
 * trigger, and this observer records that there is something to publish.
 *
 * Bound to created/updated/deleted rather than saved, for the reason given in
 * SiteSettingObserver: `updated` only fires when the row is dirty, so re-saving a form
 * without edits does not raise a false "pending". Publishing, archiving and changing a
 * date are all plain attribute updates, so they are covered.
 *
 * The announcement image is a Spatie Media row: attaching, replacing or removing it
 * marks the site dirty through MediaObserver, not here.
 */
class AnnouncementObserver
{
    public function __construct(
        private readonly StaticSitePublicationService $publicationService,
    ) {}

    public function created(Announcement $announcement): void
    {
        $this->publicationService->markContentChanged($announcement->site_id);
    }

    public function updated(Announcement $announcement): void
    {
        $this->publicationService->markContentChanged($announcement->site_id);
    }

    public function deleted(Announcement $announcement): void
    {
        $this->publicationService->markContentChanged($announcement->site_id);
    }
}

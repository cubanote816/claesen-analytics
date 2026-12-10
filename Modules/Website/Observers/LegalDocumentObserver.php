<?php

declare(strict_types=1);

namespace Modules\Website\Observers;

use Modules\Website\Models\LegalDocument;
use Modules\Website\Services\StaticSitePublicationService;

/**
 * CLA-798 T7c: a legal document's version or effective date change marks its site pending. It does
 * not publish (same deliberate-publishing model as ContentEntryObserver). Only those two columns
 * count on update: the title/body of the row are written by the translation engine and are not
 * what the website shows (the privacy text is CMS content, S5).
 */
class LegalDocumentObserver
{
    public function __construct(
        private readonly StaticSitePublicationService $publicationService,
    ) {}

    public function created(LegalDocument $document): void
    {
        $this->publicationService->markContentChanged($document->site_id);
    }

    public function updated(LegalDocument $document): void
    {
        if ($document->wasChanged(['version', 'effective_date'])) {
            $this->publicationService->markContentChanged($document->site_id);
        }
    }

    public function deleted(LegalDocument $document): void
    {
        $this->publicationService->markContentChanged($document->site_id);
    }
}

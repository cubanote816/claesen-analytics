<?php

declare(strict_types=1);

namespace Modules\Opportunities\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Opportunities\Models\DocumentManifest;
use Modules\Opportunities\Models\NoticeTerms;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Services\CosinexDocumentManifestParser;
use Modules\Opportunities\Services\CosinexTenderClient;

/**
 * Reads a notice's stored BT-15 document URL (CLA-565), and when it points
 * at a cosinex-hosted tender, records which documents that tender
 * publishes. Never downloads the files themselves.
 *
 * Not registered on the scheduler and not dispatched from any boot-time or
 * provider code; dispatching it is a separate, manually authorized
 * operational decision — same pattern as every other connector.
 */
class FetchCosinexDocumentManifestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const PORTAL = 'cosinex';

    /**
     * cosinex powers around ten regional German portals under different
     * hostnames, so the family is recognised by its URL shape rather than
     * by a host list that would go stale. Both spellings appear in real
     * BT-15 links.
     */
    private const URL_MARKERS = ['/Satellite/notice/', '/VMPSatellite/notice/'];

    public function __construct(private readonly int $noticeId) {}

    public function handle(CosinexTenderClient $client, CosinexDocumentManifestParser $parser): void
    {
        $notice = OpportunityNotice::find($this->noticeId);

        if ($notice === null) {
            Log::warning('FetchCosinexDocumentManifestJob: notice not found.', ['notice_id' => $this->noticeId]);

            return;
        }

        $url = $this->cosinexDocumentUrl($notice);

        if ($url === null) {
            Log::warning('FetchCosinexDocumentManifestJob: notice has no cosinex document URL, skipping.', [
                'notice_id' => $notice->id,
            ]);

            return;
        }

        $listing = $client->fetchDocumentListing($url);
        $manifest = $parser->parse($listing['body'], $listing['effective_url']);

        DocumentManifest::firstOrCreate(
            [
                'opportunity_notice_id' => $notice->id,
                'source_sha256' => $manifest['source_sha256'],
            ],
            [
                'portal' => self::PORTAL,
                'source_url' => $url,
                'status' => $manifest['status'],
                'documents' => $manifest['documents'],
                'document_count' => count($manifest['documents']),
                'fetched_at' => Carbon::now(),
            ]
        );
    }

    private function cosinexDocumentUrl(OpportunityNotice $notice): ?string
    {
        $terms = NoticeTerms::query()
            ->where('opportunity_notice_id', $notice->id)
            ->orderByDesc('id')
            ->first();

        foreach ($terms?->document_references ?? [] as $reference) {
            $url = $reference['uri'] ?? null;

            if (! is_string($url)) {
                continue;
            }

            foreach (self::URL_MARKERS as $marker) {
                if (str_contains($url, $marker)) {
                    return $url;
                }
            }
        }

        return null;
    }
}

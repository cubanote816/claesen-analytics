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
use Modules\Opportunities\Services\RibDocumentManifestParser;
use Modules\Opportunities\Services\RibTenderClient;

/**
 * Reads a notice's stored BT-15 document URL (CLA-565), and when it points
 * at a RIB-hosted tender, records which documents that tender publishes.
 * Never downloads the files themselves.
 *
 * Not registered on the scheduler and not dispatched from any boot-time or
 * provider code; dispatching it is a separate, manually authorized
 * operational decision — same pattern as every other connector.
 */
class FetchRibDocumentManifestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * RIB publishes tender detail pages under this host. The download URLs
     * embedded in the page point at per-portal hosts instead, which is why
     * they are read from the content rather than matched here.
     */
    private const RIB_HOST = 'meinauftrag.rib.de';

    public function __construct(private readonly int $noticeId) {}

    public function handle(RibTenderClient $client, RibDocumentManifestParser $parser): void
    {
        $notice = OpportunityNotice::find($this->noticeId);

        if ($notice === null) {
            Log::warning('FetchRibDocumentManifestJob: notice not found.', ['notice_id' => $this->noticeId]);

            return;
        }

        $url = $this->ribDocumentUrl($notice);

        if ($url === null) {
            Log::warning('FetchRibDocumentManifestJob: notice has no RIB document URL, skipping.', [
                'notice_id' => $notice->id,
            ]);

            return;
        }

        $manifest = $parser->parse($client->fetchTenderPage($url));

        DocumentManifest::firstOrCreate(
            [
                'opportunity_notice_id' => $notice->id,
                'source_sha256' => $manifest['source_sha256'],
            ],
            [
                'portal' => 'rib',
                'source_url' => $url,
                'status' => $manifest['status'],
                'documents' => $manifest['documents'],
                'document_count' => count($manifest['documents']),
                'fetched_at' => Carbon::now(),
            ]
        );
    }

    /**
     * The document URLs come from the terms parsed in CLA-565, newest first.
     * Only a RIB-hosted one is actionable here.
     */
    private function ribDocumentUrl(OpportunityNotice $notice): ?string
    {
        $terms = NoticeTerms::query()
            ->where('opportunity_notice_id', $notice->id)
            ->orderByDesc('id')
            ->first();

        foreach ($terms?->document_references ?? [] as $reference) {
            $url = $reference['uri'] ?? null;

            if (is_string($url) && str_contains($url, self::RIB_HOST)) {
                return $url;
            }
        }

        return null;
    }
}

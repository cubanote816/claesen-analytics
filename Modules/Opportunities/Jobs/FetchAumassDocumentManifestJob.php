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
use Modules\Opportunities\Services\AumassDocumentManifestParser;
use Modules\Opportunities\Services\AumassTenderClient;

/**
 * Reads a notice's stored BT-15 document URL (CLA-565), and when it points
 * at an aumass-hosted tender, records which documents that tender
 * publishes. Never downloads the files themselves, nor the bundle.
 *
 * Not registered on the scheduler and not dispatched from any boot-time or
 * provider code; dispatching it is a separate, manually authorized
 * operational decision — same pattern as every other connector.
 */
class FetchAumassDocumentManifestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const PORTAL = 'aumass';

    private const HOST = 'aumass.de';

    public function __construct(private readonly int $noticeId) {}

    public function handle(AumassTenderClient $client, AumassDocumentManifestParser $parser): void
    {
        $notice = OpportunityNotice::find($this->noticeId);

        if ($notice === null) {
            Log::warning('FetchAumassDocumentManifestJob: notice not found.', ['notice_id' => $this->noticeId]);

            return;
        }

        $url = $this->aumassDocumentUrl($notice);

        if ($url === null) {
            Log::warning('FetchAumassDocumentManifestJob: notice has no aumass document URL, skipping.', [
                'notice_id' => $notice->id,
            ]);

            return;
        }

        $page = $client->fetchPublicationPage($url);
        $manifest = $parser->parse($page['body'], $page['effective_url']);

        DocumentManifest::firstOrCreate(
            [
                'opportunity_notice_id' => $notice->id,
                'source_sha256' => $manifest['source_sha256'],
            ],
            [
                'portal' => self::PORTAL,
                'source_url' => $url,
                'bulk_download_url' => $manifest['bulk_download_url'],
                'status' => $manifest['status'],
                'documents' => $manifest['documents'],
                'document_count' => count($manifest['documents']),
                'fetched_at' => Carbon::now(),
            ]
        );
    }

    private function aumassDocumentUrl(OpportunityNotice $notice): ?string
    {
        $terms = NoticeTerms::query()
            ->where('opportunity_notice_id', $notice->id)
            ->orderByDesc('id')
            ->first();

        foreach ($terms?->document_references ?? [] as $reference) {
            $url = $reference['uri'] ?? null;

            if (is_string($url) && str_contains($url, self::HOST)) {
                return $url;
            }
        }

        return null;
    }
}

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
use Modules\Opportunities\Models\NoticeTerms;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Services\TedEformsClient;
use Modules\Opportunities\Services\TedEformsTermsParser;

/**
 * Downloads one TED notice's eForms XML and stores its structured tendering
 * terms. Not registered on the scheduler and not dispatched from any
 * boot-time or provider code; dispatching it is a separate, manually
 * authorized operational decision — same pattern as the four connectors.
 *
 * Only TED notices are eligible: a notice from another source carries a
 * foreign external id that is not a TED publication number, so it is
 * skipped rather than fetched against a URL that cannot resolve.
 */
class ParseTedNoticeTermsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const TED_NAMESPACE = 'ted';

    public function __construct(private readonly int $noticeId) {}

    public function handle(TedEformsClient $client, TedEformsTermsParser $parser): void
    {
        $notice = OpportunityNotice::with('source')->find($this->noticeId);

        if ($notice === null) {
            Log::warning('ParseTedNoticeTermsJob: notice not found.', ['notice_id' => $this->noticeId]);

            return;
        }

        if ($notice->source?->namespace !== self::TED_NAMESPACE) {
            Log::warning('ParseTedNoticeTermsJob: notice does not belong to TED, skipping.', [
                'notice_id' => $notice->id,
                'namespace' => $notice->source?->namespace,
            ]);

            return;
        }

        $terms = $parser->parse($client->fetchXml($notice->external_notice_id));

        NoticeTerms::firstOrCreate(
            [
                'opportunity_notice_id' => $notice->id,
                'source_sha256' => $terms['source_sha256'],
            ],
            [
                'procedure_code' => $terms['procedure_code'],
                'notice_language' => $terms['notice_language'],
                'submission_languages' => $terms['submission_languages'],
                'tender_guarantee_required' => $terms['tender_guarantee_required'],
                'award_criteria' => $terms['award_criteria'],
                'tenderer_requirements' => $terms['tenderer_requirements'],
                'document_references' => $terms['document_references'],
                'lot_count' => $terms['lot_count'],
                'parsed_at' => Carbon::now(),
            ]
        );
    }
}

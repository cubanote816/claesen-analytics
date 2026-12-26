<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Extraction;

use Carbon\CarbonImmutable;
use Modules\Opportunities\Models\NoticeExtraction;
use Modules\Opportunities\Models\OpportunityNotice;

class GeminiNoticeEvidenceExtractor implements NoticeEvidenceExtractor
{
    public function __construct(private readonly GeminiStructuredClient $client) {}

    public function extract(OpportunityNotice $notice): NoticeExtraction
    {
        $sourceText = trim(($notice->title ?? '')."\n".($notice->description ?? ''));
        $inputHash = hash('sha256', ClaimsSchema::VERSION.'|'.$sourceText);

        $cached = NoticeExtraction::query()
            ->where('extractor', ClaimsSchema::EXTRACTOR)
            ->where('extractor_version', ClaimsSchema::VERSION)
            ->where('input_hash', $inputHash)
            ->where('status', 'succeeded')
            ->first();

        if ($cached !== null) {
            return $cached;
        }

        $result = $this->client->generate(
            ClaimsSchema::systemInstruction(),
            $sourceText,
            ClaimsSchema::responseSchema(),
        );

        if ($result->rawClaims === null) {
            return NoticeExtraction::create([
                'opportunity_notice_id' => $notice->id,
                'extractor' => ClaimsSchema::EXTRACTOR,
                'extractor_version' => ClaimsSchema::VERSION,
                'input_hash' => $inputHash,
                'status' => $result->status,
                'error_summary' => $result->errorSummary,
                'extracted_at' => CarbonImmutable::now(),
            ]);
        }

        $validated = ClaimsValidator::validate($result->rawClaims, $sourceText);

        return NoticeExtraction::create([
            'opportunity_notice_id' => $notice->id,
            'extractor' => ClaimsSchema::EXTRACTOR,
            'extractor_version' => ClaimsSchema::VERSION,
            'input_hash' => $inputHash,
            'status' => $result->status,
            'claims' => $validated['claims'],
            'dropped_claims_count' => $validated['dropped_count'],
            'model_identifier' => $result->modelIdentifier,
            'response_sha256' => $result->responseSha256,
            'extracted_at' => CarbonImmutable::now(),
        ]);
    }
}

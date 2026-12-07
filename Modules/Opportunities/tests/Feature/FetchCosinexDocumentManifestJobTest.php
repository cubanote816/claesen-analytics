<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Enums\DocumentManifestStatus;
use Modules\Opportunities\Jobs\FetchCosinexDocumentManifestJob;
use Modules\Opportunities\Models\DocumentManifest;
use Modules\Opportunities\Models\NoticeTerms;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\CosinexDocumentManifestParser;
use Modules\Opportunities\Services\CosinexTenderClient;
use Tests\TestCase;

/**
 * CLA-568 Work Unit 3 — the job follows a notice's stored BT-15 document URL
 * when it points at a cosinex portal, records the manifest, and leaves every
 * other portal alone. Append-only, idempotent, never dispatched
 * automatically. All HTTP is faked against the committed real fixture.
 */
class FetchCosinexDocumentManifestJobTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/cosinex';

    private const COSINEX_URL = 'https://www.dtvp.de/Satellite/notice/CXP4DFRMQAR/documents';

    private function noticeWithDocumentUrl(?string $documentUrl): OpportunityNotice
    {
        $source = OpportunitySource::factory()->create(['namespace' => 'ted']);
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        $notice = OpportunityNotice::factory()->create([
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $opportunity->opportunity_source_id,
        ]);

        NoticeTerms::create([
            'opportunity_notice_id' => $notice->id,
            'document_references' => $documentUrl === null
                ? []
                : [['document_type' => 'non-restricted-document', 'uri' => $documentUrl]],
            'lot_count' => 1,
            'source_sha256' => hash('sha256', 'terms-'.$notice->id),
            'parsed_at' => now(),
        ]);

        return $notice;
    }

    private function runJob(OpportunityNotice $notice): void
    {
        (new FetchCosinexDocumentManifestJob($notice->id))->handle(
            app(CosinexTenderClient::class),
            app(CosinexDocumentManifestParser::class)
        );
    }

    public function test_it_records_the_manifest_for_a_cosinex_hosted_notice(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::COSINEX_URL);
        Http::fake([
            'dtvp.de/*' => Http::response(file_get_contents(self::FIXTURES.'/tender-with-documents.html'), 200),
        ]);

        $this->runJob($notice);

        $manifest = DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->sole();

        $this->assertSame('cosinex', $manifest->portal);
        $this->assertSame(DocumentManifestStatus::Available, $manifest->status);
        $this->assertSame(58, $manifest->document_count);
        $this->assertSame(self::COSINEX_URL, $manifest->source_url);
    }

    public function test_a_tender_removed_after_its_deadline_is_recorded_as_no_longer_public(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::COSINEX_URL);
        Http::fake([
            'dtvp.de/*' => Http::response(file_get_contents(self::FIXTURES.'/tender-not-found.html'), 404),
        ]);

        $this->runJob($notice);

        $manifest = DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->sole();

        $this->assertSame(DocumentManifestStatus::NoLongerPublic, $manifest->status);
        $this->assertSame(0, $manifest->document_count);
    }

    public function test_the_vmpsatellite_spelling_is_recognised_too(): void
    {
        $notice = $this->noticeWithDocumentUrl('https://www.vergabe-westfalen.de/VMPSatellite/notice/CXPWYYSLNPE/documents');
        Http::fake([
            'vergabe-westfalen.de/*' => Http::response(file_get_contents(self::FIXTURES.'/tender-with-documents.html'), 200),
        ]);

        $this->runJob($notice);

        $this->assertSame(1, DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->count());
    }

    public function test_reprocessing_identical_content_does_not_duplicate_manifests(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::COSINEX_URL);
        Http::fake([
            'dtvp.de/*' => Http::response(file_get_contents(self::FIXTURES.'/tender-with-documents.html'), 200),
        ]);

        $this->runJob($notice);
        $this->runJob($notice);

        $this->assertSame(1, DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->count());
    }

    public function test_a_notice_whose_documents_live_on_another_portal_is_never_fetched(): void
    {
        $notice = $this->noticeWithDocumentUrl('https://www.meinauftrag.rib.de/public/DetailsByPlatformIdAndTenderId/platformId/1/tenderId/300071');
        Http::fake();

        $this->runJob($notice);

        $this->assertSame(0, DocumentManifest::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_missing_notice_does_not_fail_the_job(): void
    {
        Http::fake();

        (new FetchCosinexDocumentManifestJob(999999))->handle(
            app(CosinexTenderClient::class),
            app(CosinexDocumentManifestParser::class)
        );

        $this->assertSame(0, DocumentManifest::query()->count());
        Http::assertNothingSent();
    }
}

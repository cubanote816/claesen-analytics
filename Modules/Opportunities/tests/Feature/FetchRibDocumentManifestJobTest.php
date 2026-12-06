<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use LogicException;
use Modules\Opportunities\Enums\DocumentManifestStatus;
use Modules\Opportunities\Jobs\FetchRibDocumentManifestJob;
use Modules\Opportunities\Models\DocumentManifest;
use Modules\Opportunities\Models\NoticeTerms;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\RibDocumentManifestParser;
use Modules\Opportunities\Services\RibTenderClient;
use Tests\TestCase;

/**
 * CLA-567 Work Unit 3 — the job follows a notice's stored BT-15 document
 * URL when it points at RIB, records the manifest, and leaves every other
 * portal alone. Idempotent per (notice, source hash), append-only, never
 * dispatched automatically. All HTTP is faked against the committed real
 * fixture; no live network call and no file bytes.
 */
class FetchRibDocumentManifestJobTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/rib';

    private const RIB_URL = 'https://www.meinauftrag.rib.de/public/DetailsByPlatformIdAndTenderId/platformId/1/tenderId/300071';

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

    private function fakeRibPage(string $fixture): void
    {
        Http::fake([
            'meinauftrag.rib.de/*' => Http::response(
                file_get_contents(self::FIXTURES."/{$fixture}.html"),
                200
            ),
        ]);
    }

    private function runJob(OpportunityNotice $notice): void
    {
        (new FetchRibDocumentManifestJob($notice->id))->handle(
            app(RibTenderClient::class),
            app(RibDocumentManifestParser::class)
        );
    }

    public function test_it_records_the_manifest_for_a_rib_hosted_notice(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::RIB_URL);
        $this->fakeRibPage('tender-with-documents');

        $this->runJob($notice);

        $manifest = DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->sole();

        $this->assertSame(DocumentManifestStatus::Available, $manifest->status);
        $this->assertSame(114, $manifest->document_count);
        $this->assertSame(self::RIB_URL, $manifest->source_url);
        $this->assertCount(114, $manifest->documents);
    }

    public function test_a_withdrawn_tender_is_recorded_with_its_own_status_and_no_documents(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::RIB_URL);
        $this->fakeRibPage('tender-no-longer-public');

        $this->runJob($notice);

        $manifest = DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->sole();

        $this->assertSame(DocumentManifestStatus::NoLongerPublic, $manifest->status);
        $this->assertSame(0, $manifest->document_count);
    }

    public function test_reprocessing_identical_content_does_not_duplicate_manifests(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::RIB_URL);
        $this->fakeRibPage('tender-with-documents');

        $this->runJob($notice);
        $this->runJob($notice);

        $this->assertSame(1, DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->count());
    }

    public function test_a_notice_whose_documents_live_on_another_portal_is_never_fetched(): void
    {
        $notice = $this->noticeWithDocumentUrl('https://www.publicprocurement.be/publication-workspaces/abc/documents');
        Http::fake();

        $this->runJob($notice);

        $this->assertSame(0, DocumentManifest::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_notice_without_any_document_url_is_skipped(): void
    {
        $notice = $this->noticeWithDocumentUrl(null);
        Http::fake();

        $this->runJob($notice);

        $this->assertSame(0, DocumentManifest::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_missing_notice_does_not_fail_the_job(): void
    {
        Http::fake();

        (new FetchRibDocumentManifestJob(999999))->handle(
            app(RibTenderClient::class),
            app(RibDocumentManifestParser::class)
        );

        $this->assertSame(0, DocumentManifest::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_stored_manifest_cannot_be_mutated_afterward(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::RIB_URL);
        $this->fakeRibPage('tender-with-documents');

        $this->runJob($notice);

        $manifest = DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->sole();

        $this->expectException(LogicException::class);

        $manifest->update(['document_count' => 0]);
    }
}

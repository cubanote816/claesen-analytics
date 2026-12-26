<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Opportunities\Enums\DocumentManifestStatus;
use Modules\Opportunities\Jobs\FetchAumassDocumentManifestJob;
use Modules\Opportunities\Models\DocumentManifest;
use Modules\Opportunities\Models\NoticeTerms;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\AumassDocumentManifestParser;
use Modules\Opportunities\Services\AumassTenderClient;
use Tests\TestCase;

/**
 * CLA-569 Work Unit 3 — the job follows a notice's stored BT-15 document URL
 * when it points at aumass, records the manifest and the one bundle link,
 * and leaves every other portal alone. All HTTP is faked against the
 * committed real fixture.
 */
class FetchAumassDocumentManifestJobTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/aumass';

    private const AUMASS_URL = 'https://plattform.aumass.de/Veroeffentlichung/av284afa-eu';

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
        (new FetchAumassDocumentManifestJob($notice->id))->handle(
            app(AumassTenderClient::class),
            app(AumassDocumentManifestParser::class)
        );
    }

    public function test_it_records_the_manifest_and_the_bundle_link(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::AUMASS_URL);
        Http::fake([
            'aumass.de/*' => Http::response(file_get_contents(self::FIXTURES.'/tender-with-documents.html'), 200),
        ]);

        $this->runJob($notice);

        $manifest = DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->sole();

        $this->assertSame('aumass', $manifest->portal);
        $this->assertSame(DocumentManifestStatus::Available, $manifest->status);
        $this->assertSame(27, $manifest->document_count);
        $this->assertStringContainsString('doctype=allfiles', (string) $manifest->bulk_download_url);
    }

    public function test_stored_documents_carry_no_per_file_url(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::AUMASS_URL);
        Http::fake([
            'aumass.de/*' => Http::response(file_get_contents(self::FIXTURES.'/tender-with-documents.html'), 200),
        ]);

        $this->runJob($notice);

        $manifest = DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->sole();

        foreach ($manifest->documents as $document) {
            $this->assertNull($document['url']);
        }
    }

    public function test_a_real_tender_without_a_document_table_is_stored_as_documents_unavailable(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::AUMASS_URL);
        Http::fake([
            'aumass.de/*' => Http::response(file_get_contents(self::FIXTURES.'/tender-open-no-documents.html'), 200),
        ]);

        $this->runJob($notice);

        $manifest = DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->sole();

        $this->assertSame(DocumentManifestStatus::DocumentsUnavailable, $manifest->status);
        $this->assertSame(0, $manifest->document_count);
    }

    public function test_reprocessing_identical_content_does_not_duplicate_manifests(): void
    {
        $notice = $this->noticeWithDocumentUrl(self::AUMASS_URL);
        Http::fake([
            'aumass.de/*' => Http::response(file_get_contents(self::FIXTURES.'/tender-with-documents.html'), 200),
        ]);

        $this->runJob($notice);
        $this->runJob($notice);

        $this->assertSame(1, DocumentManifest::query()->where('opportunity_notice_id', $notice->id)->count());
    }

    public function test_a_notice_whose_documents_live_on_another_portal_is_never_fetched(): void
    {
        $notice = $this->noticeWithDocumentUrl('https://www.dtvp.de/Satellite/notice/CXP4DFRMQAR/documents');
        Http::fake();

        $this->runJob($notice);

        $this->assertSame(0, DocumentManifest::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_missing_notice_does_not_fail_the_job(): void
    {
        Http::fake();

        (new FetchAumassDocumentManifestJob(999999))->handle(
            app(AumassTenderClient::class),
            app(AumassDocumentManifestParser::class)
        );

        $this->assertSame(0, DocumentManifest::query()->count());
        Http::assertNothingSent();
    }
}

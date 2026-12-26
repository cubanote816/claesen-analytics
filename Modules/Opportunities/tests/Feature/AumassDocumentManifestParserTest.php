<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Enums\DocumentManifestStatus;
use Modules\Opportunities\Services\AumassDocumentManifestParser;
use Tests\TestCase;

/**
 * CLA-569 (OPP-103e) — the aumass manifest parser reads a tender's document
 * table. Every expectation below was observed in the committed fixture, an
 * unmodified real plattform.aumass.de page. No network, no database, no
 * file bytes.
 */
class AumassDocumentManifestParserTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/aumass';

    private const EFFECTIVE_URL = 'https://plattform.aumass.de/Publication/TenderPreviewQrCode?id=99afd92e-a1ef-48e0-b870-e6a4cf9008b8';

    /**
     * @return array{status: DocumentManifestStatus, documents: list<array<string, mixed>>, bulk_download_url: ?string, source_sha256: string}
     */
    private function parse(): array
    {
        return (new AumassDocumentManifestParser)->parse(
            file_get_contents(self::FIXTURES.'/tender-with-documents.html'),
            self::EFFECTIVE_URL
        );
    }

    public function test_the_real_tender_yields_every_listed_document(): void
    {
        $manifest = $this->parse();

        $this->assertSame(DocumentManifestStatus::Available, $manifest['status']);
        $this->assertCount(27, $manifest['documents']);
    }

    public function test_no_document_claims_a_per_file_url_because_the_portal_publishes_none(): void
    {
        foreach ($this->parse()['documents'] as $document) {
            $this->assertNotSame('', $document['name']);
            $this->assertNull($document['url']);
        }
    }

    public function test_the_bundle_is_recorded_once_for_the_manifest(): void
    {
        $this->assertSame(
            'https://plattform.aumass.de/Document/GetDocument?doctype=allfiles&aumassid=AV284AFA-EU',
            $this->parse()['bulk_download_url']
        );
    }

    public function test_the_file_type_description_and_size_are_kept_as_published(): void
    {
        $documents = $this->parse()['documents'];

        $pdf = array_values(array_filter(
            $documents,
            static fn (array $document): bool => $document['name'] === 'LV 40 Elektro 260814.pdf'
        ));

        $this->assertSame('PDF-Datei', $pdf[0]['type_description']);
        $this->assertSame('3884 Kb', $pdf[0]['size_label']);
    }

    public function test_a_page_count_is_read_when_published_and_left_null_otherwise(): void
    {
        $documents = $this->parse()['documents'];

        $byName = array_column($documents, null, 'name');

        $this->assertSame(298, $byName['LV 40 Elektro 260814.pdf']['page_count']);
        $this->assertNull($byName['LV 40 Elektro 260814.X83']['page_count']);
    }

    public function test_the_gaeb_exchange_formats_are_listed_alongside_the_pdf(): void
    {
        $names = array_column($this->parse()['documents'], 'name');

        foreach (['.pdf', '.D83', '.P83', '.X83'] as $extension) {
            $this->assertContains('LV 40 Elektro 260814'.$extension, $names);
        }
    }

    /**
     * CLA-572 -- verified live: a real, valid tender ID (title carries its
     * actual name, not the not-found marker) can render no document table
     * for two genuinely different reasons that this portal makes
     * indistinguishable: a confirmed-closed tender (this fixture, deadline
     * long past) and a confirmed-open one (the next test, deadline in the
     * future) produce the exact same page shape. Neither is NoLongerPublic.
     */
    public function test_a_real_closed_tender_without_a_document_table_is_documents_unavailable_not_no_longer_public(): void
    {
        $manifest = (new AumassDocumentManifestParser)->parse(
            file_get_contents(self::FIXTURES.'/tender-closed-no-documents.html'),
            self::EFFECTIVE_URL
        );

        $this->assertSame(DocumentManifestStatus::DocumentsUnavailable, $manifest['status']);
        $this->assertSame([], $manifest['documents']);
        $this->assertNull($manifest['bulk_download_url']);
    }

    public function test_a_real_open_tender_without_a_document_table_is_documents_unavailable_not_no_longer_public(): void
    {
        $manifest = (new AumassDocumentManifestParser)->parse(
            file_get_contents(self::FIXTURES.'/tender-open-no-documents.html'),
            self::EFFECTIVE_URL
        );

        $this->assertSame(DocumentManifestStatus::DocumentsUnavailable, $manifest['status']);
        $this->assertSame([], $manifest['documents']);
    }

    /**
     * The one real, reliable "gone" signal aumass gives: verified live
     * against a deliberately invalid tender slug, the page still returns
     * HTTP 200 but its own <title> is exactly the not-found marker, unlike
     * every valid-ID case (open, closed, or with documents), whose <title>
     * always carries the tender's real name instead.
     */
    public function test_a_genuinely_unknown_tender_id_is_reported_as_no_longer_public(): void
    {
        $manifest = (new AumassDocumentManifestParser)->parse(
            file_get_contents(self::FIXTURES.'/tender-not-found.html'),
            self::EFFECTIVE_URL
        );

        $this->assertSame(DocumentManifestStatus::NoLongerPublic, $manifest['status']);
        $this->assertSame([], $manifest['documents']);
        $this->assertNull($manifest['bulk_download_url']);
    }

    public function test_a_missing_body_is_reported_as_no_longer_public(): void
    {
        $manifest = (new AumassDocumentManifestParser)->parse(null, self::EFFECTIVE_URL);

        $this->assertSame(DocumentManifestStatus::NoLongerPublic, $manifest['status']);
        $this->assertSame([], $manifest['documents']);
    }

    public function test_the_source_hash_is_stable_for_identical_input(): void
    {
        $this->assertSame($this->parse()['source_sha256'], $this->parse()['source_sha256']);
        $this->assertSame(64, strlen($this->parse()['source_sha256']));
    }
}

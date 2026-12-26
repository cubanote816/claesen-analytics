<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Enums\DocumentManifestStatus;
use Modules\Opportunities\Services\CosinexDocumentManifestParser;
use Tests\TestCase;

/**
 * CLA-568 (OPP-103d) — the cosinex manifest parser reads a tender's document
 * table. Every expectation below was observed in the committed fixture, an
 * unmodified real dtvp.de page. No network, no database, no file bytes.
 */
class CosinexDocumentManifestParserTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/cosinex';

    /**
     * The real post-redirect URL the BT-15 link resolves to, jsessionid and
     * all -- exactly what the client hands the parser.
     */
    private const EFFECTIVE_URL = 'https://www.dtvp.de/Satellite/public/company/project/CXP4DFRMQAR/de/documents;jsessionid=cCZ36pEDnt6mT2Nf3m_BsffcwMOfmsRmRw55QC8v.psat02?0';

    /**
     * @return array{status: DocumentManifestStatus, documents: list<array<string, mixed>>, source_sha256: string}
     */
    private function parse(string $fixture = 'tender-with-documents', ?string $effectiveUrl = null): array
    {
        return (new CosinexDocumentManifestParser)->parse(
            file_get_contents(self::FIXTURES."/{$fixture}.html"),
            $effectiveUrl ?? self::EFFECTIVE_URL
        );
    }

    public function test_the_real_tender_yields_every_listed_document(): void
    {
        $manifest = $this->parse();

        $this->assertSame(DocumentManifestStatus::Available, $manifest['status']);
        $this->assertCount(58, $manifest['documents']);
    }

    public function test_every_document_carries_its_own_name_and_url(): void
    {
        foreach ($this->parse()['documents'] as $document) {
            $this->assertNotSame('', $document['name']);
            $this->assertStringStartsWith('https://', $document['url']);
        }
    }

    public function test_documents_are_grouped_under_the_heading_that_precedes_them(): void
    {
        $counts = array_count_values(array_column($this->parse()['documents'], 'section'));
        ksort($counts);

        $this->assertSame(
            [
                'Anschreiben' => 12,
                'Leistungsbeschreibungen' => 2,
                'Sonstiges' => 37,
                'Vom Unternehmen auszufüllende Dokumente' => 7,
            ],
            $counts
        );
    }

    public function test_german_umlauts_survive_the_pages_declared_latin1_encoding(): void
    {
        $names = array_column($this->parse()['documents'], 'name');

        $this->assertContains('Eigenerklärung RUS-Sanktionen (vv-bau Anlage 6-031).pdf', $names);
    }

    public function test_relative_links_resolve_against_the_post_redirect_url(): void
    {
        $documents = $this->parse()['documents'];

        $first = array_values(array_filter(
            $documents,
            static fn (array $document): bool => $document['name'] === '211_EU.pdf'
        ));

        // Verified live: this exact URL returns HTTP 200 application/pdf.
        $this->assertSame(
            'https://www.dtvp.de/Satellite/public/company/project/CXP4DFRMQAR/de/documents/address/211_EU.pdf',
            $first[0]['url']
        );
    }

    public function test_the_session_id_is_stripped_from_every_stored_url(): void
    {
        foreach ($this->parse()['documents'] as $document) {
            $this->assertStringNotContainsStringIgnoringCase('jsessionid', $document['url']);
        }
    }

    public function test_the_added_date_is_normalized_and_the_size_is_kept_as_published(): void
    {
        $documents = $this->parse()['documents'];

        $first = array_values(array_filter(
            $documents,
            static fn (array $document): bool => $document['name'] === '211_EU.pdf'
        ));

        $this->assertSame('2026-08-14', $first[0]['added_on']);
        $this->assertSame('pdf', $first[0]['type']);
        $this->assertSame('281,4 KB', $first[0]['size_label']);
    }

    public function test_a_non_pdf_tender_format_is_reported_as_published(): void
    {
        $types = array_values(array_unique(array_column($this->parse()['documents'], 'type')));

        sort($types);

        $this->assertSame(['X83', 'pdf'], $types);
    }

    public function test_a_tender_no_longer_public_has_no_body_and_an_explicit_status(): void
    {
        $manifest = (new CosinexDocumentManifestParser)->parse(null, self::EFFECTIVE_URL);

        $this->assertSame(DocumentManifestStatus::NoLongerPublic, $manifest['status']);
        $this->assertSame([], $manifest['documents']);
    }

    public function test_the_source_hash_is_stable_for_identical_input(): void
    {
        $this->assertSame($this->parse()['source_sha256'], $this->parse()['source_sha256']);
        $this->assertSame(64, strlen($this->parse()['source_sha256']));
    }
}

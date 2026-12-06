<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Enums\DocumentManifestStatus;
use Modules\Opportunities\Services\RibDocumentManifestParser;
use Tests\TestCase;

/**
 * CLA-567 (OPP-103c) — the RIB manifest parser reads which documents a
 * tender publishes out of the embedded JSON on its public page. Every
 * expectation below was observed in the committed fixtures, which are
 * unmodified real RIB pages. No network, no database, no file bytes.
 */
class RibDocumentManifestParserTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/rib';

    /**
     * @return array{status: DocumentManifestStatus, documents: list<array<string, mixed>>, source_sha256: string}
     */
    private function parse(string $fixture): array
    {
        return (new RibDocumentManifestParser)->parse(
            file_get_contents(self::FIXTURES."/{$fixture}.html")
        );
    }

    public function test_every_parsed_document_carries_its_own_name_and_url(): void
    {
        $manifest = $this->parse('tender-with-documents');

        $this->assertNotEmpty($manifest['documents']);

        foreach ($manifest['documents'] as $document) {
            $this->assertNotSame('', $document['name']);
            $this->assertNotSame('', $document['url']);
            $this->assertStringStartsWith('https://', $document['url']);
        }
    }

    public function test_the_real_tender_yields_every_file_across_all_categories(): void
    {
        $manifest = $this->parse('tender-with-documents');

        $this->assertSame(DocumentManifestStatus::Available, $manifest['status']);
        $this->assertCount(114, $manifest['documents']);

        $counts = array_count_values(array_column($manifest['documents'], 'category'));
        ksort($counts);

        $this->assertSame(
            [
                'attachments' => 91,
                'attachments_changed' => 17,
                'notices' => 5,
                'questions_answers' => 1,
            ],
            $counts
        );
    }

    public function test_ribs_own_help_link_is_not_recorded_as_a_tender_document(): void
    {
        $manifest = $this->parse('tender-with-documents');

        $this->assertStringContainsString(
            'mit_avasign.html',
            file_get_contents(self::FIXTURES.'/tender-with-documents.html'),
            'The fixture is expected to still contain RIB\'s help link.'
        );

        foreach ($manifest['documents'] as $document) {
            $this->assertStringNotContainsString('mit_avasign', $document['url']);
        }
    }

    public function test_nested_files_keep_their_folder_path_and_top_level_files_have_none(): void
    {
        $documents = $this->parse('tender-with-documents')['documents'];

        $paths = array_column($documents, 'folder_path');

        $this->assertContains('', $paths, 'Top-level files should carry an empty folder path.');
        $this->assertContains('Award documents Part 1', $paths);
        $this->assertContains('Award documents Part 2/Planungsunterlagen', $paths);
    }

    public function test_a_deeply_nested_lighting_plan_keeps_its_full_context(): void
    {
        $documents = $this->parse('tender-with-documents')['documents'];

        $plan = array_values(array_filter(
            $documents,
            static fn (array $document): bool => $document['name'] === '4509-3_911_Schema Beleuchtung--.pdf'
        ));

        $this->assertCount(1, $plan);
        $this->assertSame('attachments', $plan[0]['category']);
        $this->assertSame('Award documents Part 2/Planungsunterlagen', $plan[0]['folder_path']);
    }

    public function test_download_urls_are_read_verbatim_and_never_constructed(): void
    {
        $documents = $this->parse('tender-with-documents')['documents'];

        $notice = array_values(array_filter(
            $documents,
            static fn (array $document): bool => $document['name'] === 'eForm_16_23914.pdf'
        ));

        $this->assertSame(
            'https://my.vergabe.bayern.de/remote/download.php?k=edb45a142c220d19e6bd2f6cd3497a36',
            $notice[0]['url']
        );
    }

    public function test_a_withdrawn_tender_is_an_explicit_status_not_an_empty_manifest(): void
    {
        $manifest = $this->parse('tender-no-longer-public');

        $this->assertSame(DocumentManifestStatus::NoLongerPublic, $manifest['status']);
        $this->assertSame([], $manifest['documents']);
    }

    public function test_null_document_categories_are_tolerated(): void
    {
        $html = file_get_contents(self::FIXTURES.'/tender-with-documents.html');

        $this->assertStringContainsString(
            'documentsApplicationForm    = null',
            $html,
            'The fixture is expected to contain at least one null category.'
        );

        $this->assertSame(DocumentManifestStatus::Available, $this->parse('tender-with-documents')['status']);
    }

    public function test_a_category_is_never_truncated_by_a_bracket_inside_a_filename(): void
    {
        $html = <<<'HTML'
            <script>
            var documentsNotices = [{"id":"a","data":[{"value":"<a href=\"https://host/d.php?k=1\">weird ]; name.pdf</a>","icon":"file"}]},{"id":"b","data":[{"value":"<a href=\"https://host/d.php?k=2\">second.pdf</a>","icon":"file"}]}];
            var documentsAttachments = null;
            </script>
            HTML;

        $manifest = (new RibDocumentManifestParser)->parse($html);

        $this->assertCount(2, $manifest['documents']);
        $this->assertSame('weird ]; name.pdf', $manifest['documents'][0]['name']);
        $this->assertSame('second.pdf', $manifest['documents'][1]['name']);
    }

    public function test_the_source_hash_is_stable_for_identical_input(): void
    {
        $first = $this->parse('tender-with-documents')['source_sha256'];
        $second = $this->parse('tender-with-documents')['source_sha256'];

        $this->assertSame($first, $second);
        $this->assertSame(64, strlen($first));
    }
}

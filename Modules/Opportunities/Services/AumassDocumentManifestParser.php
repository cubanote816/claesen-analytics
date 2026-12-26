<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Modules\Opportunities\Enums\DocumentManifestStatus;

/**
 * Parses an aumass tender page into the manifest of documents it publishes
 * (CLA-569). Deterministic, offline, no LLM, no bytes fetched.
 *
 * The defining difference from RIB and cosinex: aumass publishes **no
 * per-file link at all**, only one bundle of every tender document. So each
 * file is stored with a null url -- its individual URL genuinely does not
 * exist -- and the bundle is recorded once, for the manifest as a whole.
 * Repeating the bundle URL on every file would claim that requesting it
 * returns that file, when it returns the whole archive.
 *
 * In exchange aumass publishes more per file than either other portal: a
 * human file-type description and, for PDFs, a page count.
 *
 * CLA-572 -- a document table can be absent for two genuinely different
 * reasons, and only one of them is a real "gone" state:
 *
 * 1. The URL is truly unknown to aumass: the page's own <title> is exactly
 *    "Die Veröffentlichung wurde nicht gefunden." (verified live against a
 *    deliberately invalid tender slug). This maps to NoLongerPublic.
 * 2. The tender ID is real -- the <title> carries its actual name -- but the
 *    page still renders no document table. Verified live this happens for
 *    both a confirmed-open tender (future TED deadline) and two
 *    confirmed-closed ones (deadlines long past): the same page shape occurs
 *    regardless of open/closed status, so it carries no reliable evidence
 *    either way. This maps to DocumentsUnavailable, never NoLongerPublic.
 */
class AumassDocumentManifestParser
{
    private const NOT_FOUND_TITLE = 'Die Veröffentlichung wurde nicht gefunden.';

    /**
     * @return array{status: DocumentManifestStatus, documents: list<array<string, mixed>>, bulk_download_url: ?string, source_sha256: string}
     */
    public function parse(?string $html, string $effectiveUrl): array
    {
        if ($html === null || trim($html) === '') {
            return $this->withoutDocuments(DocumentManifestStatus::NoLongerPublic, $html);
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // aumass declares <meta charset="utf-8">, so the bytes go to libxml
        // untouched and it transcodes them -- the same rule that keeps the
        // ISO-8859-1 cosinex pages intact.
        $document->loadHTML($html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);

        $rows = $xpath->query('//table[.//th[normalize-space()="Dateiname"]]//tr[td]');

        if ($rows === false || $rows->length === 0) {
            $status = $this->title($xpath) === self::NOT_FOUND_TITLE
                ? DocumentManifestStatus::NoLongerPublic
                : DocumentManifestStatus::DocumentsUnavailable;

            return $this->withoutDocuments($status, $html);
        }

        $documents = [];

        foreach ($rows as $row) {
            if (! $row instanceof DOMElement) {
                continue;
            }

            $parsed = $this->parseRow($row, $xpath);

            if ($parsed !== null) {
                $documents[] = $parsed;
            }
        }

        return [
            'status' => DocumentManifestStatus::Available,
            'documents' => $documents,
            'bulk_download_url' => $this->bulkDownloadUrl($xpath, $effectiveUrl),
            'source_sha256' => hash('sha256', $html),
        ];
    }

    /**
     * @return array{status: DocumentManifestStatus, documents: list<array<string, mixed>>, bulk_download_url: ?string, source_sha256: string}
     */
    private function withoutDocuments(DocumentManifestStatus $status, ?string $html): array
    {
        return [
            'status' => $status,
            'documents' => [],
            'bulk_download_url' => null,
            'source_sha256' => hash('sha256', (string) $html),
        ];
    }

    private function title(DOMXPath $xpath): ?string
    {
        $nodes = $xpath->query('//title');

        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        return trim($nodes->item(0)?->textContent ?? '');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseRow(DOMElement $row, DOMXPath $xpath): ?array
    {
        $cells = $xpath->query('./td', $row);

        if ($cells === false || $cells->length < 3) {
            return null;
        }

        $name = $this->text($cells->item(0));

        if ($name === '') {
            return null;
        }

        return [
            'name' => $name,
            // No per-file URL exists on this portal; the bundle is recorded
            // once on the manifest instead.
            'url' => null,
            'type_description' => $this->text($cells->item(1)) ?: null,
            'size_label' => $this->text($cells->item(2)) ?: null,
            'page_count' => $this->pageCount($cells->item(3)),
        ];
    }

    private function pageCount(?\DOMNode $cell): ?int
    {
        $value = $this->text($cell);

        return preg_match('/^\d+$/', $value) === 1 ? (int) $value : null;
    }

    /**
     * The bundle link is root-relative (`/Document/GetDocument?...`), so only
     * the origin of the effective URL is needed to resolve it.
     */
    private function bulkDownloadUrl(DOMXPath $xpath, string $effectiveUrl): ?string
    {
        $links = $xpath->query('//a[contains(@href, "doctype=allfiles")]/@href');

        if ($links === false || $links->length === 0) {
            return null;
        }

        $href = trim((string) $links->item(0)?->nodeValue);

        if ($href === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $href) === 1) {
            return $href;
        }

        $parts = parse_url($effectiveUrl);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        return $origin.(str_starts_with($href, '/') ? $href : '/'.$href);
    }

    private function text(?\DOMNode $node): string
    {
        if ($node === null) {
            return '';
        }

        // The size column pads with non-breaking spaces, which are not \s.
        $value = str_replace("\u{00A0}", ' ', $node->textContent);

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }
}

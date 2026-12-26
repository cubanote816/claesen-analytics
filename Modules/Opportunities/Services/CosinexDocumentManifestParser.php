<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Modules\Opportunities\Enums\DocumentManifestStatus;

/**
 * Parses a cosinex tender page into the manifest of documents it publishes
 * (CLA-568). Deterministic, offline, no LLM, and no file bytes are fetched.
 *
 * cosinex renders a real HTML table rather than RIB's embedded JSON, and
 * publishes more per file: the date it was added, its type and its size.
 * Every field of a document is read from that document's own table row, so
 * a name can never be paired with another file's link.
 *
 * Two portal-specific facts, both verified live:
 *
 * 1. The page is served as ISO-8859-1. It is transcoded before parsing, or
 *    every German umlaut in a filename is mangled.
 * 2. The BT-15 URL redirects, and the row links are relative. They are
 *    resolved against the *effective* (post-redirect) URL; resolving them
 *    against the original yields 404s.
 */
class CosinexDocumentManifestParser
{
    /**
     * @return array{status: DocumentManifestStatus, documents: list<array<string, mixed>>, source_sha256: string}
     */
    public function parse(?string $html, string $effectiveUrl): array
    {
        if ($html === null || trim($html) === '') {
            return [
                'status' => DocumentManifestStatus::NoLongerPublic,
                'documents' => [],
                'source_sha256' => hash('sha256', (string) $html),
            ];
        }

        $document = $this->load($html);
        $xpath = new DOMXPath($document);

        $rows = $xpath->query('//tr[.//span[contains(@class, "actionDownloadIcon")]]');
        $documents = [];

        foreach ($rows ?: [] as $row) {
            if (! $row instanceof DOMElement) {
                continue;
            }

            $parsed = $this->parseRow($row, $xpath, $effectiveUrl);

            if ($parsed !== null) {
                $documents[] = $parsed;
            }
        }

        return [
            'status' => DocumentManifestStatus::Available,
            'documents' => $documents,
            'source_sha256' => hash('sha256', $html),
        ];
    }

    /**
     * cosinex serves ISO-8859-1 and says so in its own charset meta tag, so
     * the bytes are handed to libxml untouched and it transcodes them.
     *
     * Transcoding here first and then loading would double-encode every
     * umlaut: libxml still honours the page's meta tag, so it would read
     * already-UTF-8 bytes as Latin-1 ("auszufüllende" -> "auszufÃ¼llende").
     * Deferring to the declared charset also keeps a portal that one day
     * serves UTF-8 working without a change.
     */
    private function load(string $html): DOMDocument
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseRow(DOMElement $row, DOMXPath $xpath, string $effectiveUrl): ?array
    {
        $cells = $xpath->query('./td', $row);

        if ($cells === false || $cells->length < 5) {
            return null;
        }

        $name = $this->text($cells->item(0));
        $url = $this->resolve($this->actionUrl($row, $xpath), $effectiveUrl);

        if ($name === '' || $url === null) {
            return null;
        }

        return [
            'section' => $this->section($row, $xpath),
            'name' => $name,
            'url' => $url,
            'added_on' => $this->isoDate($this->text($cells->item(1))),
            'type' => $this->type($cells->item(2), $xpath),
            // Kept as the portal published it. Turning "206 KB" into a byte
            // count would mean guessing whether the portal means 1000 or
            // 1024, which is exactly the kind of number this module never
            // fabricates.
            'size_label' => $this->text($cells->item(3)) ?: null,
        ];
    }

    private function actionUrl(DOMElement $row, DOMXPath $xpath): ?string
    {
        $actions = $xpath->query('.//span[contains(@class, "actionDownloadIcon")]/@onclick', $row);

        if ($actions === false || $actions->length === 0) {
            return null;
        }

        $onclick = (string) $actions->item(0)?->nodeValue;

        if (preg_match('/location\.href\s*=\s*[\'"]([^\'"]+)[\'"]/', $onclick, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /**
     * The nearest heading above the row names the section it belongs to --
     * "Leistungsbeschreibungen", "Vertragsbedingungen" and so on. Sections
     * span several tables, so the heading is found by document order rather
     * than by table.
     */
    private function section(DOMElement $row, DOMXPath $xpath): string
    {
        $headings = $xpath->query('preceding::div[contains(@class, "projectRoomHeads")]', $row);

        if ($headings === false || $headings->length === 0) {
            return '';
        }

        return $this->text($headings->item($headings->length - 1));
    }

    private function type(?\DOMNode $cell, DOMXPath $xpath): ?string
    {
        if ($cell === null) {
            return null;
        }

        $titles = $xpath->query('.//@title', $cell);

        foreach ($titles ?: [] as $title) {
            if (preg_match('/^Typ:\s*(.+)$/u', trim((string) $title->nodeValue), $matches) === 1) {
                return trim($matches[1]);
            }
        }

        return null;
    }

    /**
     * cosinex prints dates as dd.mm.yyyy. Anything else stays null rather
     * than being coerced into a date that was never published.
     */
    private function isoDate(string $value): ?string
    {
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', trim($value), $matches) !== 1) {
            return null;
        }

        return "{$matches[3]}-{$matches[2]}-{$matches[1]}";
    }

    /**
     * Resolves a row's relative link against the effective URL, dropping any
     * `;jsessionid=` segment: the session id is per-visit state, and the
     * plain URL was verified to download anonymously without it.
     */
    private function resolve(?string $relative, string $effectiveUrl): ?string
    {
        if ($relative === null || trim($relative) === '') {
            return null;
        }

        $relative = preg_replace('/;jsessionid=[^\/?#]*/i', '', trim($relative)) ?? $relative;

        if (preg_match('#^https?://#i', $relative) === 1) {
            return $relative;
        }

        $base = preg_replace('/[?#].*$/', '', $effectiveUrl) ?? $effectiveUrl;
        $base = preg_replace('/;jsessionid=[^\/?#]*/i', '', $base) ?? $base;

        $parts = parse_url($base);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        $directory = substr($path, 0, (int) strrpos($path, '/') + 1);

        $relativePath = preg_replace('#^\./#', '', $relative) ?? $relative;

        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($relativePath, '/')) {
            return $origin.$relativePath;
        }

        return $origin.$directory.$relativePath;
    }

    private function text(?\DOMNode $node): string
    {
        if ($node === null) {
            return '';
        }

        return trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? $node->textContent);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Modules\Opportunities\Enums\DocumentManifestStatus;

/**
 * Parses a RIB tender page into the manifest of documents it publishes
 * (CLA-567). Deterministic, offline, no LLM, and no file bytes are ever
 * fetched -- only the page that lists them.
 *
 * Three invariants, each forced by a real observation in the fixtures:
 *
 * 1. A file's name and URL are read from the same node. RIB embeds each
 *    document as a self-contained JSON object, so unlike the eForms XML of
 *    CLA-565 there is no temptation to pair two flat lists by index.
 * 2. A page that renders no document blocks at all is NoLongerPublic, a
 *    real state RIB serves with HTTP 200 once a tender's publication
 *    period ends. It is detected structurally, never by matching the
 *    page's prose, which is localized.
 * 3. Download URLs are read verbatim from the content and never
 *    assembled, so a RIB portal on a different host needs no change here.
 */
class RibDocumentManifestParser
{
    /**
     * Document categories RIB declares on a tender page, mapped to the
     * stable key used in the stored manifest. Several of these arrive as
     * the literal `null` on a real page and simply contribute nothing.
     *
     * `documentsOfferInformation` is deliberately excluded: on the real
     * fixture its only entry is "Invoke help for electronic tender",
     * linking to RIB's own help page about their signing tool over plain
     * HTTP. It is a UI affordance, not tender content, and it is the only
     * entry on the whole page whose URL is not a download link.
     */
    private const CATEGORIES = [
        'notices' => 'documentsNotices',
        'attachments' => 'documentsAttachments',
        'attachments_changed' => 'documentsAttachmentsChanged',
        'questions_answers' => 'documentsQuestionsAnswers',
    ];

    /**
     * @return array{status: DocumentManifestStatus, documents: list<array<string, mixed>>, source_sha256: string}
     */
    public function parse(string $html): array
    {
        $declaredAny = false;
        $documents = [];

        foreach (self::CATEGORIES as $key => $variable) {
            $literal = $this->declaredLiteral($html, $variable);

            if ($literal === null) {
                continue;
            }

            $declaredAny = true;

            $nodes = json_decode($literal, true);

            if (! is_array($nodes)) {
                continue;
            }

            $documents = array_merge($documents, $this->walk($nodes, $key, ''));
        }

        return [
            'status' => $declaredAny ? DocumentManifestStatus::Available : DocumentManifestStatus::NoLongerPublic,
            'documents' => $documents,
            'source_sha256' => hash('sha256', $html),
        ];
    }

    /**
     * Returns the raw JSON literal assigned to a `var documentsX = ...;`
     * declaration, or null when the page never declares it at all -- the
     * structural signal that the tender is no longer public.
     *
     * The array is delimited by scanning bracket depth while respecting
     * JSON string quoting, rather than a non-greedy regex: a `];` inside a
     * document's own filename would otherwise truncate a whole category
     * silently.
     */
    private function declaredLiteral(string $html, string $variable): ?string
    {
        if (preg_match('/var\s+'.preg_quote($variable, '/').'\s*=\s*/', $html, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $offset = $matches[0][1] + strlen($matches[0][0]);

        if (str_starts_with(substr($html, $offset, 4), 'null')) {
            return 'null';
        }

        if (($html[$offset] ?? '') !== '[') {
            return null;
        }

        $depth = 0;
        $inString = false;
        $escaped = false;

        for ($i = $offset, $length = strlen($html); $i < $length; $i++) {
            $character = $html[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($character === '\\') {
                    $escaped = true;
                } elseif ($character === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($character === '"') {
                $inString = true;
            } elseif ($character === '[') {
                $depth++;
            } elseif ($character === ']') {
                $depth--;

                if ($depth === 0) {
                    return substr($html, $offset, $i - $offset + 1);
                }
            }
        }

        return null;
    }

    /**
     * Walks the folder/file tree, carrying each file's folder path down.
     *
     * @param  array<int, mixed>  $nodes
     * @return list<array<string, mixed>>
     */
    private function walk(array $nodes, string $category, string $path): array
    {
        $documents = [];

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $cell = $node['data'][0] ?? null;
            $value = is_array($cell) ? (string) ($cell['value'] ?? '') : (is_string($cell) ? $cell : '');
            $label = $this->label($value);

            if (($cell['icon'] ?? null) === 'file') {
                $url = $this->href($value);

                if ($label !== '' && $url !== null) {
                    $documents[] = [
                        'category' => $category,
                        'folder_path' => $path,
                        'name' => $label,
                        'url' => $url,
                    ];
                }
            }

            if (isset($node['rows']) && is_array($node['rows'])) {
                $childPath = $path === '' ? $label : $path.'/'.$label;
                $documents = array_merge($documents, $this->walk($node['rows'], $category, $childPath));
            }
        }

        return $documents;
    }

    /**
     * The label appears as an HTML comment, as anchor text, or both,
     * depending on the category. Stripping comments and tags yields it
     * uniformly in every observed case.
     */
    private function label(string $value): string
    {
        $stripped = preg_replace('/<!--.*?-->/s', '', $value) ?? $value;

        return trim(html_entity_decode(strip_tags($stripped), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function href(string $value): ?string
    {
        if (preg_match('/href="([^"]+)"/', $value, $matches) !== 1) {
            return null;
        }

        $url = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return $url === '' ? null : $url;
    }
}

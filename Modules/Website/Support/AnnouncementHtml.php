<?php

declare(strict_types=1);

namespace Modules\Website\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * CLA-790 S1 — allow-list for the rich text of an announcement message.
 * Allowed: p, br, strong, em, b, i, ul, ol, li, a[href]. Common wrappers
 * keep their text but lose the tag; script/style are dropped with content.
 */
final class AnnouncementHtml
{
    private const BLOCKED = [
        'div', 'span', 'u', 's', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'code', 'pre',
    ];

    public static function sanitize(string $html): string
    {
        return self::sanitizer()->sanitizeFor('body', $html);
    }

    private static function sanitizer(): HtmlSanitizer
    {
        static $sanitizer = null;

        if ($sanitizer === null) {
            $config = (new HtmlSanitizerConfig)
                ->allowElement('p')
                ->allowElement('br')
                ->allowElement('strong')
                ->allowElement('em')
                ->allowElement('b')
                ->allowElement('i')
                ->allowElement('ul')
                ->allowElement('ol')
                ->allowElement('li')
                ->allowElement('a', ['href'])
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->allowRelativeLinks(true);

            foreach (self::BLOCKED as $element) {
                $config = $config->blockElement($element);
            }

            $sanitizer = new HtmlSanitizer($config);
        }

        return $sanitizer;
    }
}

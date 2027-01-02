<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

use Illuminate\Support\Str;

/**
 * Address text as comparable words: the normaliser ComplexSportsSignalClassifier used privately (CLA-911),
 * shared with the duplicate candidates of ComplexDuplicateService (CLA-938).
 */
final class AddressText
{
    private function __construct() {}

    /** Lower-case ASCII words separated by single spaces. */
    public static function normalize(string $text): string
    {
        $ascii = Str::lower(Str::ascii($text));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $ascii));
    }
}

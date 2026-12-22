<?php

namespace Modules\Magazijn\Services;

final class Barcode
{
    /** Quita espacios y caracteres de control que añaden algunos lectores. */
    public static function normalize(string $raw): string
    {
        return (string) preg_replace('/[\s\x00-\x1F\x7F]+/', '', $raw);
    }

    /**
     * Un mismo artículo puede leerse como UPC-A (12 dígitos) o EAN-13 (con 0 delante).
     *
     * @return list<string>
     */
    public static function candidates(string $raw): array
    {
        $code = self::normalize($raw);
        $candidates = [$code];

        if (preg_match('/^\d{12}$/', $code)) {
            $candidates[] = '0'.$code;
        } elseif (preg_match('/^0\d{12}$/', $code)) {
            $candidates[] = substr($code, 1);
        }

        return $candidates;
    }
}

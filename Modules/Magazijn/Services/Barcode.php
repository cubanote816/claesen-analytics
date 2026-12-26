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
     * MAG-15 S5: EAN-8, UPC-A (12) or EAN-13 with a correct check digit. Only digits, no spaces (normalize first).
     */
    public static function isValid(string $code): bool
    {
        if (! preg_match('/^(\d{8}|\d{12}|\d{13})$/', $code)) {
            return false;
        }

        $digits = array_map('intval', str_split($code));
        $check = array_pop($digits);
        $sum = 0;
        // From the digit next to the check digit, weights alternate 3, 1, 3, 1 ... (same for EAN-8, UPC-A and EAN-13)
        foreach (array_reverse($digits) as $i => $digit) {
            $sum += $digit * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === $check;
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

<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

class StructureHeightSync
{
    public const MIN_HEIGHT_CM = 300;

    public const MAX_HEIGHT_CM = 8000;

    public const MIN_LEGACY_METRES = 1;

    public const MAX_LEGACY_METRES = 60;

    /** Most decimals a height in metres may have (1 cm resolution). */
    public const METRES_DECIMALS = 2;

    public const METRES_ERROR_INVALID = 'invalid';

    public const METRES_ERROR_DECIMALS = 'decimals';

    public const METRES_ERROR_RANGE = 'range';

    /**
     * Centimetres (what the database and the API keep) to metres: 1850 → 18.5.
     */
    public static function cmToMetres(?int $cm): ?float
    {
        return $cm === null ? null : $cm / 100;
    }

    /**
     * Metres (what the backoffice shows and asks for) to centimetres: «18,5» / «18.5» / 18.5 → 1850.
     * Returns null for an empty value and for one that is not a plain number of metres with at most
     * METRES_DECIMALS decimals; use metresError() to tell the user why.
     */
    public static function metresToCm(float|int|string|null $metres): ?int
    {
        $parts = self::splitMetres($metres);

        if ($parts === null || strlen($parts[1]) > self::METRES_DECIMALS || strlen(ltrim($parts[0], '0')) > 4) {
            return null;
        }

        return (int) $parts[0] * 100 + (int) str_pad($parts[1], self::METRES_DECIMALS, '0');
    }

    /**
     * Why a typed height in metres is not acceptable (one of the METRES_ERROR_* constants), or null when it
     * is empty or valid. The limits are MIN_HEIGHT_CM / MAX_HEIGHT_CM expressed in metres.
     */
    public static function metresError(mixed $metres): ?string
    {
        if ($metres === null || (is_string($metres) && trim($metres) === '')) {
            return null;
        }

        $parts = is_scalar($metres) && ! is_bool($metres) ? self::splitMetres($metres) : null;

        if ($parts === null) {
            return self::METRES_ERROR_INVALID;
        }

        if (strlen($parts[1]) > self::METRES_DECIMALS) {
            return self::METRES_ERROR_DECIMALS;
        }

        $cm = self::metresToCm($metres);

        return $cm === null || $cm < self::MIN_HEIGHT_CM || $cm > self::MAX_HEIGHT_CM ? self::METRES_ERROR_RANGE : null;
    }

    /**
     * A stored height as text in metres for the current locale, without unit: 1850 → «18,5» (nl/fr/de) or «18.5» (en).
     */
    public static function formatMetresNumber(?int $cm, ?string $locale = null): ?string
    {
        if ($cm === null) {
            return null;
        }

        $number = rtrim(rtrim(number_format($cm / 100, self::METRES_DECIMALS, '.', ''), '0'), '.');

        return ($locale ?? app()->getLocale()) === 'en' ? $number : str_replace('.', ',', $number);
    }

    /**
     * A stored height to display: 1850 → «18,5 m» (nl/fr/de) or «18.5 m» (en).
     */
    public static function formatMetres(?int $cm, ?string $locale = null): ?string
    {
        $number = self::formatMetresNumber($cm, $locale);

        return $number === null ? null : $number.' m';
    }

    /**
     * Turns the form's height in metres (`height_m`) into `height_cm`, so the payload is the one the API uses.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function applyMetresToPayload(array $data): array
    {
        if (! array_key_exists('height_m', $data)) {
            return $data;
        }

        $metres = $data['height_m'];
        unset($data['height_m']);

        $data['height_cm'] = is_scalar($metres) && ! is_bool($metres) ? self::metresToCm($metres) : null;

        return $data;
    }

    /**
     * @return array{0: string, 1: string}|null whole metres and decimals digits, or null when not a plain number
     */
    private static function splitMetres(float|int|string|null $metres): ?array
    {
        if ($metres === null || $metres === '') {
            return null;
        }

        if (! preg_match('/^(\d+)(?:[.,](\d+))?$/', trim((string) $metres), $matches)) {
            return null;
        }

        return [$matches[1], $matches[2] ?? ''];
    }

    /**
     * @return array{height: ?int, height_cm: ?int}
     */
    public static function fromHeightCm(?int $heightCm): array
    {
        if ($heightCm === null) {
            return ['height' => null, 'height_cm' => null];
        }

        return [
            'height' => (int) round($heightCm / 100),
            'height_cm' => $heightCm,
        ];
    }

    /**
     * Legacy height (Sport metres 1..60, or legacy backoffice cm 300..8000).
     *
     * @return array{height: ?int, height_cm: ?int}
     */
    public static function fromLegacyHeight(?int $height): array
    {
        if ($height === null) {
            return ['height' => null, 'height_cm' => null];
        }

        if ($height >= self::MIN_LEGACY_METRES && $height <= self::MAX_LEGACY_METRES) {
            return [
                'height' => $height,
                'height_cm' => $height * 100,
            ];
        }

        if ($height >= self::MIN_HEIGHT_CM && $height <= self::MAX_HEIGHT_CM) {
            return [
                'height' => (int) round($height / 100),
                'height_cm' => $height,
            ];
        }

        return [
            'height' => $height,
            'height_cm' => null,
        ];
    }

    /**
     * Synchronizes height and height_cm on an incoming API/Filament payload.
     * When both keys are present, height_cm is the official source of truth (D2).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function applyToPayload(array $data): array
    {
        $hasHeightCm = array_key_exists('height_cm', $data);
        $hasHeight = array_key_exists('height', $data);

        if ($hasHeightCm) {
            $synced = self::fromHeightCm($data['height_cm'] === null ? null : (int) $data['height_cm']);
            $data['height'] = $synced['height'];
            $data['height_cm'] = $synced['height_cm'];

            return $data;
        }

        if ($hasHeight) {
            $synced = self::fromLegacyHeight($data['height'] === null ? null : (int) $data['height']);
            $data['height'] = $synced['height'];
            $data['height_cm'] = $synced['height_cm'];
        }

        return $data;
    }
}

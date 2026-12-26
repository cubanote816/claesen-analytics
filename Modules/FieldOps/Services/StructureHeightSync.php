<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

class StructureHeightSync
{
    public const MIN_HEIGHT_CM = 300;

    public const MAX_HEIGHT_CM = 8000;

    public const MIN_LEGACY_METRES = 1;

    public const MAX_LEGACY_METRES = 60;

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

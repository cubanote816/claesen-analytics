<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

/**
 * CLA-753 — who Claesen is in the public procurement data: its Belgian
 * company number (KBO/BCE). A company fact, not configuration.
 *
 * BOSA writes the same number many ways ("0413.993.228", "BE 0413993228",
 * "0413993228"), so matching compares digits only, ignoring leading zeros.
 */
final class ClaesenIdentity
{
    public const KBO = '0413993228';

    public static function digits(?string $identifier): string
    {
        return preg_replace('/\D/', '', (string) $identifier) ?? '';
    }

    public static function matches(?string $identifier): bool
    {
        $digits = ltrim(self::digits($identifier), '0');

        return $digits !== '' && $digits === ltrim(self::KBO, '0');
    }
}

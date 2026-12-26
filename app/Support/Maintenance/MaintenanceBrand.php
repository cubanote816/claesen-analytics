<?php

declare(strict_types=1);

namespace App\Support\Maintenance;

use Illuminate\Http\Request;

/**
 * CLA-868: which brand the 503 maintenance page wears.
 *
 * Maintenance can happen mid-migration, so this reads only the request and config: no
 * database, no session, no authenticated user. A request belongs to Electro Bertels when its
 * path is under /bertels, or when it is a Livewire request whose Referer is a /bertels page.
 */
final class MaintenanceBrand
{
    /**
     * @return array{key: string, logo: string, logo_alt: string, logo_height: int, accent_hue: float|int|null}
     */
    public static function for(Request $request): array
    {
        $key = self::isBertels($request) ? 'electro-bertels' : 'claesen-verlichting';

        return ['key' => $key] + (array) config("organizations.login_brand.{$key}");
    }

    public static function isBertels(Request $request): bool
    {
        if (self::underBertels($request->path())) {
            return true;
        }

        $referer = (string) $request->headers->get('referer', '');
        $refererPath = $referer === '' ? null : parse_url($referer, PHP_URL_PATH);

        return is_string($refererPath) && self::underBertels($refererPath);
    }

    private static function underBertels(string $path): bool
    {
        $path = trim($path, '/');

        return $path === 'bertels' || str_starts_with($path, 'bertels/');
    }
}

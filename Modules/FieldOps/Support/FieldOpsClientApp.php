<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

use Illuminate\Http\Request;

/**
 * CLA-813 (LightAtlas B1c): remembers, server-side, that the current session
 * was opened by the field app's login (POST /api/v1/auth/login/sport).
 *
 * The field app authenticates with a session cookie, not a Bearer token, so
 * the token type alone cannot tell it apart from the backoffice. The marker
 * lives only in the server session (never in a header or the request body),
 * is bound to the user that logged in, and is removed on logout and on any
 * other login through AuthController.
 */
final class FieldOpsClientApp
{
    public const SESSION_KEY = 'fieldops.client_app';

    public const SOURCE_SPORT = 'sport';

    public static function markFieldLogin(Request $request, int|string $userId): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, [
                'source' => self::SOURCE_SPORT,
                'user_id' => $userId,
            ]);
        }
    }

    public static function forget(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
    }

    /**
     * True only when the session carries the field-login marker for the user
     * that is authenticated on this request.
     */
    public static function isFieldSession(Request $request): bool
    {
        $user = $request->user();

        if ($user === null || ! $request->hasSession()) {
            return false;
        }

        $marker = $request->session()->get(self::SESSION_KEY);

        return is_array($marker)
            && ($marker['source'] ?? null) === self::SOURCE_SPORT
            && isset($marker['user_id'])
            && (string) $marker['user_id'] === (string) $user->getAuthIdentifier();
    }
}

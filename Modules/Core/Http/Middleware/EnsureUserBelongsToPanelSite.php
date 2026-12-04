<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Modules\Core\Models\Site;
use Symfony\Component\HttpFoundation\Response;

/**
 * CLA-598 (ADR D1/D5): a panel manages one site; only that site's organization
 * (or super_admin, via the audited panel switch) may work inside it. Gated by
 * the same flag as every other enforcement layer (D4) — with it off nothing
 * changes, because users without a backfilled organization_id would otherwise
 * be locked out.
 */
class EnsureUserBelongsToPanelSite
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('organizations.enforce')) {
            return $next($request);
        }

        abort_unless(self::allows(Filament::auth()->user(), Site::forPanel()), 403);

        return $next($request);
    }

    /**
     * The membership rule alone, for callers that are not a request (CLA-785 docs retrieval): true
     * unless the flag is on, there is a user and a site, and the user is not super_admin and
     * belongs to another organization. A null user or site passes, as in handle().
     */
    public static function allows(?object $user, ?Site $site): bool
    {
        if (! config('organizations.enforce') || $user === null || $site === null || $user->hasRole('super_admin')) {
            return true;
        }

        return $user->organization_id === $site->organization_id;
    }
}

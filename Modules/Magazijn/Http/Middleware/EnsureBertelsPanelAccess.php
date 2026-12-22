<?php

namespace Modules\Magazijn\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Magazijn\Support\MagazijnAccess;
use Symfony\Component\HttpFoundation\Response;

/**
 * KNX-77 — the warehouse API is for the people who may enter the `bertels` panel.
 *
 * `auth:sanctum` only says "somebody signed in", and `organization:electro-bertels` lets
 * users without an organization through while `organizations.enforce` is off. The panel
 * rule (`User::canAccessPanel`) is the one place that already decides who belongs to
 * Electro Bertels. KNX-78: the rule itself lives in MagazijnAccess, shared with the Filament screens.
 */
class EnsureBertelsPanelAccess
{
    public const PANEL = MagazijnAccess::PANEL;

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(MagazijnAccess::allows($request->user()), 403);

        return $next($request);
    }
}

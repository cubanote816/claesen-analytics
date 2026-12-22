<?php

namespace Modules\Magazijn\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * KNX-77 — the warehouse API is for the people who may enter the `bertels` panel.
 *
 * `auth:sanctum` only says "somebody signed in", and `organization:electro-bertels` lets
 * users without an organization through while `organizations.enforce` is off. The panel
 * rule (`User::canAccessPanel`) is the one place that already decides who belongs to
 * Electro Bertels: active, and either super_admin or a member of the panel's site
 * organization. Reusing it keeps the API and the future Filament screen (KNX-78) aligned.
 */
class EnsureBertelsPanelAccess
{
    public const PANEL = 'bertels';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless(
            $user !== null
                && method_exists($user, 'canAccessPanel')
                && $user->canAccessPanel(Filament::getPanel(self::PANEL)),
            403,
        );

        return $next($request);
    }
}

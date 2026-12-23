<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * KNX-84 S5: a user whose only role is `warehouse_worker` uses the Magazijn app and API, never
 * this backoffice panel (nor its Magazijn screens). Same answer EnsurePanelAccess gives a user
 * without panel access: the no-access page, or a 403 JSON for Livewire/API calls; logout stays
 * reachable. It is a panel middleware (and persistent) rather than User::canAccessPanel() because
 * the Magazijn app sign-in and MagazijnAccess rely on that method to admit Electro Bertels users.
 */
class RefuseWarehouseWorkerOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->route()?->named('filament.*.auth.logout')) {
            return $next($request);
        }

        $user = Filament::auth()->user();

        if ($user !== null && method_exists($user, 'isWarehouseWorkerOnly') && $user->isWarehouseWorkerOnly()) {
            if ($request->expectsJson() || $request->header('X-Livewire') !== null) {
                return response()->json(['message' => 'Your account does not have access to this system.'], 403);
            }

            return redirect()->route('auth.no-access');
        }

        return $next($request);
    }
}

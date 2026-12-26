<?php

namespace Modules\Magazijn\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MAG-12: the public guest routes live in the session cookie. A request that does not come from the
 * app's stateful origin (Sanctum) has no session: say so instead of failing with a 500.
 */
class RequireSession
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return response()->json(['error' => 'session_required'], 419);
        }

        return $next($request);
    }
}

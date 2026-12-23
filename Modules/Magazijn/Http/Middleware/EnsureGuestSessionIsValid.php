<?php

namespace Modules\Magazijn\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Magazijn\Services\GuestMode;
use Symfony\Component\HttpFoundation\Response;

/**
 * MAG-12 S3: on every request of the guest account, the switch must be on and the chosen CAFCA user
 * still eligible (active, unique usable login). Otherwise the guest session ends: 403 `guest_disabled`.
 * Normal users pass untouched.
 */
class EnsureGuestSessionIsValid
{
    public function __construct(private readonly GuestMode $guest) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($this->guest->isGuestAccount($user) && ! ($user->is_active && GuestMode::available() && $this->guest->current() !== null)) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json(['error' => 'guest_disabled'], 403);
        }

        return $next($request);
    }
}

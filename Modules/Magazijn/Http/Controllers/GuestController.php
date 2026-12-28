<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Core\Services\AccessAnalyticsService;
use Modules\Magazijn\Services\GuestMode;

/** MAG-12 S4: the public part of guest mode (session cookie, no sign-in). */
class GuestController extends Controller
{
    public function __construct(private readonly GuestMode $guest) {}

    public function status(): JsonResponse
    {
        return response()->json(['available' => GuestMode::available()]);
    }

    public function users(): JsonResponse
    {
        if ($refused = $this->refuseWhenOff()) {
            return $refused;
        }

        return response()->json(['data' => $this->guest->eligibleUsers()->map(fn ($user) => $this->guest->present($user))->all()]);
    }

    /** 403 guest_disabled (switch off), 422 the CAFCA user is unknown, inactive or has no usable unique login. */
    public function login(Request $request): JsonResponse
    {
        if ($refused = $this->refuseWhenOff()) {
            return $refused;
        }

        $data = $request->validate(['cafca_user_id' => ['required', 'integer']]);
        $cafcaUser = $this->guest->find((int) $data['cafca_user_id']);
        if ($cafcaUser === null) {
            throw ValidationException::withMessages(['cafca_user_id' => __('magazijn.guest.not_eligible')]);
        }

        $account = $this->guest->account();
        if (! $account->is_active) {
            return $this->disabled();
        }

        Auth::guard('web')->login($account);
        $request->session()->regenerate();
        $this->guest->choose($request, $cafcaUser);

        // CLA-888: guest sign-ins show up in the login analytics as the Magazijn app.
        // Analytics must never block a login.
        try {
            app(AccessAnalyticsService::class)->recordLogin($account, 'magazijn', 'session_cookie', $request, ['guest' => true]);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(MeController::payload($account));
    }

    /** Ends a guest session; the session of a normal user is left alone. */
    public function logout(Request $request): Response
    {
        if ($this->guest->isGuestAccount(Auth::guard('web')->user())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    private function refuseWhenOff(): ?JsonResponse
    {
        return GuestMode::available() ? null : $this->disabled();
    }

    private function disabled(): JsonResponse
    {
        return response()->json(['error' => 'guest_disabled'], 403);
    }
}

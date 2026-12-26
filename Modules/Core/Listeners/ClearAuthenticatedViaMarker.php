<?php

declare(strict_types=1);

namespace Modules\Core\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Modules\Core\Support\AuthenticatedVia;
use Modules\FieldOps\Support\FieldOpsClientApp;

/**
 * Any sign-in or logout drops the "signed in with Microsoft" marker and the
 * FieldOps Sport marker (CLA-813 B1c, `fieldops.client_app`), so a stale marker
 * can never carry over to a different sign-in (Filament panel login, Microsoft
 * callback, AuthController session logins) or survive a logout. The token
 * login() in AuthController fires no Login event, so it still calls
 * FieldOpsClientApp::forget() explicitly. SessionGuard::login()
 * dispatches Login synchronously, before MicrosoftAuthController re-marks the
 * session, so the callback's own Login event cannot wipe the marker it sets
 * afterwards; likewise loginSport() marks the session only after
 * attemptSessionLogin() (and its Login event) has returned.
 */
final class ClearAuthenticatedViaMarker
{
    public function handle(Login|Logout $event): void
    {
        $request = request();

        if ($request->hasSession()) {
            AuthenticatedVia::clear($request->session());
            FieldOpsClientApp::forget($request);
        }
    }
}

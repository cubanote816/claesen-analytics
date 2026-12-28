<?php

declare(strict_types=1);

namespace Modules\Core\Listeners;

use Filament\Facades\Filament;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Login;
use Modules\Core\Models\User;
use Modules\Core\Services\AccessAnalyticsService;
use Throwable;

/**
 * CLA-888: a password sign-in on a Filament panel (Admin or Bertels, with or without the
 * multi-factor step) is recorded as a `backoffice` login, so the Users section no longer shows
 * "Unknown" for people who never use Microsoft.
 *
 * A panel password login is the one place where a credential attempt (Attempting) and the Login
 * event share a request that runs inside a panel: Filament's Login page re-attempts the
 * credentials right before it signs the user in, also after the multi-factor code. Everything
 * else fires Login without that attempt and is left alone: the Microsoft callback records its
 * own login (it also runs outside any panel), the API and Safety/Magazijn/KNX controllers record
 * theirs, and a "remember me" cookie restoring a session is not a new sign-in.
 */
final class RecordPanelPasswordLogin
{
    private const ATTRIBUTE = 'core.panel_password_attempt';

    public function __construct(private readonly AccessAnalyticsService $analytics) {}

    /** Remembers, for this request only, that a credential attempt was made against a panel guard. */
    public function attempting(Attempting $event): void
    {
        $panel = Filament::getCurrentPanel();

        if ($panel === null || $event->guard !== $panel->getAuthGuard()) {
            return;
        }

        request()->attributes->set(self::ATTRIBUTE, $panel->getId());
    }

    public function handle(Login $event): void
    {
        $request = request();
        $panelId = $request->attributes->get(self::ATTRIBUTE);

        // Consumed: a second Login in the same request must not be recorded again.
        $request->attributes->remove(self::ATTRIBUTE);

        if (! is_string($panelId) || ! $event->user instanceof User) {
            return;
        }

        // Analytics must never block a login.
        try {
            $this->analytics->recordLogin($event->user, 'backoffice', 'session_cookie', $request, ['panel' => $panelId]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}

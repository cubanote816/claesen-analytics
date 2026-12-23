<?php

namespace Modules\Magazijn\Support;

use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Models\Site;
use Modules\Magazijn\Services\GuestMode;

/**
 * KNX-77 S4 / KNX-78 S2 — who may use the warehouse: the API middleware and the Filament
 * screens of the `bertels` panel ask this one rule.
 *
 * An active super_admin, whatever their organization (KNX-81), or an active user who may enter
 * the panel AND belongs to the panel site's organization (Electro Bertels). Any other Claesen
 * user stays out. The API does not add `organization:` middleware: this rule is the boundary.
 */
final class MagazijnAccess
{
    public const PANEL = 'bertels';

    /** KNX-85: the permission to write a stock count to CAFCA. */
    public const WRITE_CAFCA = 'magazijn.write_cafca';

    public static function allows(?Authenticatable $user = null): bool
    {
        $user ??= auth()->user();

        if ($user === null || ! method_exists($user, 'canAccessPanel') || ! $user->is_active) {
            return false;
        }

        // KNX-81: "un super_admin debe entrar" — whatever their organization (Claesen included).
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if (! $user->canAccessPanel(Filament::getPanel(self::PANEL))) {
            return false;
        }

        $siteOrganizationId = Site::forPanel(self::PANEL)?->organization_id;
        if ($siteOrganizationId === null) {
            return false;
        }

        return $user->organization_id !== null && (int) $user->organization_id === (int) $siteOrganizationId;
    }

    /**
     * KNX-85 S6.2: warehouse access AND the permission to write to CAFCA. A super_admin passes
     * explicitly (the Gate bypass would not cover a plain ability string when the organization
     * rules are enforced). The kill switch is a separate question: CafcaWriteBack::mayWrite.
     */
    public static function mayWriteCafca(?Authenticatable $user = null): bool
    {
        $user ??= auth()->user();

        if (! self::allows($user)) {
            return false;
        }

        // MAG-12 S2 ("Al instante"): the guest account writes while guest mode is on; whose login signs is CafcaSignature's call
        if (app(GuestMode::class)->isGuestAccount($user)) {
            return GuestMode::available();
        }

        return $user->hasRole('super_admin') || $user->can(self::WRITE_CAFCA);
    }
}

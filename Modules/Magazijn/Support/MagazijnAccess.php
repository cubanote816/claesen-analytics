<?php

namespace Modules\Magazijn\Support;

use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Models\Site;

/**
 * KNX-77 S4 / KNX-78 S2 — who may use the warehouse: the API middleware and the Filament
 * screens of the `bertels` panel ask this one rule.
 *
 * An active user who may enter the panel AND either belongs to the panel site's organization
 * or has no organization and is super_admin. A Claesen super_admin may enter the panel, but
 * not the warehouse.
 */
final class MagazijnAccess
{
    public const PANEL = 'bertels';

    public static function allows(?Authenticatable $user = null): bool
    {
        $user ??= auth()->user();

        if ($user === null || ! method_exists($user, 'canAccessPanel') || ! $user->is_active) {
            return false;
        }

        if (! $user->canAccessPanel(Filament::getPanel(self::PANEL))) {
            return false;
        }

        $siteOrganizationId = Site::forPanel(self::PANEL)?->organization_id;
        if ($siteOrganizationId === null) {
            return false;
        }

        if ($user->organization_id === null) {
            return $user->hasRole('super_admin');
        }

        return (int) $user->organization_id === (int) $siteOrganizationId;
    }
}

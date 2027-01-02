<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Navigation;

use Filament\Navigation\NavigationItem;
use Modules\FieldOps\Filament\Resources\Catalogs\TerrainTypeResource;

/**
 * CLA-935 (022 part B): the single «Catalogs» entry of the Field Operations group (Claesen admin panel).
 *
 * The nine catalog resources point at it with `$navigationParentItem = CatalogsNavigation::KEY`;
 * Filament matches a child's parent by the parent's key, so a fixed key keeps the match independent
 * of the visitor's locale. Same pattern as the Intelligence Hub's AiManagementNavigation, with one
 * difference: this parent has a URL (the first catalog), so Filament shows the nine children only
 * while the visitor is inside a catalog (`isActiveWhen`). The catalogs are super-admin only, and
 * NavigationManager keeps any parent that has a URL, so `visible()` is what hides it from admins.
 * The `/catalogs/...` URLs, route names and each resource's canAccess() are unchanged.
 */
final class CatalogsNavigation
{
    public const KEY = 'fieldops-catalogs';

    public static function item(): NavigationItem
    {
        return NavigationItem::make(fn (): string => __('fieldops::resource.catalogs.navigation'))
            ->key(self::KEY)
            // A parent with children must have an icon, or Filament throws at render time.
            ->icon('heroicon-o-rectangle-stack')
            ->group(fn (): string => __('navigation.groups.field_operations'))
            ->sort(6)
            ->url(fn (): string => TerrainTypeResource::getUrl())
            ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.catalogs.*'))
            ->visible(fn (): bool => auth()->user()?->hasRole('super_admin') ?? false);
    }
}

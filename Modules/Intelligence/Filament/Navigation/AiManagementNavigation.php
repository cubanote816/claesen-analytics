<?php

declare(strict_types=1);

namespace Modules\Intelligence\Filament\Navigation;

use Filament\Navigation\NavigationItem;

/**
 * CLA-810: the "AI Management" parent of the Intelligence Hub group (Claesen admin panel).
 *
 * AiProvidersPage and AiUsageCostsPage point at it with `$navigationParentItem = self::KEY`.
 * Filament's NavigationManager matches a child's parent by the parent's key (or label), so a fixed
 * key keeps the match independent of the visitor's locale. The parent has no URL: the sidebar always
 * shows its pages, and drops the parent when the user can see none of them.
 */
final class AiManagementNavigation
{
    public const KEY = 'ai-management';

    public static function item(): NavigationItem
    {
        return NavigationItem::make(fn (): string => __('navigation.ai_management'))
            ->key(self::KEY)
            // A parent with children must have an icon, or Filament throws at render time.
            ->icon('heroicon-o-sparkles')
            ->group(fn (): string => __('navigation.groups.intelligence_hub'))
            ->sort(95);
    }
}

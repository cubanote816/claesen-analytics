<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Pages;

use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Modules\Opportunities\Support\BelgianMarketSnapshot;

/**
 * CLA-753 — the read-only management page "Belgische markt": what the system
 * sees in Belgian public procurement, from the database only
 * (BelgianMarketSnapshot). Same access and BETA marking as the other
 * Opportunities screens.
 */
class BelgianMarketPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $slug = 'belgian-market';

    protected string $view = 'opportunities::filament.pages.belgian-market';

    public int $year;

    /** @var array<string, mixed> */
    public array $snapshot = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.growth_acquisition');
    }

    public static function getNavigationLabel(): string
    {
        return __('opportunities::belgian_market.navigation_label');
    }

    public static function getNavigationBadge(): ?string
    {
        return 'BETA';
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return __('opportunities::resource.beta_tooltip');
    }

    public function getTitle(): string
    {
        return __('opportunities::belgian_market.title');
    }

    public function getSubheading(): ?string
    {
        return __('opportunities::belgian_market.subtitle');
    }

    public function mount(): void
    {
        $now = CarbonImmutable::now();
        $this->year = (int) $now->year;
        $this->snapshot = app(BelgianMarketSnapshot::class)->build($now, $this->year);
    }
}

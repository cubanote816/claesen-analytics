<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Website\Pages;

use App\Filament\Clusters\Website\Pages\Concerns\BuildsContentPage;
use App\Filament\Clusters\Website\WebsiteCluster;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;

/**
 * CLA-798 T7b: editor of the sector-publiek page copy (see HomeContentPage).
 */
class SectorPubliekContentPage extends Page implements HasForms
{
    use BuildsContentPage;

    protected static ?string $cluster = WebsiteCluster::class;

    protected string $view = 'website::filament.pages.site-settings';

    protected static ?string $slug = 'content-sector-publiek';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    public static function contentPage(): string
    {
        return 'sector-publiek';
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Website\Pages;

use App\Filament\Clusters\Website\Pages\Concerns\BuildsContentPage;
use App\Filament\Clusters\Website\WebsiteCluster;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;

/**
 * CLA-798 T7a: editor of the over-ons page copy (see HomeContentPage).
 */
class AboutContentPage extends Page implements HasForms
{
    use BuildsContentPage;

    protected static ?string $cluster = WebsiteCluster::class;

    protected string $view = 'website::filament.pages.site-settings';

    protected static ?string $slug = 'content-over-ons';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    public static function contentPage(): string
    {
        return 'over-ons';
    }
}

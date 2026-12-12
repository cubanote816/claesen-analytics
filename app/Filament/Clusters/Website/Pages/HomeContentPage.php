<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Website\Pages;

use App\Filament\Clusters\Website\Pages\Concerns\BuildsContentPage;
use App\Filament\Clusters\Website\WebsiteCluster;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;

/**
 * CLA-798 T3: editor of the home page copy. A page per `ContentSchema` page is one tiny class
 * like this one (trait, not an abstract base: Filament auto-discovers every class in this
 * directory, see BuildsSiteSettingsSection).
 */
class HomeContentPage extends Page implements HasForms
{
    use BuildsContentPage;

    protected static ?string $cluster = WebsiteCluster::class;

    protected string $view = 'website::filament.pages.site-settings';

    protected static ?string $slug = 'content-home';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    public static function contentPage(): string
    {
        return 'home';
    }
}

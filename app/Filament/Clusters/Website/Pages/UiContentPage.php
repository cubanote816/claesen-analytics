<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Website\Pages;

use App\Filament\Clusters\Website\Pages\Concerns\BuildsContentPage;
use App\Filament\Clusters\Website\WebsiteCluster;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;

/**
 * CLA-798 T8: editor of the site chrome (menu, footer, forms, labels), one field per website key (see HomeContentPage).
 */
class UiContentPage extends Page implements HasForms
{
    use BuildsContentPage;

    protected static ?string $cluster = WebsiteCluster::class;

    protected string $view = 'website::filament.pages.site-settings';

    protected static ?string $slug = 'content-ui';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-language';

    public static function contentPage(): string
    {
        return 'ui';
    }
}

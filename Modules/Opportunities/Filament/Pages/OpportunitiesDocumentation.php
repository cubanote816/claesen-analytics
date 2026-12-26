<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Pages;

use App\Filament\Documentation\ModuleDocumentationPage;
use Modules\Opportunities\Filament\Resources\OpportunityResource;

/**
 * Opportunities guide (CLA-796). Content: Modules/Opportunities/docs/user-guide/{en,nl}.md.
 * Access follows the opportunities resource: super_admin and admin only, like every
 * Opportunities screen.
 */
class OpportunitiesDocumentation extends ModuleDocumentationPage
{
    protected static ?int $navigationSort = 9;

    public static function module(): string
    {
        return 'Opportunities';
    }

    public static function accessFollows(): string
    {
        return OpportunityResource::class;
    }
}

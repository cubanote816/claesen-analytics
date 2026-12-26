<?php

declare(strict_types=1);

namespace Modules\Intelligence\Filament\Pages;

use App\Filament\Documentation\ModuleDocumentationPage;

/**
 * Intelligence and billing control guide (CLA-722). Content: Modules/Intelligence/docs/user-guide/{en,nl}.md.
 * Access follows the billing control page (user decision): super admins and admins.
 */
class IntelligenceDocumentation extends ModuleDocumentationPage
{
    protected static ?int $navigationSort = 5;

    public static function module(): string
    {
        return 'Intelligence';
    }

    public static function accessFollows(): string
    {
        return MonthlyBillingControlPage::class;
    }
}

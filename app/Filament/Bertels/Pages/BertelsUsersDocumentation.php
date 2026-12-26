<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Pages;

use App\Filament\Bertels\Resources\Users\BertelsUserResource;
use App\Filament\Documentation\ModuleDocumentationPage;

/**
 * Electro Bertels users guide (CLA-735). Content: Modules/BertelsUsers/docs/user-guide/{en,nl}.md,
 * a documentation-only folder (no module.json) because the screens live in app/Filament/Bertels.
 * Registered by hand on the bertels panel only; access follows the users resource (super admins).
 */
class BertelsUsersDocumentation extends ModuleDocumentationPage
{
    protected static ?int $navigationSort = 4;

    public static function module(): string
    {
        return 'BertelsUsers';
    }

    public static function accessFollows(): string
    {
        return BertelsUserResource::class;
    }
}

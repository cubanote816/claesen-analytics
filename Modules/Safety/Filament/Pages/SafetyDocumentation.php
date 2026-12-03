<?php

declare(strict_types=1);

namespace Modules\Safety\Filament\Pages;

use App\Filament\Documentation\ModuleDocumentationPage;
use Modules\Safety\Filament\Resources\InspectionResource;

/**
 * Safety guide (CLA-721). Content: Modules/Safety/docs/user-guide/{en,nl}.md.
 * Access follows the inspections resource: every panel user except the technician role.
 */
class SafetyDocumentation extends ModuleDocumentationPage
{
    protected static ?int $navigationSort = 4;

    public static function module(): string
    {
        return 'Safety';
    }

    public static function accessFollows(): string
    {
        return InspectionResource::class;
    }
}

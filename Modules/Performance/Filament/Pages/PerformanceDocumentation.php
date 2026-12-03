<?php

declare(strict_types=1);

namespace Modules\Performance\Filament\Pages;

use App\Filament\Documentation\ModuleDocumentationPage;
use Modules\Performance\Filament\Resources\ProjectResource;

/**
 * Performance guide (CLA-724). Content: Modules/Performance/docs/user-guide/{en,nl}.md.
 * Access follows the projects resource: every panel user except the technician role.
 */
class PerformanceDocumentation extends ModuleDocumentationPage
{
    protected static ?int $navigationSort = 8;

    public static function module(): string
    {
        return 'Performance';
    }

    public static function accessFollows(): string
    {
        return ProjectResource::class;
    }
}

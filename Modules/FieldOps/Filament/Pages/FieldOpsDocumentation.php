<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Pages;

use App\Filament\Documentation\ModuleDocumentationPage;
use Modules\FieldOps\Filament\Resources\ComplexResource;

/**
 * FieldOps guide (CLA-723). Content: Modules/FieldOps/docs/user-guide/{en,nl}.md.
 * Readers: everyone who uses FieldOps — admins and super admins (the complexes screen) and
 * technicians (their "My work orders" screen).
 */
class FieldOpsDocumentation extends ModuleDocumentationPage
{
    protected static ?int $navigationSort = 6;

    public static function module(): string
    {
        return 'FieldOps';
    }

    public static function accessFollows(): string
    {
        return ComplexResource::class;
    }

    public static function canAccess(): bool
    {
        return ComplexResource::canAccess() || MyWorkOrders::canAccess();
    }
}

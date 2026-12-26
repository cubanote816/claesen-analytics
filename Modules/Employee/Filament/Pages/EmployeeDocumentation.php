<?php

declare(strict_types=1);

namespace Modules\Employee\Filament\Pages;

use App\Filament\Documentation\ModuleDocumentationPage;
use Modules\Employee\Filament\Resources\EmployeeResource;

/**
 * Employee guide (CLA-724). Content: Modules/Employee/docs/user-guide/{en,nl}.md. It also covers
 * the Cafca ERP data, whose pages are the Employees pages (filament root Modules/Cafca/Filament).
 * Access follows the employees resource: every panel user except the technician role.
 */
class EmployeeDocumentation extends ModuleDocumentationPage
{
    protected static ?int $navigationSort = 7;

    public static function module(): string
    {
        return 'Employee';
    }

    public static function accessFollows(): string
    {
        return EmployeeResource::class;
    }
}

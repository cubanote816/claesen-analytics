<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Pages;

use App\Filament\Bertels\Magazijn\Resources\StockResource;
use App\Filament\Documentation\ModuleDocumentationPage;

/**
 * KNX-78 S7: the warehouse guide. Content: Modules/Magazijn/docs/user-guide/{en,nl}.md.
 * Registered by hand on the bertels panel only; access follows the stock resource.
 */
class MagazijnDocumentation extends ModuleDocumentationPage
{
    protected static ?int $navigationSort = 5;

    public static function module(): string
    {
        return 'Magazijn';
    }

    public static function accessFollows(): string
    {
        return StockResource::class;
    }
}

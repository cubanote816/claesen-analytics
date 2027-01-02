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

    /**
     * «LightAtlas» is the module's public name (022 A1). module() stays 'FieldOps' on purpose:
     * it is the guide folder and the slug. Only the fallback shown when the guide has no
     * title or cannot be read changes.
     */
    private const FALLBACK_TITLE = 'LightAtlas';

    public static function getNavigationLabel(): string
    {
        $label = parent::getNavigationLabel();

        return $label === static::module() ? self::FALLBACK_TITLE : $label;
    }

    public function getTitle(): string
    {
        $title = parent::getTitle();

        return $title === static::module() ? self::FALLBACK_TITLE : $title;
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

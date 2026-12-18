<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\KnxStaff;

use App\Filament\Bertels\Resources\KnxStaff\Pages\CreateKnxStaff;
use App\Filament\Bertels\Resources\KnxStaff\Pages\EditKnxStaff;
use App\Filament\Bertels\Resources\KnxStaff\Pages\ListKnxStaff;
use App\Filament\Bertels\Resources\KnxStaff\Schemas\KnxStaffForm;
use App\Filament\Bertels\Resources\KnxStaff\Tables\KnxStaffTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Models\Site;
use Modules\Knx\Models\KnxEmployee;

/**
 * KNX-75: the KNX staff (knx_employees) of the Electro Bertels panel — super_admin only,
 * only over the Bertels organization.
 *
 * knx_employees has no global tenant scope, so this resource filters by organization_id
 * itself: every query and record lookup carries it (another organization's row is a 404).
 * Fail-closed like BertelsUserResource: with no Bertels site the section is unavailable.
 * There is deliberately no delete (S4): rows are deactivated through `active`, because
 * planning assignments cascade and audit FKs would be nulled. Visible whatever KNX_ENABLED
 * says, so staff can be prepared before the app is switched on (S8).
 */
class KnxStaffResource extends Resource
{
    protected static ?string $model = KnxEmployee::class;

    protected static ?string $slug = 'knx-staff';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $recordTitleAttribute = 'name';

    public static function organizationId(): ?int
    {
        return Site::forPanel('bertels')?->organization_id;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return $query->where($query->getModel()->qualifyColumn('organization_id'), static::organizationId() ?? 0);
    }

    public static function canAccess(): bool
    {
        return (auth()->user()?->hasRole('super_admin') ?? false) && static::organizationId() !== null;
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess()
            && $record->getAttribute('organization_id') === static::organizationId();
    }

    // S4: nobody deletes KNX staff; they are deactivated.
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.groups.user_management');
    }

    public static function getModelLabel(): string
    {
        return __('knx_staff.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('knx_staff.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return KnxStaffForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return KnxStaffTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKnxStaff::route('/'),
            'create' => CreateKnxStaff::route('/create'),
            'edit' => EditKnxStaff::route('/{record}/edit'),
        ];
    }
}

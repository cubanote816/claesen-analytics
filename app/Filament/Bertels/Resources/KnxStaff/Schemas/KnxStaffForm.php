<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\KnxStaff\Schemas;

use App\Filament\Bertels\Resources\KnxStaff\KnxStaffResource;
use App\Filament\Bertels\Resources\KnxStaff\KnxStaffRules;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\Core\Models\User;
use Modules\Knx\Models\KnxEmployee;

/**
 * KNX-75 S3: the fields. The rules that matter (organization, uniqueness, role/kind) are
 * enforced by KnxStaffRules on save; the form only offers sensible options and warnings.
 */
class KnxStaffForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')
                    ->label(__('knx_staff.fields.name'))
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (?string $state, ?string $old, Get $get, Set $set): void {
                        $current = trim((string) $get('initials'));

                        if ($current === '' || $current === KnxEmployee::initialsFromName((string) $old)) {
                            $set('initials', KnxEmployee::initialsFromName((string) $state));
                        }
                    }),
                TextInput::make('initials')
                    ->label(__('knx_staff.fields.initials'))
                    ->helperText(__('knx_staff.fields.initials_hint'))
                    // Shown as required, but an empty value is filled from the name on save (KnxStaffRules).
                    ->markAsRequired()
                    ->maxLength(8),
                Select::make('kind')
                    ->label(__('knx_staff.fields.kind'))
                    ->options([
                        KnxEmployee::KIND_OFFICE => __('knx_staff.kinds.office'),
                        KnxEmployee::KIND_FIELD => __('knx_staff.kinds.field'),
                    ])
                    ->required(),
                Select::make('knx_role')
                    ->label(__('knx_staff.fields.knx_role'))
                    ->options(collect(KnxEmployee::ROLES)->mapWithKeys(fn (string $role): array => [$role => __('knx_staff.roles.'.$role)])->all()),
                Toggle::make('active')
                    ->label(__('knx_staff.fields.active'))
                    ->helperText(__('knx_staff.fields.active_hint'))
                    ->default(true),
                Select::make('user_id')
                    ->label(__('knx_staff.fields.user'))
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search, ?Model $record): array => self::userQuery($record)
                        ->where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->limit(50)->get()->mapWithKeys(fn (User $user): array => [$user->id => self::userLabel($user)])->all())
                    ->getOptionLabelUsing(fn ($value): ?string => ($user = User::query()->find($value)) ? self::userLabel($user) : null)
                    ->helperText(fn (Get $get): string => KnxStaffRules::hasNoPassword(filled($get('user_id')) ? (int) $get('user_id') : null)
                        ? __('knx_staff.warnings.no_password')
                        : __('knx_staff.fields.user_hint')),
                Select::make('cafca_employee_id')
                    ->label(__('knx_staff.fields.cafca_employee'))
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search): array => BertelsMirrorEmployee::query()
                        ->where('name', 'like', "%{$search}%")->orderBy('name')->limit(50)->get()
                        ->mapWithKeys(fn (BertelsMirrorEmployee $employee): array => [$employee->id => self::cafcaLabel($employee)])->all())
                    ->getOptionLabelUsing(fn ($value): ?string => ($employee = BertelsMirrorEmployee::query()->find($value)) ? self::cafcaLabel($employee) : null)
                    ->helperText(fn (Get $get): string => KnxStaffRules::cafcaInactive(filled($get('cafca_employee_id')) ? (int) $get('cafca_employee_id') : null)
                        ? __('knx_staff.warnings.cafca_inactive')
                        : __('knx_staff.fields.cafca_employee_hint')),
            ])->columns(2),
        ]);
    }

    /** Bertels users that are not already linked to another KNX person. */
    private static function userQuery(?Model $record): Builder
    {
        return User::query()
            ->where('organization_id', KnxStaffResource::organizationId() ?? 0)
            ->whereNotIn('id', KnxEmployee::query()
                ->whereNotNull('user_id')
                ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                ->select('user_id'))
            ->orderBy('name');
    }

    private static function userLabel(User $user): string
    {
        return "{$user->name} ({$user->email})";
    }

    public static function cafcaLabel(BertelsMirrorEmployee $employee): string
    {
        return trim($employee->name.($employee->specialty ? " — {$employee->specialty}" : ''));
    }
}

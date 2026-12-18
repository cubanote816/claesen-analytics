<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\KnxStaff\Tables;

use App\Filament\Bertels\Resources\KnxStaff\Schemas\KnxStaffForm;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\Knx\Models\KnxEmployee;

/**
 * KNX-75: no delete action and no bulk actions (S4) — rows are deactivated on the edit form.
 */
class KnxStaffTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user:id,email,password'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('knx_staff.fields.name'))->searchable()->sortable(),
                TextColumn::make('initials')->label(__('knx_staff.fields.initials')),
                TextColumn::make('kind')
                    ->label(__('knx_staff.fields.kind'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('knx_staff.kinds.'.$state)),
                TextColumn::make('knx_role')
                    ->label(__('knx_staff.fields.knx_role'))
                    ->formatStateUsing(fn (?string $state): ?string => $state ? __('knx_staff.roles.'.$state) : null),
                TextColumn::make('user.email')
                    ->label(__('knx_staff.fields.email'))
                    ->placeholder('—')
                    ->description(fn (KnxEmployee $record): ?string => $record->user && $record->user->password === null
                        ? __('knx_staff.warnings.no_password_short')
                        : null),
                TextColumn::make('cafca_employee_id')
                    ->label(__('knx_staff.fields.cafca_employee'))
                    ->placeholder('—')
                    ->formatStateUsing(fn ($state): string => ($employee = self::cafca((int) $state)) ? KnxStaffForm::cafcaLabel($employee) : "#{$state}")
                    ->description(fn (KnxEmployee $record): ?string => $record->cafca_employee_id !== null && self::cafca($record->cafca_employee_id)?->fl_active === false
                        ? __('knx_staff.warnings.cafca_inactive_short')
                        : null),
                IconColumn::make('active')->label(__('knx_staff.fields.active'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label(__('knx_staff.fields.kind'))
                    ->options([
                        KnxEmployee::KIND_OFFICE => __('knx_staff.kinds.office'),
                        KnxEmployee::KIND_FIELD => __('knx_staff.kinds.field'),
                    ]),
                TernaryFilter::make('active')->label(__('knx_staff.fields.active')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    /** @var array<int, BertelsMirrorEmployee|null> */
    private static array $cafcaCache = [];

    private static function cafca(int $id): ?BertelsMirrorEmployee
    {
        return self::$cafcaCache[$id] ??= BertelsMirrorEmployee::query()->find($id);
    }
}

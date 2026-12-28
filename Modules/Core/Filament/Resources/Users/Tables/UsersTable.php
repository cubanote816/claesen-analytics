<?php

namespace Modules\Core\Filament\Resources\Users\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Core\Models\Organization;
use Modules\Core\Services\Auth\LoginAppResolver;

use Filament\Tables\Columns\TextColumn;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns(self::columns())
            ->filters([
                SelectFilter::make('organization_id')
                    ->label(__('users/resource.fields.organization'))
                    ->options(fn (): array => Organization::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * The list columns, shared with the Electro Bertels Users section (CLA-704 S10)
     * so both panels show the very same columns in the same order.
     *
     * @return array<int, TextColumn>
     */
    public static function columns(): array
    {
        return [
            TextColumn::make('name')
                ->label(__('users/resource.fields.name'))
                ->searchable()
                ->sortable(),
            TextColumn::make('organization.name')
                ->label(__('users/resource.fields.organization'))
                ->badge()
                ->color(fn ($record) => $record->organization_id === Organization::claesenId() ? 'gray' : 'warning')
                ->placeholder('—')
                ->sortable(),
            TextColumn::make('status')
                ->label(__('users/resource.fields.status'))
                ->getStateUsing(fn($record) => $record->isOnline() ? __('users/resource.fields.online') : __('users/resource.fields.offline'))
                ->badge()
                ->color(fn($state) => $state === __('users/resource.fields.online') ? 'success' : 'gray'),
            TextColumn::make('last_active_at')
                ->label(__('users/resource.fields.last_active_at'))
                ->dateTime()
                ->since()
                ->sortable(),
            TextColumn::make('last_login_at')
                ->label(__('users/resource.fields.last_login_at'))
                ->getStateUsing(fn ($record) => $record->last_login_at ?? $record->last_active_at)
                ->dateTime()
                ->since()
                ->sortable(),
            TextColumn::make('last_login_app_source')
                ->label(__('users/resource.fields.last_login_app_source'))
                ->getStateUsing(fn ($record) => app(LoginAppResolver::class)->label($record->last_login_app_source))
                ->badge()
                ->color('info'),
            TextColumn::make('last_login_channel')
                ->label(__('users/resource.fields.last_login_channel'))
                ->getStateUsing(fn ($record) => $record->last_login_channel ?: __('users/resource.fields.unknown_channel'))
                ->badge()
                ->color('gray'),
            TextColumn::make('email')
                ->label(__('users/resource.fields.email'))
                ->searchable()
                ->sortable(),
            TextColumn::make('roles.name')
                ->label(__('users/resource.fields.roles'))
                ->formatStateUsing(fn($state) => \Illuminate\Support\Str::headline($state))
                ->badge(),
            TextColumn::make('created_at')
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ];
    }
}

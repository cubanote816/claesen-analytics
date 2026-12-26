<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Resources\Users\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Core\Filament\Resources\Users\Tables\UsersTable;

/**
 * CLA-704 S10: Claesen's columns, row action and bulk delete. No organization filter: the
 * section only ever holds one organization. Records come from the Bertels-scoped resource
 * query, so a bulk delete can only reach Bertels users.
 */
class BertelsUsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ...UsersTable::columns(),
                // KNX-86 S3: the CAFCASYSTEM login that signs this user's writes to CAFCA
                TextColumn::make('cafca_login')
                    ->label(__('users/resource.fields.cafca_login'))
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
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
}

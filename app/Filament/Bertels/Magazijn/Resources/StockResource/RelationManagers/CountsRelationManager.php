<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\StockResource\RelationManagers;

use App\Filament\Bertels\Magazijn\Resources\StockResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Magazijn\Services\GuestMode;

/** KNX-78 S3: the history of counts of one product. Read only: nothing here edits or deletes. */
class CountsRelationManager extends RelationManager
{
    protected static string $relationship = 'counts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('magazijn.history.heading');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->defaultSort('id', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label(__('magazijn.history.when'))->dateTime('d/m/Y H:i'),
                TextColumn::make('previous_quantity')
                    ->label(__('magazijn.history.previous'))
                    ->formatStateUsing(fn ($state): ?string => StockResource::formatQuantity($state))
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('quantity')
                    ->label(__('magazijn.history.new'))
                    ->formatStateUsing(fn ($state): ?string => StockResource::formatQuantity($state))
                    ->alignEnd(),
                TextColumn::make('user.name')->label(__('magazijn.history.user'))->formatStateUsing(fn ($state, Model $record): ?string => app(GuestMode::class)->label($record) ?? $state)->placeholder('—'),
            ]);
    }
}

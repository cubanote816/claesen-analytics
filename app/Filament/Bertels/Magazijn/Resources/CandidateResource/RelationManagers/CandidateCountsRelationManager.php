<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\CandidateResource\RelationManagers;

use App\Filament\Bertels\Magazijn\Resources\StockResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Services\GuestMode;

/** MAG-11 S5: the counts of one candidate. Read only: nothing here edits or deletes. */
class CandidateCountsRelationManager extends RelationManager
{
    protected static string $relationship = 'counts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('magazijn.candidates.counts.heading');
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
                TextColumn::make('quantity')
                    ->label(__('magazijn.fields.quantity'))
                    ->formatStateUsing(fn ($state): ?string => StockResource::formatQuantity($state))
                    ->alignEnd(),
                TextColumn::make('user.name')->label(__('magazijn.history.user'))->formatStateUsing(fn ($state, Model $record): ?string => app(GuestMode::class)->label($record) ?? $state)->placeholder('—'),
                TextColumn::make('note')->label(__('magazijn.candidates.fields.note'))->placeholder('—'),
                IconColumn::make('moved')
                    ->label(__('magazijn.candidates.counts.moved'))
                    ->boolean()
                    ->getStateUsing(fn (CandidateCount $record): bool => $record->moved_stock_count_id !== null),
            ]);
    }
}

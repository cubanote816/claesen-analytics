<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\CandidateResource\RelationManagers;

use App\Filament\Bertels\Magazijn\Resources\StockResource;
use App\Filament\Bertels\Magazijn\Actions\VoidCandidateCountAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Services\GuestMode;

/**
 * MAG-11 S5: the counts of one candidate. Nothing here edits or deletes; MAG-32 S5: a mistaken count can be voided
 * (it stays in the list, struck through, with who/when/why).
 */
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
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'candidate', 'voider']))
            ->defaultSort('id', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label(__('magazijn.history.when'))->dateTime('d/m/Y H:i')->extraAttributes(fn (CandidateCount $record): array => $record->isVoided() ? ['class' => 'line-through'] : []),
                TextColumn::make('quantity')
                    ->label(__('magazijn.fields.quantity'))
                    ->formatStateUsing(fn ($state): ?string => StockResource::formatQuantity($state))
                    ->extraAttributes(fn (CandidateCount $record): array => $record->isVoided() ? ['class' => 'line-through'] : [])
                    ->alignEnd(),
                TextColumn::make('user.name')->label(__('magazijn.history.user'))->formatStateUsing(fn ($state, Model $record): ?string => app(GuestMode::class)->label($record) ?? $state)->placeholder('—'),
                TextColumn::make('note')->label(__('magazijn.candidates.fields.note'))->placeholder('—'),
                IconColumn::make('moved')
                    ->label(__('magazijn.candidates.counts.moved'))
                    ->boolean()
                    ->getStateUsing(fn (CandidateCount $record): bool => $record->moved_stock_count_id !== null),
                TextColumn::make('voided')
                    ->label(__('magazijn.candidates.counts.voided'))
                    ->badge()
                    ->color('danger')
                    ->getStateUsing(fn (CandidateCount $record): ?string => $record->isVoided() ? __('magazijn.candidates.counts.voided') : null)
                    // who · when · why
                    ->description(fn (CandidateCount $record): ?string => $record->isVoided()
                        ? implode(' · ', array_filter([$record->voider?->name, $record->voided_at->format('d/m/Y H:i'), $record->void_reason]))
                        : null)
                    ->wrap(),
            ])
            ->recordActions([
                VoidCandidateCountAction::make(),
            ]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\Opportunities\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Opportunities\Enums\RelevanceAssessment;

/**
 * Read-only. Two reviewers disagreeing shows as two rows here -- nothing
 * merges or picks a winner (see CommercialHistorySeparationTest).
 */
class FeedbackHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'feedback';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('opportunities::resource.opportunities.relations.feedback');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('actor'))
            ->columns([
                TextColumn::make('assessment')
                    ->label(__('opportunities::resource.opportunities.relations.assessment'))
                    ->badge()
                    ->formatStateUsing(fn (RelevanceAssessment $state): string => $state->value),
                TextColumn::make('reason_category')
                    ->label(__('opportunities::resource.opportunities.relations.reason_category'))
                    ->placeholder('—'),
                TextColumn::make('reason')
                    ->label(__('opportunities::resource.opportunities.relations.reason'))
                    ->limit(80)
                    ->placeholder('—'),
                TextColumn::make('actor.name')
                    ->label(__('opportunities::resource.opportunities.relations.actor'))
                    ->placeholder('—'),
                TextColumn::make('assessed_at')
                    ->label(__('opportunities::resource.opportunities.relations.when'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('assessed_at', 'desc')
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}

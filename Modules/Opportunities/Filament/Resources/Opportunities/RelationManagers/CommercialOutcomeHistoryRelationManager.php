<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\Opportunities\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Opportunities\Enums\CommercialOutcomeState;

/**
 * Read-only. Independent from Feedback and PursuitDecision -- a Won/Lost
 * outcome never rewrites prior feedback/pursuit rows (see
 * CommercialHistorySeparationTest).
 */
class CommercialOutcomeHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'commercialOutcomes';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('opportunities::resource.opportunities.relations.commercial_outcomes');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('actor'))
            ->columns([
                TextColumn::make('state')
                    ->label(__('opportunities::resource.opportunities.relations.state'))
                    ->badge()
                    ->formatStateUsing(fn (CommercialOutcomeState $state): string => $state->value),
                TextColumn::make('outcome_at')
                    ->label(__('opportunities::resource.opportunities.relations.outcome_at'))
                    ->dateTime()
                    ->placeholder('—'),
                TextColumn::make('evidence_locator')
                    ->label(__('opportunities::resource.opportunities.relations.evidence'))
                    ->limit(60)
                    ->placeholder('—'),
                TextColumn::make('rationale')
                    ->label(__('opportunities::resource.opportunities.relations.rationale'))
                    ->limit(80)
                    ->placeholder('—'),
                TextColumn::make('actor.name')
                    ->label(__('opportunities::resource.opportunities.relations.actor'))
                    ->placeholder('—'),
                TextColumn::make('recorded_at')
                    ->label(__('opportunities::resource.opportunities.relations.when'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('recorded_at', 'desc')
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}

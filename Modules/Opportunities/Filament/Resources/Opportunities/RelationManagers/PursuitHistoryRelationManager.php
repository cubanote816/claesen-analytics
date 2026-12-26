<?php

declare(strict_types=1);

namespace Modules\Opportunities\Filament\Resources\Opportunities\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Opportunities\Enums\PursuitState;

/**
 * Read-only. Independent from Feedback and CommercialOutcome -- never
 * implies or mutates either (see CommercialHistorySeparationTest).
 */
class PursuitHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'pursuitDecisions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('opportunities::resource.opportunities.relations.pursuit_decisions');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('actor'))
            ->columns([
                TextColumn::make('state')
                    ->label(__('opportunities::resource.opportunities.relations.state'))
                    ->badge()
                    ->formatStateUsing(fn (PursuitState $state): string => $state->value),
                TextColumn::make('rationale')
                    ->label(__('opportunities::resource.opportunities.relations.rationale'))
                    ->limit(80)
                    ->placeholder('—'),
                TextColumn::make('actor.name')
                    ->label(__('opportunities::resource.opportunities.relations.actor'))
                    ->placeholder('—'),
                TextColumn::make('decided_at')
                    ->label(__('opportunities::resource.opportunities.relations.when'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('decided_at', 'desc')
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\StockResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;
use Modules\Magazijn\Services\GuestMode;

/** KNX-83 S5: the history of the location assigned from the app. Read only: nothing here edits or deletes. */
class LocationChangesRelationManager extends RelationManager
{
    protected static string $relationship = 'locationChanges';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('magazijn.location_history.heading');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    /** The actions of the page announce a change; rendering again reloads the rows. */
    #[On('magazijn-location-changed')]
    public function reloadAfterLocationChange(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->defaultSort('id', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label(__('magazijn.history.when'))->dateTime('d/m/Y H:i'),
                TextColumn::make('action')
                    ->label(__('magazijn.location_history.action'))
                    ->formatStateUsing(fn (string $state): string => __("magazijn.location_history.actions.$state")),
                TextColumn::make('warehouse_before')->label(__('magazijn.location_history.warehouse_before'))->placeholder('—'),
                TextColumn::make('position_before')->label(__('magazijn.location_history.position_before'))->placeholder('—'),
                TextColumn::make('warehouse_after')->label(__('magazijn.location_history.warehouse_after'))->placeholder('—'),
                TextColumn::make('position_after')->label(__('magazijn.location_history.position_after'))->placeholder('—'),
                TextColumn::make('user.name')->label(__('magazijn.history.user'))->formatStateUsing(fn ($state, Model $record): ?string => app(GuestMode::class)->label($record) ?? $state)->placeholder(fn (): string => __('magazijn.location_history.by_cafca')),
            ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Resources\StockResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;
use Modules\Magazijn\Services\GuestMode;

/** KNX-85 S6.8: what was sent to CAFCA for this product, from the audit table. Read only. */
class CafcaWritesRelationManager extends RelationManager
{
    protected static string $relationship = 'cafcaWrites';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('magazijn.cafca.history.heading');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    /** The send action announces a write; rendering again reloads the rows. */
    #[On('magazijn-cafca-written')]
    public function reloadAfterWrite(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->defaultSort('id', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label(__('magazijn.history.when'))->dateTime('d/m/Y H:i'),
                TextColumn::make('status')
                    ->label(__('magazijn.cafca.history.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("magazijn.cafca.history.statuses.$state"))
                    ->color(fn (string $state): string => match ($state) {
                        'done' => 'success',
                        'failed' => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('operation')
                    ->label(__('magazijn.cafca.history.operation'))
                    ->formatStateUsing(fn (string $state): string => __("magazijn.cafca.history.operations.$state")),
                TextColumn::make('quantity_before')->label(__('magazijn.history.previous'))->placeholder('—'),
                TextColumn::make('quantity_after')->label(__('magazijn.history.new')),
                TextColumn::make('position')->label(__('magazijn.fields.position'))->placeholder('—'),
                TextColumn::make('cafca_login')->label(__('magazijn.cafca.history.cafca_login')),
                TextColumn::make('user.name')->label(__('magazijn.history.user'))->formatStateUsing(fn ($state, Model $record): ?string => app(GuestMode::class)->label($record) ?? $state)->placeholder('—'),
                IconColumn::make('forced')->label(__('magazijn.cafca.history.forced'))->boolean(),
                TextColumn::make('cafca_history_id')->label(__('magazijn.cafca.history.history_id'))->placeholder('—'),
                TextColumn::make('error')
                    ->label(__('magazijn.cafca.history.error'))
                    ->formatStateUsing(fn (?string $state): ?string => $state === null ? null : (trans()->has("magazijn.cafca.reason.$state") ? __("magazijn.cafca.reason.$state") : $state))
                    ->wrap()
                    ->placeholder('—'),
            ]);
    }
}

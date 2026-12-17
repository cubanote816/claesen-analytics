<?php

namespace Modules\FieldOps\Filament\Resources\Terrains\Pages;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Modules\FieldOps\Filament\Resources\TerrainResource;
use Modules\FieldOps\Filament\Support\FieldOpsBreadcrumbs;
use Modules\FieldOps\Models\Terrain;

class ViewTerrain extends ViewRecord
{
    protected static string $resource = TerrainResource::class;

    // See ViewFoClient::getTitle() for why this skips Filament's "View :label" wrapper.
    public function getTitle(): string|Htmlable
    {
        return $this->getRecordTitle();
    }

    // CLA-278: Complexes > {complex} > Terrains > {this terrain} — Filament's default
    // getBreadcrumbs() already appends this record's own entry after this, see
    // FieldOpsBreadcrumbs' docblock for why the native nested-resource mechanism
    // doesn't fit this module's M:N-below-Terrain hierarchy.
    public function getResourceBreadcrumbs(): array
    {
        return FieldOpsBreadcrumbs::terrainAncestors($this->getRecord());
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            Action::make('archive')
                ->label(__('fieldops::resource.terrains.actions.archive'))
                ->icon('heroicon-o-archive-box')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(function (): bool {
                    /** @var Terrain $record */
                    $record = $this->getRecord();

                    return ! $record->trashed()
                        && ! $record->isArchived()
                        && (auth()->user()?->can('update', $record) ?? false);
                })
                ->action(function (): void {
                    /** @var Terrain $record */
                    $record = $this->getRecord();
                    Gate::authorize('update', $record);
                    $record->forceFill(['archived_at' => now()])->save();
                    $record->refresh();
                }),
            Action::make('restoreArchive')
                ->label(__('fieldops::resource.terrains.actions.restore_archive'))
                ->icon('heroicon-o-archive-box-arrow-down')
                ->color('success')
                ->requiresConfirmation()
                ->visible(function (): bool {
                    /** @var Terrain $record */
                    $record = $this->getRecord();

                    return ! $record->trashed()
                        && $record->isArchived()
                        && (auth()->user()?->can('update', $record) ?? false);
                })
                ->action(function (): void {
                    /** @var Terrain $record */
                    $record = $this->getRecord();
                    Gate::authorize('update', $record);
                    $record->forceFill(['archived_at' => null])->save();
                    $record->refresh();
                }),
        ];
    }
}

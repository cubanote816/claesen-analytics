<?php

namespace Modules\FieldOps\Filament\Resources\LuminaireFrames\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Modules\FieldOps\Filament\Resources\LuminaireFrameResource;
use Modules\FieldOps\Filament\Support\FieldOpsBreadcrumbs;
use Modules\FieldOps\Services\FrameTerrainService;

class EditLuminaireFrame extends EditRecord
{
    protected static string $resource = LuminaireFrameResource::class;

    protected int $versionBeforeSave = 1;

    /** @var list<int> */
    protected array $structureIdsBeforeSave = [];

    // See ViewLuminaireFrame::getResourceBreadcrumbs() / FieldOpsBreadcrumbs docblock.
    public function getResourceBreadcrumbs(): array
    {
        return FieldOpsBreadcrumbs::luminaireFrameAncestors(
            $this->getRecord(),
            request()->integer('via_structure') ?: null,
            request()->integer('via_terrain') ?: null,
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            RestoreAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $structure = $this->getRecord()->structures()->with('terrains')->first();
        $data['complex_id'] = $structure?->complex_id ?? $structure?->terrains->first()?->complex_id;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->versionBeforeSave = max((int) ($this->getRecord()->version ?? 1), 1);
        $this->structureIdsBeforeSave = $this->getRecord()
            ->structures()
            ->pluck('fo_structures.id')
            ->map(fn ($id): int => (int) $id)
            ->sort()
            ->values()
            ->all();

        return $data;
    }

    protected function afterSave(): void
    {
        app(FrameTerrainService::class)->pruneInvalidTerrainsForFrame($this->getRecord(), $this->versionBeforeSave);

        $structureIdsAfter = $this->getRecord()
            ->structures()
            ->pluck('fo_structures.id')
            ->map(fn ($id): int => (int) $id)
            ->sort()
            ->values()
            ->all();

        if ($structureIdsAfter !== $this->structureIdsBeforeSave) {
            $this->getRecord()->bumpVersionIfUnchanged($this->versionBeforeSave);
        }
    }
}

<?php

namespace Modules\FieldOps\Filament\Resources\Complexes\Pages;

use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Complexes\Support\SportsSiteActions;

class EditComplex extends EditRecord
{
    protected static string $resource = ComplexResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    public function getRelationManagers(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (is_numeric($data['lat'] ?? null) && is_numeric($data['lng'] ?? null)) {
            $data['map_center_lat'] = $data['lat'];
            $data['map_center_lng'] = $data['lng'];
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (is_numeric($data['lat'] ?? null) && is_numeric($data['lng'] ?? null)) {
            $data['location_confirmed_at'] = now();
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $this->record->refresh();
        $this->fillForm();
    }

    protected function getHeaderActions(): array
    {
        return [
            SportsSiteActions::toggle(),
            RestoreAction::make(),
        ];
    }
}

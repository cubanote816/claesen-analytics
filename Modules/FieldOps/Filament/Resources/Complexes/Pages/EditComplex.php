<?php

namespace Modules\FieldOps\Filament\Resources\Complexes\Pages;

use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Complexes\Support\DuplicateSiteActions;
use Modules\FieldOps\Filament\Resources\Complexes\Support\LightAtlasLink;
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

    /**
     * Largest coordinate difference still treated as "the pin did not move":
     * the picker rounds to 6 decimals while the column keeps 7.
     */
    private const PIN_MOVE_TOLERANCE = 5e-7;

    /**
     * The picker rewrites lat/lng on every page load (rounded to 6 decimals,
     * or the default centre when the complex has no location). Only a pin the
     * user really moved may change the stored point and confirm it, as in the
     * API update (ComplexController).
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $originalLat = $this->record->lat;
        $originalLng = $this->record->lng;
        $hadCoordinates = $originalLat !== null && $originalLng !== null;

        // Never let a plain save touch the confirmation stamp, nor the zoom: the picker only writes
        // `zoom` (map.getZoom()) when the pin is placed or moved, and it is applied below only then.
        unset($data['location_confirmed_at']);
        $mapZoom = $this->usableZoom($data['zoom'] ?? null);
        unset($data['zoom']);

        if (! is_numeric($data['lat'] ?? null) || ! is_numeric($data['lng'] ?? null)) {
            return $data;
        }

        $lat = (float) $data['lat'];
        $lng = (float) $data['lng'];

        if ($hadCoordinates) {
            $moved = abs($lat - (float) $originalLat) > self::PIN_MOVE_TOLERANCE
                || abs($lng - (float) $originalLng) > self::PIN_MOVE_TOLERANCE;

            if (! $moved) {
                // Keep the stored 7-decimal point instead of the rounded one.
                $data['lat'] = $originalLat;
                $data['lng'] = $originalLng;

                return $data;
            }
        } elseif (
            abs($lat - (float) config('fieldops.default_map.lat')) <= self::PIN_MOVE_TOLERANCE
            && abs($lng - (float) config('fieldops.default_map.lng')) <= self::PIN_MOVE_TOLERANCE
        ) {
            // Untouched default centre of a complex without location: not a real pin.
            $data['lat'] = null;
            $data['lng'] = null;

            return $data;
        }

        $data['location_confirmed_at'] = now();

        if ($mapZoom !== null) {
            $data['zoom'] = $mapZoom;
        }

        return $data;
    }

    /** Same bounds as the API update (UpdateComplexRequest): 1 to 22, otherwise the stored zoom stays. */
    private function usableZoom(mixed $zoom): ?float
    {
        if (! is_numeric($zoom)) {
            return null;
        }

        $zoom = (float) $zoom;

        return $zoom >= 1 && $zoom <= 22 ? $zoom : null;
    }

    protected function afterSave(): void
    {
        $this->record->refresh();
        $this->fillForm();
    }

    protected function getHeaderActions(): array
    {
        return [
            LightAtlasLink::action(),
            ComplexResource::confirmLocationAction(),
            SportsSiteActions::toggle(),
            DuplicateSiteActions::mark(),
            DuplicateSiteActions::unmark(),
            RestoreAction::make(),
        ];
    }
}

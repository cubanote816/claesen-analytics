<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;

class MaintenanceEquipmentContextService
{
    public function resolve(string $type, int $id): array
    {
        $equipment = match ($type) {
            Luminaire::class => Luminaire::query()->with([
                'luminaireType',
                'position',
                'luminaireFrame.structures.complex.client',
                'luminaireFrame.structures.terrains.complex.client',
            ])->findOrFail($id),
            ElectricalBoard::class => ElectricalBoard::query()->with([
                'electricalBoardType',
                'complexes.client',
                'terrains.complex.client',
                'structures.complex.client',
                'structures.terrains.complex.client',
            ])->findOrFail($id),
            Structure::class => Structure::query()->with([
                'complex.client',
                'terrains.complex.client',
            ])->findOrFail($id),
            Terrain::class => Terrain::query()->with([
                'complex.client',
                'terrainType',
            ])->findOrFail($id),
            default => throw ValidationException::withMessages([
                'maintainable_type' => __('fieldops::resource.work_orders.validation.invalid_equipment'),
            ]),
        };

        $location = $this->resolveLocationIds($equipment);

        return [
            'equipment' => $equipment,
            'client_id' => $this->resolveClientId($equipment),
            'luminaire_position_id' => $equipment instanceof Luminaire ? $equipment->luminaire_position_id : null,
            'label' => $this->equipmentLabel($equipment),
            'site_label' => $this->siteLabel($equipment),
            'structure_id' => $location['structure_id'],
            'terrain_id' => $location['terrain_id'],
            'complex_id' => $location['complex_id'],
            'lat' => $location['lat'],
            'lng' => $location['lng'],
        ];
    }

    public function resolveLocationIds(Model $equipment): array
    {
        if ($equipment instanceof Structure) {
            $terrain = $equipment->terrains->first();

            return [
                'structure_id' => $equipment->id,
                'terrain_id' => $terrain?->id,
                'complex_id' => $equipment->complex_id ?? $terrain?->complex_id,
                'lat' => $equipment->lat,
                'lng' => $equipment->lng,
            ];
        }

        if ($equipment instanceof Terrain) {
            return [
                'structure_id' => null,
                'terrain_id' => $equipment->id,
                'complex_id' => $equipment->complex_id,
                'lat' => $equipment->lat,
                'lng' => $equipment->lng,
            ];
        }

        if (! $equipment instanceof Luminaire) {
            return ['structure_id' => null, 'terrain_id' => null, 'complex_id' => null, 'lat' => null, 'lng' => null];
        }

        $structure = $equipment->luminaireFrame?->structures?->first();
        $terrain = $structure?->terrains?->first();

        return [
            'structure_id' => $structure?->id,
            'terrain_id' => $terrain?->id,
            'complex_id' => $structure?->complex_id ?? $terrain?->complex_id,
            'lat' => $terrain?->lat,
            'lng' => $terrain?->lng,
        ];
    }

    public function siteLabel(Model $equipment): ?string
    {
        $names = match (true) {
            $equipment instanceof Luminaire => $equipment->luminaireFrame?->structures
                ?->flatMap(fn (Structure $structure): Collection => $this->structureComplexNames($structure)),
            $equipment instanceof Structure => $this->structureComplexNames($equipment),
            $equipment instanceof Terrain => collect([$equipment->complex?->name]),
            default => $equipment->complexes->pluck('name')
                ->merge($equipment->terrains->pluck('complex.name'))
                ->merge($equipment->structures->flatMap(fn (Structure $structure): Collection => $this->structureComplexNames($structure))),
        };

        $unique = collect($names)->filter()->unique()->values();

        return $unique->isEmpty() ? null : $unique->join(', ');
    }

    public function equipmentLabel(Model $equipment): string
    {
        if ($equipment instanceof Luminaire) {
            $product = $equipment->luminaireType?->product_family ?: $equipment->luminaireType?->name;

            return collect([$product, $equipment->serial_number, '#'.$equipment->frame_position])->filter()->join(' · ');
        }

        if ($equipment instanceof ElectricalBoard) {
            $type = $equipment->electricalBoardType?->getTranslation('name', app()->getLocale(), false)
                ?: $equipment->electricalBoardType?->getTranslation('name', 'nl', false);

            return collect([$type ?: __('fieldops::resource.electrical_boards.model_label').' #'.$equipment->id, $equipment->location_description])->filter()->join(' · ');
        }

        if ($equipment instanceof Structure) {
            return $equipment->code ?: __('fieldops::resource.structures.model_label').' #'.$equipment->id;
        }

        if ($equipment instanceof Terrain) {
            $name = $equipment->getTranslation('name', app()->getLocale(), false)
                ?: $equipment->getTranslation('name', 'nl', false);

            return $name ?: __('fieldops::resource.terrains.model_label').' #'.$equipment->id;
        }

        return '#'.$equipment->getKey();
    }

    private function resolveClientId(Model $equipment): int
    {
        $clientIds = match (true) {
            $equipment instanceof Luminaire => $equipment->luminaireFrame?->structures
                ?->flatMap(fn (Structure $structure): Collection => $this->structureClientIds($structure)),
            $equipment instanceof Structure => $this->structureClientIds($equipment),
            $equipment instanceof Terrain => collect([$equipment->complex?->client_id]),
            default => $equipment->complexes->pluck('client_id')
                ->merge($equipment->terrains->pluck('complex.client_id'))
                ->merge($equipment->structures->flatMap(fn (Structure $structure): Collection => $this->structureClientIds($structure))),
        };

        $unique = collect($clientIds)->filter()->unique()->values();

        if ($unique->isEmpty()) {
            throw ValidationException::withMessages([
                'maintainable_id' => __('fieldops::resource.work_orders.validation.missing_client'),
            ]);
        }

        if ($unique->count() > 1) {
            throw ValidationException::withMessages([
                'maintainable_id' => __('fieldops::resource.work_orders.validation.multiple_clients'),
            ]);
        }

        return (int) $unique->first();
    }

    private function structureComplexNames(Structure $structure): Collection
    {
        if ($structure->complex_id !== null) {
            return collect([$structure->complex?->name]);
        }

        return $structure->terrains->pluck('complex.name');
    }

    private function structureClientIds(Structure $structure): Collection
    {
        if ($structure->complex_id !== null) {
            return collect([$structure->complex?->client_id]);
        }

        return $structure->terrains->pluck('complex.client_id');
    }
}

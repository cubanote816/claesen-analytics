<?php

namespace Modules\FieldOps\Filament\Resources\Structures\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;
use Livewire\Attributes\On;
use Modules\FieldOps\Filament\Resources\StructureResource;
use Modules\FieldOps\Filament\Support\FieldOpsBreadcrumbs;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\StructureHeightSync;
use Modules\FieldOps\Services\StructureProximityService;

class CreateStructure extends CreateRecord
{
    protected static string $resource = StructureResource::class;

    public ?array $terrainIds = null;

    // See ViewTerrain::getResourceBreadcrumbs() / FieldOpsBreadcrumbs docblock.
    // terrain_ids can carry more than one (Structure<->Terrain is M:N), same
    // query param mount() already reads to attach on create — the first one
    // is enough for the breadcrumb, same "deterministic first/lowest wins"
    // spirit as Structure::resolveTerrain()'s fallback.
    public function getResourceBreadcrumbs(): array
    {
        $terrainIds = request()->input('terrain_ids');
        $terrainId = is_array($terrainIds) ? (int) Arr::first(array_filter($terrainIds)) : null;

        return FieldOpsBreadcrumbs::structureAncestorsForTerrain(
            $terrainId ? Terrain::find($terrainId) : null,
        );
    }

    public ?array $lastSelectedLocation = null;

    public ?array $pendingFormData = null;

    /**
     * Where the pin was last placed by the server (form defaults, a picked terrain's centre). A pin
     * still sitting here has not been moved by the user, so a terrain pick may move it.
     *
     * @var array{lat: float, lng: float}|null
     */
    public ?array $pinBaseline = null;

    public ?array $proximityMatch = null;

    public ?int $proximityBypassedStructureId = null;

    public function mount(): void
    {
        parent::mount();

        $terrainIds = request()->input('terrain_ids');
        $this->terrainIds = is_array($terrainIds)
            ? array_values(array_filter(Arr::wrap($terrainIds), fn ($value) => $value !== null && $value !== ''))
            : null;

        $this->syncTerrainIdsToForm();
        $this->rememberSelectedLocation();
        $this->pinBaseline = $this->currentPin();
    }

    /**
     * «Create & create another» is a Livewire request: `request()->input('terrain_ids')` (which the form
     * defaults read) only exists on the initial page load. Keep the terrain(s) and start the new pin at
     * their centre, the same logic as a fresh /structures/create?terrain_ids[0]=X.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function preserveFormDataWhenCreatingAnother(array $data): array
    {
        $terrainIds = $this->normalizeTerrainIds($data['terrain_ids'] ?? []);

        if ($terrainIds === []) {
            return [];
        }

        $centre = StructureResource::resolveLocationDefaults($terrainIds);

        return [
            'terrain_ids' => $terrainIds,
            'lat' => $centre['lat'],
            'lng' => $centre['lng'],
            'map_center_lat' => $centre['lat'],
            'map_center_lng' => $centre['lng'],
        ];
    }

    /**
     * @return list<int|string>
     */
    protected function normalizeTerrainIds(mixed $terrainIds): array
    {
        return array_values(array_filter(
            Arr::wrap($terrainIds),
            fn ($value) => $value !== null && $value !== '',
        ));
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    protected function currentPin(): ?array
    {
        if (! isset($this->data['lat'], $this->data['lng'])) {
            return null;
        }

        return ['lat' => (float) $this->data['lat'], 'lng' => (float) $this->data['lng']];
    }

    /**
     * Picking a terrain moves the pin to that terrain's centre, unless the user already moved it.
     */
    protected function moveUnmovedPinToSelectedTerrain(): void
    {
        $terrainIds = $this->normalizeTerrainIds($this->data['terrain_ids'] ?? []);

        if ($terrainIds === [] || ! isset($this->form)) {
            return;
        }

        $baselineKey = $this->selectedLocationKey($this->pinBaseline);
        $currentKey = $this->selectedLocationKey($this->currentPin());

        if ($baselineKey !== null && $currentKey !== null && $baselineKey !== $currentKey) {
            return;
        }

        $centre = StructureResource::resolveLocationDefaults($terrainIds);
        $this->pinBaseline = ['lat' => $centre['lat'], 'lng' => $centre['lng']];

        if ($this->selectedLocationKey($this->pinBaseline) === $currentKey) {
            return;
        }

        $this->placePin($centre['lat'], $centre['lng']);
    }

    /**
     * Writes the pin and the map centre fields; the picker follows the centre fields (and recentres the map).
     */
    protected function placePin(float $lat, float $lng): void
    {
        $pin = [
            'lat' => $lat,
            'lng' => $lng,
            'map_center_lat' => $lat,
            'map_center_lng' => $lng,
        ];

        $this->data = [...($this->data ?? []), ...$pin];
        $this->form->rawState([...$this->form->getRawState(), ...$pin]);
        $this->lastSelectedLocation = ['lat' => $lat, 'lng' => $lng];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->terrainIds = $this->normalizeTerrainIds($data['terrain_ids'] ?? $this->terrainIds ?? []);

        $this->pendingFormData = [
            ...$data,
            'terrain_ids' => $this->terrainIds,
        ];
        $this->proximityMatch = null;

        unset($data['terrain_ids']);
        if (($data['complex_id'] ?? null) === null && $this->terrainIds !== []) {
            $deducedComplexId = Terrain::query()->whereKey($this->terrainIds[0])->value('complex_id');
            if ($deducedComplexId !== null) {
                $data['complex_id'] = (int) $deducedComplexId;
            }
        }

        $data = StructureHeightSync::applyToPayload(StructureHeightSync::applyMetresToPayload($data));
        $data['created_by_user_id'] = auth()->id();

        $nearbyStructure = $this->detectNearbyStructure($data);

        if (
            $nearbyStructure !== null &&
            $this->proximityBypassedStructureId !== $nearbyStructure['id']
        ) {
            $this->proximityMatch = $nearbyStructure;
            $this->dispatch('fieldops-structure-proximity-warning-shown');
            $this->restorePendingFormData();
            $this->halt(shouldRollbackDatabaseTransaction: true);
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->record && $this->terrainIds !== null) {
            $this->record->terrains()->syncWithoutDetaching($this->terrainIds);
        }

        $this->dispatch('fieldops-structure-location-clear');

        // A following «create another» form starts at the terrain's centre (see preserveFormDataWhenCreatingAnother()).
        $centre = StructureResource::resolveLocationDefaults($this->terrainIds ?? []);
        $this->pinBaseline = ['lat' => $centre['lat'], 'lng' => $centre['lng']];
        $this->lastSelectedLocation = $this->pinBaseline;

        $this->pendingFormData = null;
        $this->proximityMatch = null;
        $this->proximityBypassedStructureId = null;
    }

    #[On('fieldops-create-structure-create-anyway')]
    public function createAnyway(int $structureId): void
    {
        $this->proximityBypassedStructureId = $structureId;
        $this->restorePendingFormData();

        $this->create();
    }

    public function attachToDetectedStructure(int $structureId): void
    {
        $structure = Structure::query()->findOrFail($structureId);
        $terrainIds = array_values(array_filter(
            Arr::wrap($this->terrainIds ?? []),
            fn ($value) => $value !== null && $value !== '',
        ));

        if ($terrainIds !== []) {
            $structure->terrains()->syncWithoutDetaching($terrainIds);
        }

        Notification::make()
            ->title(__('fieldops::resource.structures.validation.proximity_attach_success', [
                'label' => StructureResource::getRecordTitle($structure),
            ]))
            ->success()
            ->send();

        $this->dispatch('fieldops-structure-location-clear');
        $this->redirect(StructureResource::getUrl('view', ['record' => $structure]));
    }

    public function updatedTerrainIds(): void
    {
        $this->syncTerrainIdsToForm();
    }

    protected function syncTerrainIdsToForm(): void
    {
        if (! isset($this->form)) {
            return;
        }

        $this->form->rawState([
            ...$this->form->getRawState(),
            'terrain_ids' => $this->terrainIds ?? [],
        ]);
    }

    protected function restorePendingFormData(): void
    {
        if ($this->pendingFormData === null) {
            return;
        }

        $this->data = [
            ...($this->data ?? []),
            ...$this->pendingFormData,
        ];

        if (isset($this->form)) {
            $this->form->fill($this->pendingFormData);
        }

        $lat = isset($this->pendingFormData['lat']) ? (float) $this->pendingFormData['lat'] : null;
        $lng = isset($this->pendingFormData['lng']) ? (float) $this->pendingFormData['lng'] : null;

        if ($lat !== null && $lng !== null) {
            $this->dispatch('fieldops-structure-location-restored', [
                'lat' => $lat,
                'lng' => $lng,
            ]);
        }
    }

    public function updated(string $name, mixed $value): void
    {
        if ($name === 'terrainIds') {
            $this->syncTerrainIdsToForm();

            return;
        }

        if (str_starts_with($name, 'data.terrain_ids')) {
            $this->moveUnmovedPinToSelectedTerrain();

            return;
        }

        if (str_starts_with($name, 'data.lat') || str_starts_with($name, 'data.lng')) {
            $this->rememberSelectedLocation();
        }
    }

    // Forwards via_terrain so the freshly-created structure's own breadcrumb
    // reflects the terrain it was actually created under, instead of falling
    // back to Structure::resolveTerrain()'s deterministic "lowest id" — same
    // reasoning as CreateLuminaireFrame/CreateElectricalBoard's
    // getRedirectUrlParameters().
    protected function getRedirectUrl(): string
    {
        return StructureResource::getUrl('view', array_filter([
            'record' => $this->record,
            'via_terrain' => $this->terrainIds[0] ?? null,
        ]));
    }

    protected function detectNearbyStructure(array $data): ?array
    {
        $match = app(StructureProximityService::class)->findNearbyStructure(
            $this->terrainIds ?? [],
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null,
            (int) config('fieldops.structure_proximity_warning_meters', 10),
            isset($data['complex_id']) ? (int) $data['complex_id'] : null,
        );

        if ($match === null) {
            return null;
        }

        return [
            'id' => $match['structure']->getKey(),
            'label' => StructureResource::getRecordTitle($match['structure']),
            'distance_meters' => $match['distance_meters'],
            'radius_meters' => $match['radius_meters'],
        ];
    }

    protected function rememberSelectedLocation(): void
    {
        $lat = isset($this->data['lat']) ? (float) $this->data['lat'] : null;
        $lng = isset($this->data['lng']) ? (float) $this->data['lng'] : null;

        if ($lat === null || $lng === null) {
            return;
        }

        $this->lastSelectedLocation = [
            'lat' => $lat,
            'lng' => $lng,
        ];
    }

    protected function syncSelectedLocationToForm(): void
    {
        if ($this->lastSelectedLocation === null || ! isset($this->form)) {
            return;
        }

        $locationKey = $this->selectedLocationKey($this->lastSelectedLocation);
        $currentKey = $this->selectedLocationKey([
            'lat' => $this->data['lat'] ?? null,
            'lng' => $this->data['lng'] ?? null,
        ]);

        if ($locationKey === null || $locationKey === $currentKey) {
            return;
        }

        $this->data = [
            ...($this->data ?? []),
            'lat' => $this->lastSelectedLocation['lat'],
            'lng' => $this->lastSelectedLocation['lng'],
            'map_center_lat' => $this->lastSelectedLocation['lat'],
            'map_center_lng' => $this->lastSelectedLocation['lng'],
        ];

        $this->form->rawState([
            ...$this->form->getRawState(),
            'lat' => $this->lastSelectedLocation['lat'],
            'lng' => $this->lastSelectedLocation['lng'],
            'map_center_lat' => $this->lastSelectedLocation['lat'],
            'map_center_lng' => $this->lastSelectedLocation['lng'],
        ]);

        $this->dispatch('fieldops-structure-location-restored', [
            'lat' => $this->lastSelectedLocation['lat'],
            'lng' => $this->lastSelectedLocation['lng'],
        ]);
    }

    protected function selectedLocationKey(?array $location): ?string
    {
        if ($location === null || ! isset($location['lat'], $location['lng'])) {
            return null;
        }

        return number_format((float) $location['lat'], 6, '.', '').','.number_format((float) $location['lng'], 6, '.', '');
    }
}

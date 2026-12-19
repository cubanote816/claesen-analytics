<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminairePosition;
use Modules\FieldOps\Models\Structure;

class FrameTerrainService
{
    /**
     * Distinct live terrain IDs attached to any of the given live structures.
     *
     * @param  array<int, int|string>  $structureIds
     * @return Collection<int, int>
     */
    public function allowedTerrainIdsForStructureIds(array $structureIds): Collection
    {
        $ids = collect($structureIds)
            ->filter(fn ($id): bool => $id !== null && $id !== '')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return collect();
        }

        return DB::table('fo_structure_terrain')
            ->join('fo_structures', 'fo_structures.id', '=', 'fo_structure_terrain.structure_id')
            ->join('fo_terrains', 'fo_terrains.id', '=', 'fo_structure_terrain.terrain_id')
            ->whereIn('fo_structure_terrain.structure_id', $ids)
            ->whereNull('fo_structures.deleted_at')
            ->whereNull('fo_terrains.deleted_at')
            ->distinct()
            ->pluck('fo_structure_terrain.terrain_id')
            ->map(fn ($id): int => (int) $id)
            ->values();
    }

    /**
     * Distinct live terrain IDs attached to any live structure holding the given frame.
     *
     * @return Collection<int, int>
     */
    public function allowedTerrainIdsForFrame(LuminaireFrame|int $frame): Collection
    {
        $frameId = $frame instanceof LuminaireFrame ? (int) $frame->getKey() : $frame;

        $structureIds = DB::table('fo_luminaire_frame_structure')
            ->join('fo_structures', 'fo_structures.id', '=', 'fo_luminaire_frame_structure.structure_id')
            ->where('fo_luminaire_frame_structure.luminaire_frame_id', $frameId)
            ->whereNull('fo_structures.deleted_at')
            ->pluck('fo_luminaire_frame_structure.structure_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return $this->allowedTerrainIdsForStructureIds($structureIds);
    }

    /**
     * @param  array<int, int|string>  $structureIds
     */
    public function terrainBelongsToStructures(int $terrainId, array $structureIds): bool
    {
        return $this->allowedTerrainIdsForStructureIds($structureIds)->contains($terrainId);
    }

    public function terrainBelongsToFrame(int $terrainId, LuminaireFrame|int $frame): bool
    {
        return $this->allowedTerrainIdsForFrame($frame)->contains($terrainId);
    }

    /**
     * After one or more terrains are detached from $structure, null out any
     * matching terrain_id on its frames and luminaire positions unless another
     * live structure attached to that frame still owns that terrain.
     *
     * @param  array<int, int|string>  $detachedTerrainIds
     */
    public function clearDetachedTerrainsForStructure(Structure $structure, array $detachedTerrainIds): void
    {
        $detached = collect($detachedTerrainIds)
            ->filter(fn ($id): bool => $id !== null && $id !== '')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($detached->isEmpty()) {
            return;
        }

        $frameIds = $structure->luminaireFrames()->pluck('fo_luminaire_frames.id');

        foreach ($frameIds as $frameId) {
            $stillAllowed = $this->allowedTerrainIdsForFrame((int) $frameId);
            $toClear = $detached->reject(fn (int $terrainId): bool => $stillAllowed->contains($terrainId))->values()->all();

            if ($toClear === []) {
                continue;
            }

            DB::table('fo_luminaire_frames')
                ->where('id', $frameId)
                ->whereIn('terrain_id', $toClear)
                ->update([
                    'terrain_id' => null,
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]);

            $clearedPositionIds = DB::table('fo_luminaire_positions')
                ->where('luminaire_frame_id', $frameId)
                ->whereIn('terrain_id', $toClear)
                ->pluck('id')
                ->all();

            if ($clearedPositionIds !== []) {
                DB::table('fo_luminaire_positions')
                    ->whereIn('id', $clearedPositionIds)
                    ->update(['terrain_id' => null]);

                DB::table('fo_luminaires')
                    ->whereIn('active_position_id', $clearedPositionIds)
                    ->update([
                        'version' => DB::raw('version + 1'),
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    /**
     * After a frame's structures change, clear frame.terrain_id and any
     * position terrain_id overrides that no longer belong to the frame's structures.
     */
    public function pruneInvalidTerrainsForFrame(LuminaireFrame $frame, ?int $versionBefore = null): void
    {
        $allowed = $this->allowedTerrainIdsForFrame($frame)->all();

        if ($frame->terrain_id !== null && ! in_array((int) $frame->terrain_id, $allowed, true)) {
            $frame->forceFill(['terrain_id' => null]);

            if ($versionBefore !== null && (int) ($frame->version ?? 1) > $versionBefore) {
                $frame->saveQuietly();
            } else {
                $frame->save();
            }
        }

        $positionQuery = DB::table('fo_luminaire_positions')
            ->where('luminaire_frame_id', $frame->getKey())
            ->whereNotNull('terrain_id');

        if ($allowed !== []) {
            $positionQuery->whereNotIn('terrain_id', $allowed);
        }

        $clearedPositionIds = $positionQuery->pluck('id')->all();

        if ($clearedPositionIds !== []) {
            DB::table('fo_luminaire_positions')
                ->whereIn('id', $clearedPositionIds)
                ->update(['terrain_id' => null]);

            DB::table('fo_luminaires')
                ->whereIn('active_position_id', $clearedPositionIds)
                ->update([
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]);
        }
    }

    public function pruneInvalidPositionTerrain(LuminairePosition $position): void
    {
        if ($position->terrain_id === null) {
            return;
        }

        if (! $this->terrainBelongsToFrame((int) $position->terrain_id, (int) $position->luminaire_frame_id)) {
            $position->forceFill(['terrain_id' => null])->save();
        }
    }
}

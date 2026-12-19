<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\FieldOps\Exceptions\TerrainOutlineConflictException;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Models\TerrainOutline;

class TerrainOutlineService
{
    /**
     * Append a new outline version for a terrain and sync terrain center coordinates.
     *
     * Serializes concurrent saves by locking the parent terrain row inside a transaction,
     * validates C15 optimistic locking (`base_version`), and never modifies structure coordinates.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws TerrainOutlineConflictException
     */
    public function saveOutline(Terrain $terrain, array $data, User $actor): TerrainOutline
    {
        return DB::transaction(function () use ($terrain, $data, $actor): TerrainOutline {
            $lockedTerrain = Terrain::query()
                ->whereKey($terrain->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $currentOutline = TerrainOutline::query()
                ->where('terrain_id', $lockedTerrain->getKey())
                ->orderByDesc('version')
                ->with('createdBy')
                ->first();

            $currentVersion = $currentOutline?->version ?? 0;

            if (array_key_exists('base_version', $data) && $data['base_version'] !== null) {
                if ((int) $data['base_version'] !== $currentVersion) {
                    throw new TerrainOutlineConflictException($currentVersion, $currentOutline);
                }
            }

            $outline = TerrainOutline::query()->create([
                'terrain_id' => $lockedTerrain->getKey(),
                'version' => $currentVersion + 1,
                'lat' => $data['lat'],
                'lng' => $data['lng'],
                'length_m' => $data['length_m'],
                'width_m' => $data['width_m'],
                'rotation_deg' => $data['rotation_deg'],
                'visible_on_imagery' => $data['visible_on_imagery'] ?? true,
                'source' => $data['source'],
                'geojson' => $data['geojson'] ?? null,
                'created_by_user_id' => $actor->getKey(),
            ]);

            $versionBefore = max((int) ($lockedTerrain->version ?? 1), 1);

            $lockedTerrain->forceFill([
                'lat' => $data['lat'],
                'lng' => $data['lng'],
            ])->save();

            // Saving a new outline version always bumps terrain.version even when lat/lng did not change.
            $lockedTerrain->bumpVersionIfUnchanged($versionBefore);

            $terrain->refresh();

            return $outline->load('createdBy');
        });
    }
}

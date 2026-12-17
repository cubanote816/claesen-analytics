<?php

declare(strict_types=1);

namespace Modules\FieldOps\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\TerrainOutlineSource;

class TerrainOutline extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'fo_terrain_outlines';

    protected $fillable = [
        'terrain_id',
        'version',
        'lat',
        'lng',
        'length_m',
        'width_m',
        'rotation_deg',
        'visible_on_imagery',
        'source',
        'geojson',
        'created_by_user_id',
        'created_at',
    ];

    protected $casts = [
        'version' => 'integer',
        'lat' => 'float',
        'lng' => 'float',
        'length_m' => 'float',
        'width_m' => 'float',
        'rotation_deg' => 'float',
        'visible_on_imagery' => 'boolean',
        'source' => TerrainOutlineSource::class,
        'geojson' => 'array',
        'created_at' => 'datetime',
    ];

    public function terrain(): BelongsTo
    {
        return $this->belongsTo(Terrain::class, 'terrain_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}

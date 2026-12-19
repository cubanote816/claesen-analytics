<?php

namespace Modules\FieldOps\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Models\User;
use Modules\FieldOps\Database\Factories\TerrainFactory;
use Modules\FieldOps\Traits\HasFieldOpsMedia;
use Modules\FieldOps\Traits\HasOptimisticVersion;
use Modules\Intelligence\Traits\HasAiTranslations;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

class Terrain extends Model implements HasMedia
{
    use HasAiTranslations, HasFactory, HasFieldOpsMedia, HasOptimisticVersion, HasTranslations, InteractsWithMedia, SoftDeletes {
        HasFieldOpsMedia::registerMediaCollections insteadof InteractsWithMedia;
        HasFieldOpsMedia::registerMediaConversions insteadof InteractsWithMedia;
    }

    protected $table = 'fo_terrains';

    public array $translatable = ['name'];

    public function getAiTranslatableAttributes(): array
    {
        return ['name'];
    }

    protected $fillable = [
        'complex_id',
        'created_by_user_id',
        'terrain_type_id',
        'name',
        'lat',
        'lng',
        'client_uuid',
        'ai_translation_status',
    ];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'archived_at' => 'datetime',
        'version' => 'integer',
    ];

    protected static function newFactory(): TerrainFactory
    {
        return TerrainFactory::new();
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function complex()
    {
        return $this->belongsTo(Complex::class);
    }

    public function terrainType()
    {
        return $this->belongsTo(TerrainType::class);
    }

    public function structures()
    {
        return $this->belongsToMany(Structure::class, 'fo_structure_terrain');
    }

    public function electricalBoards()
    {
        return $this->belongsToMany(ElectricalBoard::class, 'fo_electrical_board_terrain');
    }

    public function outlines(): HasMany
    {
        return $this->hasMany(TerrainOutline::class, 'terrain_id')->orderByDesc('version');
    }

    public function currentOutline(): HasOne
    {
        return $this->hasOne(TerrainOutline::class, 'terrain_id')->ofMany('version', 'max');
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('archived_at'));
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}

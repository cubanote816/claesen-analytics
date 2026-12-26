<?php

namespace Modules\FieldOps\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\FieldOps\Database\Factories\TerrainTypeFactory;
use Modules\Intelligence\Traits\HasAiTranslations;
use Spatie\Translatable\HasTranslations;

class TerrainType extends Model
{
    use HasAiTranslations, HasFactory, HasTranslations, SoftDeletes;

    protected $table = 'fo_terrain_types';

    public array $translatable = ['type'];

    public function getAiTranslatableAttributes(): array
    {
        return ['type'];
    }

    protected $fillable = [
        'type',
        'code',
        'pin_color',
        'default_length_m',
        'default_width_m',
        'ai_translation_status',
    ];

    protected $casts = [
        'default_length_m' => 'float',
        'default_width_m' => 'float',
    ];

    protected static function newFactory(): TerrainTypeFactory
    {
        return TerrainTypeFactory::new();
    }

    public function terrains()
    {
        return $this->hasMany(Terrain::class, 'terrain_type_id');
    }
}

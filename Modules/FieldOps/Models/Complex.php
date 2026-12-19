<?php

namespace Modules\FieldOps\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Models\User;
use Modules\FieldOps\Database\Factories\ComplexFactory;
use Modules\FieldOps\Traits\HasFieldOpsMedia;
use Modules\FieldOps\Traits\HasOptimisticVersion;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Complex extends Model implements HasMedia
{
    use HasFactory, HasFieldOpsMedia, HasOptimisticVersion, InteractsWithMedia, SoftDeletes {
        HasFieldOpsMedia::registerMediaCollections insteadof InteractsWithMedia;
        HasFieldOpsMedia::registerMediaConversions insteadof InteractsWithMedia;
    }

    protected $table = 'fo_complexes';

    protected $fillable = [
        'created_by_user_id',
        'client_id',
        'relation_id',
        'delivery_seq_nr',
        'name',
        'street',
        'city',
        'zipcode',
        'country_code',
        'lat',
        'lng',
        'zoom',
        'location_confirmed_at',
    ];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'zoom' => 'float',
        'location_confirmed_at' => 'datetime',
        'version' => 'integer',
    ];

    protected static function newFactory(): ComplexFactory
    {
        return ComplexFactory::new();
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function client()
    {
        return $this->belongsTo(FoClient::class, 'client_id');
    }

    public function terrains()
    {
        return $this->hasMany(Terrain::class, 'complex_id');
    }

    public function electricalBoards()
    {
        return $this->belongsToMany(ElectricalBoard::class, 'fo_complex_electrical_board');
    }
}

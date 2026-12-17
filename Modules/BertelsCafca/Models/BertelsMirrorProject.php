<?php

declare(strict_types=1);

namespace Modules\BertelsCafca\Models;

use Illuminate\Database\Eloquent\Model;

class BertelsMirrorProject extends Model
{
    protected $table = 'bertels_mirror_projects';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id', 'name', 'descr', 'relation_id', 'type', 'state', 'zipcode', 'city',
        'date_start', 'date_end', 'fl_active', 'last_modified_at', 'synced_at',
    ];

    protected $casts = [
        'fl_active' => 'boolean',
        'date_start' => 'date',
        'date_end' => 'date',
        'last_modified_at' => 'datetime',
        'synced_at' => 'datetime',
    ];
}

<?php

declare(strict_types=1);

namespace Modules\BertelsCafca\Models;

use Illuminate\Database\Eloquent\Model;

class BertelsMirrorEmployee extends Model
{
    protected $table = 'bertels_mirror_employees';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = ['id', 'name', 'specialty', 'email', 'fl_active', 'synced_at'];

    protected $casts = [
        'fl_active' => 'boolean',
        'synced_at' => 'datetime',
    ];
}

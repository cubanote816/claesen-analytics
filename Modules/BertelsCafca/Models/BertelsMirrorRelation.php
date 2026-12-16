<?php

declare(strict_types=1);

namespace Modules\BertelsCafca\Models;

use Illuminate\Database\Eloquent\Model;

class BertelsMirrorRelation extends Model
{
    protected $table = 'bertels_mirror_relations';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'id', 'name', 'zipcode', 'city', 'street', 'country', 'language', 'vat_number',
        'email', 'phone', 'contact_name', 'tp_customer', 'synced_at',
    ];

    protected $casts = [
        'tp_customer' => 'boolean',
        'synced_at' => 'datetime',
    ];
}

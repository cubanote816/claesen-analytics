<?php

declare(strict_types=1);

namespace Modules\BertelsCafca\Models;

use Illuminate\Database\Eloquent\Model;

/** KNX-86 S5: CAFCASYSTEM.CAFCA.[user] (id, name, login, email, fl_active) — never the password. */
class BertelsMirrorCafcaUser extends Model
{
    protected $table = 'bertels_mirror_cafca_users';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = ['id', 'name', 'login', 'email', 'fl_active', 'synced_at'];

    protected $casts = [
        'fl_active' => 'boolean',
        'synced_at' => 'datetime',
    ];
}

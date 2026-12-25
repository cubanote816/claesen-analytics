<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * MAG-24 S2: a zone of the warehouse that CAFCA does not have, managed by the office in the panel. CAFCA's own zones
 * are the warehouses of the mirror and are not rows. Written by the panel (Zones) only; never goes to CAFCA.
 */
class Zone extends Model
{
    protected $table = 'magazijn_zones';

    protected $fillable = ['name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}

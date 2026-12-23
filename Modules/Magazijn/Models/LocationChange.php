<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\User;

/**
 * KNX-83 S5: one change of the location assigned from the app (set, change, remove) or the moment
 * CAFCA took over (cafca_override, no user). Only AppLocation and ProductMirror write it; never edited.
 */
class LocationChange extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'magazijn_location_changes';

    protected $guarded = ['id'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

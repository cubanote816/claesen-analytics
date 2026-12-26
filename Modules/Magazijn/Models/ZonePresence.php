<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** MAG-26 S3: «X werkt hier», one person present in a zone (several per zone). Written by Zones only. */
class ZonePresence extends Model
{
    protected $table = 'magazijn_zone_presences';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entered_at' => 'datetime', 'last_activity_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'));
    }
}

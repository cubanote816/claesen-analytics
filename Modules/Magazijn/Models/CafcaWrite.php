<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** KNX-85 S6.7: one attempt to write a count to CAFCA. Only CafcaWriteBack creates and finishes these rows. */
class CafcaWrite extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'magazijn_cafca_writes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'forced' => 'boolean',
            'quantity_before' => 'decimal:3',
            'quantity_after' => 'decimal:3',
            'finished_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'));
    }
}

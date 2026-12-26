<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MAG-21: a barcode or a brand the warehouse found for a product that lacks it in CAFCA. Written by the
 * app API (ProductSuggestions), the panel actions and the CAFCA copy (ProductMirror) only. Never goes to CAFCA.
 *
 * One pending row per product and field: a newer suggestion updates that row (value, source, who), so the
 * history of the pending value is `created_at` (first suggested) and `suggested_at` (last replaced). A handled
 * row (entered, rejected, filled_by_sync) is never touched again; a later suggestion makes a new row.
 */
class ProductSuggestion extends Model
{
    public const PENDING = 'pending';

    public const ENTERED = 'entered';

    public const REJECTED = 'rejected';

    public const FILLED_BY_SYNC = 'filled_by_sync';

    public const STATUSES = [self::PENDING, self::ENTERED, self::REJECTED, self::FILLED_BY_SYNC];

    public const FIELDS = ['barcode', 'brand'];

    public const SOURCES = ['scan', 'ai', 'manual'];

    protected $table = 'magazijn_product_suggestions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime', 'suggested_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function suggester(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'suggested_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'resolved_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** @param  Builder<self>  $query */
    public function scopePending(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), self::PENDING);
    }
}

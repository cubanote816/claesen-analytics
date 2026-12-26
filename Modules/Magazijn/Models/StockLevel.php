<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLevel extends Model
{
    protected $table = 'magazijn_stock_levels';

    protected $fillable = ['product_id', 'quantity', 'version', 'counted_by', 'counted_at'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'version' => 'integer', 'counted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'counted_by');
    }
}

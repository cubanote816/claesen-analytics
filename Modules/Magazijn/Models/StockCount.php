<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historial: cada conteo queda registrado y no se edita. */
class StockCount extends Model
{
    protected $table = 'magazijn_stock_counts';

    public const UPDATED_AT = null;

    protected $fillable = ['product_id', 'user_id', 'client_uuid', 'previous_quantity', 'quantity', 'guest_cafca_user_id', 'guest_cafca_login', 'guest_ip', 'guest_user_agent'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'previous_quantity' => 'decimal:3'];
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

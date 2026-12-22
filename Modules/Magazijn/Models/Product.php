<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Copia de un producto de CAFCA. Solo la escribe ProductMirror. */
class Product extends Model
{
    protected $table = 'magazijn_products';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'synced_at' => 'datetime'];
    }

    public function stock(): HasOne
    {
        return $this->hasOne(StockLevel::class);
    }

    public function counts(): HasMany
    {
        return $this->hasMany(StockCount::class);
    }
}

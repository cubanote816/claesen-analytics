<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Core\Models\User;

/**
 * Copia de un producto de CAFCA. Las columnas de CAFCA solo las escribe ProductMirror; las `app_*`
 * (KNX-83, ubicación asignada desde la app) solo las escribe AppLocation (y el sync para borrarlas).
 */
class Product extends Model
{
    protected $table = 'magazijn_products';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'synced_at' => 'datetime', 'app_location_at' => 'datetime'];
    }

    public function stock(): HasOne
    {
        return $this->hasOne(StockLevel::class);
    }

    public function counts(): HasMany
    {
        return $this->hasMany(StockCount::class);
    }

    public function locationChanges(): HasMany
    {
        return $this->hasMany(LocationChange::class);
    }

    public function cafcaWrites(): HasMany
    {
        return $this->hasMany(CafcaWrite::class);
    }

    public function appLocationBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'app_location_by');
    }

    public function hasAppLocation(): bool
    {
        return $this->cafca_position === null && $this->app_position !== null;
    }

    /** 'cafca' | 'app' | null: where the shown location comes from. */
    public function locationSource(): ?string
    {
        return match (true) {
            $this->cafca_position !== null => 'cafca',
            $this->hasAppLocation() => 'app',
            default => null,
        };
    }

    /** The shown position: CAFCA's, else the one from the app, else today's fallback. */
    public function effectiveLocation(): ?string
    {
        return $this->hasAppLocation() ? $this->app_position : $this->location;
    }

    public function effectiveWarehouse(): ?string
    {
        return $this->hasAppLocation() && $this->app_warehouse !== null ? $this->app_warehouse : $this->warehouse;
    }
}

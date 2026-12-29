<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Core\Models\User;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Copia de un producto de CAFCA. Las columnas de CAFCA solo las escribe ProductMirror; las `app_*`
 * (KNX-83, ubicación asignada desde la app) solo las escribe AppLocation (y el sync para borrarlas).
 */
class Product extends Model implements HasMedia
{
    use InteractsWithMedia;

    /** MAG-21: everything the app payload (ProductResource) reads, loaded in one go. */
    public const PAYLOAD = ['stock.user', 'appLocationBy', 'media', 'pendingSuggestions', 'cafcaActivity.ownWrite'];

    protected $table = 'magazijn_products';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'synced_at' => 'datetime', 'app_location_at' => 'datetime'];
    }

    /** MAG-21 S6: the photos of the article itself (the app takes one when a barcode or brand is missing). */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function suggestions(): HasMany
    {
        return $this->hasMany(ProductSuggestion::class);
    }

    public function pendingSuggestions(): HasMany
    {
        return $this->hasMany(ProductSuggestion::class)->where('status', ProductSuggestion::PENDING)->orderBy('id');
    }

    /** The latest photo (null when it has none). */
    public function photoUrl(): ?string
    {
        return $this->getMedia('photos')->last()?->getUrl();
    }

    /**
     * MAG-28: the latest photo for the app, a path on the app origin (served by PhotoController through /api); `v` is the
     * media id, so a new photo is a new URL. The panel keeps `photoUrl()`/`getUrl()`.
     */
    public function apiPhotoUrl(): ?string
    {
        $media = $this->getMedia('photos')->last();

        return $media === null ? null : route('api.magazijn.products.photo', ['product' => $this->id, 'v' => $media->id], absolute: false);
    }

    public function stock(): HasOne
    {
        return $this->hasOne(StockLevel::class);
    }

    /** MAG-23: what the incremental stock_history read kept for this article (keyed by the CAFCA id). */
    public function cafcaActivity(): HasOne
    {
        return $this->hasOne(CafcaActivity::class, 'cafca_id', 'cafca_id');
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

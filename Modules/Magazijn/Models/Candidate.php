<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * MAG-11: a product that is not in CAFCA (yet), waiting for somebody to create it there by hand.
 * Written by the app API, the panel actions (CandidateResolver) and magazijn:import-candidates only.
 */
class Candidate extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const PENDING = 'pending';

    public const EXISTING = 'existing';

    public const CREATED_IN_CAFCA = 'created_in_cafca';

    public const REJECTED = 'rejected';

    /** MAG-32 S6: closed by the office as a duplicate of another candidate (`duplicate_of_id`). */
    public const DUPLICATE = 'duplicate';

    public const STATUSES = [self::PENDING, self::EXISTING, self::CREATED_IN_CAFCA, self::REJECTED, self::DUPLICATE];

    public const SOURCES = ['app', 'inventaris_2025', 'inventaris_2026'];

    public const MAX_PHOTOS = 5;

    protected $table = 'magazijn_candidates';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
            'suggestions_at' => 'datetime',
            'suggestion_confidence' => 'decimal:2',
            'source_row' => 'integer',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function counts(): HasMany
    {
        return $this->hasMany(CandidateCount::class);
    }

    /** The latest count that is not voided (MAG-32 S5). */
    public function latestCount(): HasOne
    {
        return $this->hasOne(CandidateCount::class)->ofMany(['id' => 'max'], fn ($query) => $query->whereNull('voided_at'));
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'reported_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'resolved_by');
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    public function matchedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'matched_product_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }
}

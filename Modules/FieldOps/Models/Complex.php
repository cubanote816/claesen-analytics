<?php

namespace Modules\FieldOps\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Models\User;
use Modules\FieldOps\Database\Factories\ComplexFactory;
use Modules\FieldOps\Traits\HasFieldOpsMedia;
use Modules\FieldOps\Traits\HasOptimisticVersion;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Complex extends Model implements HasMedia
{
    use HasFactory, HasFieldOpsMedia, HasOptimisticVersion, InteractsWithMedia, SoftDeletes {
        HasFieldOpsMedia::registerMediaCollections insteadof InteractsWithMedia;
        HasFieldOpsMedia::registerMediaConversions insteadof InteractsWithMedia;
    }

    protected $table = 'fo_complexes';

    protected $fillable = [
        'created_by_user_id',
        'client_id',
        'relation_id',
        'delivery_seq_nr',
        'name',
        'street',
        'city',
        'zipcode',
        'country_code',
        'lat',
        'lng',
        'zoom',
        'location_confirmed_at',
    ];

    /**
     * CLA-906: visible by default. The flag is NOT in $fillable on purpose: only ComplexSportsFacilityService writes it.
     * Same for `sports_facility_erp_group` / `sports_facility_review_reason` (CLA-912): only ComplexSportsReviewService.
     * Same for `duplicate_of_complex_id` / `duplicate_marked_by_user_id` / `duplicate_marked_at` (CLA-938): only ComplexDuplicateService.
     */
    protected $attributes = [
        'is_sports_facility' => true,
    ];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'zoom' => 'float',
        'location_confirmed_at' => 'datetime',
        'is_sports_facility' => 'boolean',
        'sports_facility_decided_at' => 'datetime',
        'duplicate_of_complex_id' => 'integer',
        'duplicate_marked_at' => 'datetime',
        'version' => 'integer',
    ];

    protected static function newFactory(): ComplexFactory
    {
        return ComplexFactory::new();
    }

    /**
     * Local scope (not global): only the endpoints that must hide non-sports complexes call it.
     * Tenant scope, writes, idempotent retries and the client portal never do.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeSportsFacilities(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_sports_facility'), true);
    }

    /**
     * CLA-938: not marked as the duplicate of another complex. Local scope, like sportsFacilities().
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeNotDuplicates(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('duplicate_of_complex_id'));
    }

    /**
     * What the LightAtlas map shows (`GET /complexes/map`): a sports facility that is not marked as a duplicate.
     * The two decisions are independent columns, so unmarking a duplicate restores the sports decision as it was.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleOnMap(Builder $query): Builder
    {
        return $query->sportsFacilities()->notDuplicates();
    }

    /** The per-complex form of scopeVisibleOnMap() (`GET /complexes/{id}/map` answers 404 when this is true). */
    public function isHiddenFromMap(): bool
    {
        return ! $this->is_sports_facility || $this->duplicate_of_complex_id !== null;
    }

    public function isDuplicate(): bool
    {
        return $this->duplicate_of_complex_id !== null;
    }

    /**
     * CLA-912 «To review»: the ERP signals left a review reason (group C or E) and nobody decided by hand.
     * Soft-deleted complexes are not offered, nor are duplicates (CLA-938): the stored review reason is kept, so
     * unmarking a duplicate brings it back. The same condition, as SQL, is ComplexListQuery::toReviewSql().
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeToReview(Builder $query): Builder
    {
        return $query
            ->whereNotNull($query->qualifyColumn('sports_facility_review_reason'))
            ->whereNull($query->qualifyColumn('sports_facility_decided_at'))
            ->whereNull($query->qualifyColumn('deleted_at'))
            ->whereNull($query->qualifyColumn('duplicate_of_complex_id'));
    }

    public function isToReview(): bool
    {
        return $this->sports_facility_review_reason !== null
            && $this->sports_facility_decided_at === null
            && $this->duplicate_of_complex_id === null
            && ! $this->trashed();
    }

    public function sportsFacilityDecidedBy()
    {
        return $this->belongsTo(User::class, 'sports_facility_decided_by_user_id');
    }

    /** The complex that stays when this one is a duplicate. */
    public function duplicateOf()
    {
        return $this->belongsTo(self::class, 'duplicate_of_complex_id');
    }

    /** The complexes marked as duplicates of this one. */
    public function duplicates()
    {
        return $this->hasMany(self::class, 'duplicate_of_complex_id');
    }

    public function duplicateMarkedBy()
    {
        return $this->belongsTo(User::class, 'duplicate_marked_by_user_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function client()
    {
        return $this->belongsTo(FoClient::class, 'client_id');
    }

    public function terrains()
    {
        return $this->hasMany(Terrain::class, 'complex_id');
    }

    public function electricalBoards()
    {
        return $this->belongsToMany(ElectricalBoard::class, 'fo_complex_electrical_board');
    }
}

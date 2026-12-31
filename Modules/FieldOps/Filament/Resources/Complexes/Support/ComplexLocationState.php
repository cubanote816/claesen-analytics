<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Resources\Complexes\Support;

use Modules\FieldOps\Models\Complex;

/**
 * CLA-908 (022 part C): where a site is on the map, in the words of LightAtlas.
 *
 * - Confirmed: it has a point and someone placed or confirmed it (`location_confirmed_at`).
 * - Approximate: it has a point (geocoded from the address) that nobody confirmed.
 * - To locate: it has no usable point (no lat or no lng); a confirmation date alone does not help the map.
 *
 * «Location to check» (PR7 tab) is NOT a state of this enum: it is `sqlNeedsCheck()`, the owner's rule (027 point 2),
 * which looks at the data the map needs, not at whether someone confirmed it.
 */
enum ComplexLocationState: string
{
    case Confirmed = 'confirmed';
    case Approximate = 'approximate';
    case ToLocate = 'to_locate';

    /** The placeholder point some imports left behind (027 point 2): 50.503887, 4.469936. */
    public const FAKE_LAT = '50.5038870';

    public const FAKE_LNG = '4.4699360';

    public static function for(Complex $complex): self
    {
        if ($complex->lat === null || $complex->lng === null) {
            return self::ToLocate;
        }

        return $complex->location_confirmed_at !== null ? self::Confirmed : self::Approximate;
    }

    public function label(): string
    {
        return __('fieldops::resource.complexes.location_state.'.$this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Confirmed => 'heroicon-m-check',
            self::Approximate => 'heroicon-m-map-pin',
            self::ToLocate => 'heroicon-m-exclamation-triangle',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Confirmed => 'success',
            self::Approximate => 'gray',
            self::ToLocate => 'warning',
        };
    }

    /** SQL for the same decision (0 confirmed, 1 approximate, 2 to locate), for sorting and later filters. */
    public static function sqlRank(string $table = 'fo_complexes'): string
    {
        return "(case when {$table}.lat is null or {$table}.lng is null then 2 "
            ."when {$table}.location_confirmed_at is null then 1 else 0 end)";
    }

    /**
     * «Location to check» (027 point 2, owner's words): a site with no coordinates (lat or lng null), OR exactly at
     * the fake point, OR with no street (null or blank), OR a street without a house number.
     *
     * - The fake point is compared after ROUND(…, 7), the column precision, like the production fix.
     * - «House number» = at least one digit `[0-9]` in `street`. So «z/n» / «zn» (zonder nummer) has no digit and
     *   counts as «no number».
     * - A confirmed site is NOT excluded by being confirmed: the four conditions apply as they are.
     *
     * One place for the tab and its badge. It is MySQL SQL (REGEXP); the module runs on MySQL.
     */
    public static function sqlNeedsCheck(string $table = 'fo_complexes'): string
    {
        $lat = self::FAKE_LAT;
        $lng = self::FAKE_LNG;

        return "({$table}.lat is null or {$table}.lng is null "
            ."or (round({$table}.lat, 7) = {$lat} and round({$table}.lng, 7) = {$lng}) "
            ."or {$table}.street is null or trim({$table}.street) = '' "
            ."or {$table}.street not regexp '[0-9]')";
    }
}

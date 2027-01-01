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
 * «Location to check» (PR7 tab, S14 (6)) is Approximate + To locate.
 */
enum ComplexLocationState: string
{
    case Confirmed = 'confirmed';
    case Approximate = 'approximate';
    case ToLocate = 'to_locate';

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
}

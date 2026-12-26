<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Setting;

/**
 * MAG-25 S3: «Inventory since» — the ONE central date (nullable) the office sets in the panel. It is the default of
 * «Counted since» in Stock and Zones and is sent to the app (`GET me` → `inventory_since`). Empty = today's behaviour.
 * The row keeps who changed it last and when.
 */
class InventorySince
{
    public const KEY = 'inventory_since';

    /** The date as `Y-m-d`, or null when none is set. */
    public function get(): ?string
    {
        return LastCounted::date(Setting::query()->where('key', self::KEY)->value('value'));
    }

    /** Who changed it last and when, null while it was never set. @return array{since: ?string, by: ?User, at: Carbon}|null */
    public function info(): ?array
    {
        $row = Setting::query()->with('updater')->where('key', self::KEY)->first();

        return $row === null ? null : ['since' => LastCounted::date($row->value), 'by' => $row->updater, 'at' => $row->updated_at];
    }

    /**
     * Sets the date (a day, or a date picker's datetime: only the day counts), or clears it with null / an empty value.
     * Anything else is refused and nothing changes.
     */
    public function set(mixed $date, ?Authenticatable $by): bool
    {
        $blank = $date === null || (is_string($date) && trim($date) === '');
        $day = $blank ? null : LastCounted::date($date);
        if (! $blank && $day === null) {
            return false;
        }

        $setting = Setting::query()->firstOrNew(['key' => self::KEY]);
        $setting->fill(['value' => $day, 'updated_by' => $by?->getAuthIdentifier()])->save();
        $setting->touch();

        return true;
    }
}

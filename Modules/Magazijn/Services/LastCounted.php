<?php

namespace Modules\Magazijn\Services;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Magazijn\Models\Product;

/**
 * MAG-23 S3: «laatst geteld» of a product = the most recent of our last count (app, panel, guest: `magazijn_stock_levels`)
 * and the last CAFCA stock-take (`magazijn_cafca_activity`, read from stock_history source 11), with where it came from.
 * A CAFCA stock-take row that our own write-back made (its history id is in the MAG-9 audit) is NOT a CAFCA count: it is
 * the app count already, so there is no double origin. A tie goes to the app.
 *
 * The same rule exists twice, in PHP for one product and in SQL for the lists, filters and sorts of the API and the panel.
 */
final class LastCounted
{
    public const APP = 'app';

    public const CAFCA = 'cafca';

    /**
     * @return array{at: Carbon, by: ?string, source: 'app'|'cafca'}|null
     */
    public static function for(Product $product): ?array
    {
        $app = $product->stock?->counted_at;
        $activity = $product->cafcaActivity;
        $cafca = $activity !== null && $activity->counted_at !== null && $activity->ownWrite === null ? $activity->counted_at : null;

        if ($app !== null && ($cafca === null || $app >= $cafca)) {
            return ['at' => $app, 'by' => self::appBy($product), 'source' => self::APP];
        }

        return $cafca === null ? null : ['at' => $cafca, 'by' => $activity->counted_by, 'source' => self::CAFCA];
    }

    /**
     * MAG-24 S6b: the last count is an app count made by `$user`; for the guest account, by the same CAFCA user the guest session
     * chose (the app must not compare the translated `by` text). Always false for a CAFCA stock-take.
     */
    public static function mine(Product $product, ?Authenticatable $user): bool
    {
        $last = self::for($product);

        if ($user === null || $last === null || $last['source'] !== self::APP || (int) $product->stock?->counted_by !== (int) $user->getAuthIdentifier()) {
            return false;
        }

        $guest = app(GuestMode::class);
        if (! $guest->isGuestAccount($user)) {
            return true;
        }

        $chosen = $guest->selectedId();

        return $chosen !== null && $product->counts()->latest('id')->first()?->guest_cafca_user_id === $chosen;
    }

    /** Who of our side counted last: the user's name, "Guest (LOGIN)" for a guest (MAG-12, short since MAG-25). */
    private static function appBy(Product $product): ?string
    {
        $user = $product->stock?->user;
        $guest = app(GuestMode::class);
        if ($user !== null && $guest->isGuestAccount($user)) {
            $last = $product->counts()->latest('id')->first();

            return $last === null ? $user->name : ($guest->label($last) ?? $user->name);
        }

        return $user?->name;
    }

    /** SQL: our last count date of `magazijn_products` (null = never counted here). */
    public static function appAtSql(): string
    {
        return '(select sl.counted_at from magazijn_stock_levels sl where sl.product_id = magazijn_products.id limit 1)';
    }

    /** SQL: the last CAFCA stock-take date, unless it is the row our own write-back made. */
    public static function cafcaAtSql(): string
    {
        return '(select a.counted_at from magazijn_cafca_activity a where a.cafca_id = magazijn_products.cafca_id and a.counted_at is not null'
            .' and not exists (select 1 from magazijn_cafca_writes w where w.cafca_history_id = a.counted_history_id) limit 1)';
    }

    /** SQL: the combined last count date (null = never counted, here or in CAFCA). */
    public static function atSql(): string
    {
        [$app, $cafca] = [self::appAtSql(), self::cafcaAtSql()];

        return "case when $cafca > $app then $cafca else coalesce($app, $cafca) end";
    }

    /** SQL: 'app' | 'cafca' | null, with the same tie rule as for(). */
    public static function sourceSql(): string
    {
        [$app, $cafca] = [self::appAtSql(), self::cafcaAtSql()];

        return "case when $cafca > $app then 'cafca' when $app is not null then 'app' when $cafca is not null then 'cafca' end";
    }

    /** SQL: the last movement date (any type), null = CAFCA has no movement for it. */
    public static function movementAtSql(): string
    {
        return '(select a.last_movement_at from magazijn_cafca_activity a where a.cafca_id = magazijn_products.cafca_id limit 1)';
    }

    /**
     * A «counted since» value as a real `Y-m-d` date, else null. Filament's date picker sends a datetime
     * ("2026-12-02 00:00:00"): only its day counts. Anything else is ignored — never an exception (production
     * 2026-12-26: "Trailing data" broke the Stock page).
     */
    public static function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$/', trim($value), $m) !== 1) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }

    /** The day a «counted since» date starts, in the warehouse's time (CAFCA's), as a moment of the app's timezone. */
    public static function startOf(string $date): CarbonInterface
    {
        return Carbon::createFromFormat('Y-m-d', $date, (string) config('magazijn.cafca_writeback.timezone', 'Europe/Brussels'))
            ->startOfDay()->setTimezone((string) config('app.timezone'));
    }

    /**
     * Counted = it has a combined last count (and, with a date, one at or after that day); pending = the opposite.
     *
     * @param  Builder<Product>  $query
     * @param  'counted'|'pending'  $which
     * @return Builder<Product>
     */
    public static function scope(Builder $query, string $which, ?string $since = null): Builder
    {
        $at = self::atSql();
        $from = $since === null ? null : self::startOf($since)->format('Y-m-d H:i:s');

        return match (true) {
            $which === 'counted' && $from === null => $query->whereRaw("$at is not null"),
            $which === 'counted' => $query->whereRaw("$at >= ?", [$from]),
            $from === null => $query->whereRaw("$at is null"),
            default => $query->whereRaw("($at is null or $at < ?)", [$from]),
        };
    }
}

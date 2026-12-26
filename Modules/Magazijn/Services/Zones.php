<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\Zone;
use Modules\Magazijn\Models\ZonePresence;

/**
 * MAG-24/26: the one place that knows the zones of the warehouse and who is present in them («X werkt hier»).
 *
 * A zone is identified by its NAME. CAFCA zones = the distinct warehouses of the mirror; own zones = rows of
 * `magazijn_zones` (never equal to a CAFCA name, case-insensitively). A product belongs to the zone equal to its SHOWN
 * warehouse: CAFCA's, or the one of its app location (MAG-7). Nothing is ever written to CAFCA.
 *
 * A presence is the user's or, for the guest account, the CAFCA user's the guest chose (so two guests are two people);
 * several people can be present in one zone and it is shown while its last activity is within
 * `magazijn.zones.presence_minutes`. It is only information: nothing is ever refused.
 */
class Zones
{
    public const CAFCA = 'cafca';

    public const OWN = 'own';

    public const MAX_NAME = 100;

    public static function presenceMinutes(): int
    {
        return max(1, (int) config('magazijn.zones.presence_minutes', 15));
    }

    /** SQL: the zone a product belongs to = its shown warehouse (the same rule as Product::effectiveWarehouse()), trimmed. */
    public static function zoneSql(): string
    {
        return 'trim(case when magazijn_products.cafca_position is null and magazijn_products.app_position is not null and magazijn_products.app_warehouse is not null'
            .' then magazijn_products.app_warehouse else magazijn_products.warehouse end)';
    }

    /** The key two names are compared by: case-insensitive, trimmed. */
    public static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * Every zone, sorted by name (natural order): CAFCA's, then the own ones whose name CAFCA does not have.
     *
     * @return list<array{name: string, type: 'cafca'|'own', active: bool, id: ?int, description: ?string}>
     */
    public function definitions(bool $withInactive = false): array
    {
        $zones = [];
        foreach (app(AppLocation::class)->cafcaWarehouses() as $name) {
            $zones[self::key($name)] = ['name' => $name, 'type' => self::CAFCA, 'active' => true, 'id' => null, 'description' => null];
        }
        foreach (Zone::query()->when(! $withInactive, fn ($query) => $query->where('is_active', true))->get() as $zone) {
            $zones[self::key($zone->name)] ??= ['name' => trim($zone->name), 'type' => self::OWN, 'active' => $zone->is_active, 'id' => $zone->id, 'description' => $zone->description];
        }
        usort($zones, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

        return array_values($zones);
    }

    /** The active zone with this name (any case), with its real name; null when there is none. @return array{name: string, type: string, active: bool, id: ?int, description: ?string}|null */
    public function find(string $name): ?array
    {
        $key = self::key($name);

        return collect($this->definitions())->first(fn (array $zone) => self::key($zone['name']) === $key);
    }

    /** True when a CAFCA warehouse already has this name. */
    public function isCafcaName(string $name): bool
    {
        $key = self::key($name);

        return collect(app(AppLocation::class)->cafcaWarehouses())->contains(fn (string $cafca) => self::key($cafca) === $key);
    }

    /** Why this cannot be the name of an own zone (translated), or null when it can: empty, too long, a CAFCA warehouse or taken. */
    public function nameError(string $name, ?int $ignoreId = null): ?string
    {
        $name = trim($name);

        return match (true) {
            $name === '' => __('validation.required', ['attribute' => __('magazijn.zones.fields.name')]),
            mb_strlen($name) > self::MAX_NAME => __('validation.max.string', ['attribute' => __('magazijn.zones.fields.name'), 'max' => self::MAX_NAME]),
            $this->isCafcaName($name) => __('magazijn.zones.name_is_cafca'),
            Zone::query()->where('name', $name)->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))->exists() => __('magazijn.zones.name_taken'),
            default => null,
        };
    }

    /**
     * Creates (`$zone` null) or changes an own zone. A renamed zone takes its presences with it.
     *
     * @param  array{name: string, description?: ?string, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function saveOwn(?Zone $zone, array $data): Zone
    {
        $name = trim((string) ($data['name'] ?? ''));
        if (($error = $this->nameError($name, $zone?->getKey())) !== null) {
            throw ValidationException::withMessages(['name' => $error]);
        }

        $description = trim((string) ($data['description'] ?? ''));
        $values = ['name' => $name, 'description' => $description === '' ? null : $description, 'is_active' => (bool) ($data['is_active'] ?? true)];

        return DB::transaction(function () use ($zone, $values) {
            if ($zone === null) {
                return Zone::create($values);
            }

            $before = $zone->name;
            $zone->update($values);
            if ($before !== $zone->name) {
                $this->renamed($before, $zone->name);
            }

            return $zone;
        });
    }

    /** Deletes an own zone and its presences. The products the app put in it keep the name as their app warehouse. */
    public function deleteOwn(Zone $zone): void
    {
        DB::transaction(function () use ($zone) {
            $this->forget($zone->name);
            $zone->delete();
        });
    }

    /**
     * The progress of every zone: total active products, how many are counted (the combined last count of MAG-23, from
     * `$since` when there is a day), who is present and the most recent count (from `$since` when there is a day).
     *
     * @return list<array{name: string, type: string, active: bool, id: ?int, description: ?string, total: int, counted: int, present: list<ZonePresence>, last_counted: array{at: Carbon, by: ?string}|null}>
     */
    public function progress(?string $since = null, bool $withInactive = false): array
    {
        $at = '('.LastCounted::atSql().')';
        $zone = self::zoneSql();
        $from = $since === null ? null : LastCounted::startOf($since)->format('Y-m-d H:i:s');

        $stats = Product::query()->where('is_active', true)->whereRaw("$zone <> ''")
            ->selectRaw(
                "$zone as zone_name, count(*) as total, sum(case when $at ".($from === null ? 'is not null' : '>= ?').' then 1 else 0 end) as counted, max('.($from === null ? $at : "case when $at >= ? then $at end").') as last_at',
                $from === null ? [] : [$from, $from],
            )
            ->groupByRaw($zone)->get()->keyBy(fn ($row) => self::key((string) $row->zone_name));

        $present = $this->activePresences()->groupBy(fn (ZonePresence $presence) => self::key($presence->zone_name));

        return array_map(function (array $definition) use ($stats, $present, $zone, $at, $from) {
            $key = self::key($definition['name']);
            $row = $stats->get($key);

            return $definition + [
                'total' => (int) ($row->total ?? 0),
                'counted' => (int) ($row->counted ?? 0),
                'present' => ($present->get($key) ?? collect())->all(),
                'last_counted' => $row?->last_at === null ? null : $this->lastCounted($zone, $at, $definition['name'], $from),
            ];
        }, $this->definitions($withInactive));
    }

    /** @return array{at: Carbon, by: ?string}|null the most recent count of the zone: its date and who made it */
    private function lastCounted(string $zone, string $at, string $name, ?string $from): ?array
    {
        $product = Product::with(Product::PAYLOAD)->where('is_active', true)->whereRaw("$zone = ?", [$name])
            ->when($from === null, fn ($query) => $query->whereRaw("$at is not null"), fn ($query) => $query->whereRaw("$at >= ?", [$from]))
            ->orderByRaw("$at desc")->orderBy('id')->first();
        $last = $product === null ? null : LastCounted::for($product);

        return $last === null ? null : ['at' => $last['at'], 'by' => $last['by']];
    }

    // ---- presence (MAG-26)

    /** The active presences of a zone, newest activity first. @return Collection<int, ZonePresence> */
    public function presentIn(string $zone): Collection
    {
        return $this->activePresences()->filter(fn (ZonePresence $presence) => self::key($presence->zone_name) === self::key($zone))->values();
    }

    /** Every presence still active (last activity within presence_minutes), newest activity first. @return Collection<int, ZonePresence> */
    public function activePresences(): Collection
    {
        return ZonePresence::query()->with('user')->where('last_activity_at', '>', now()->subMinutes(self::presenceMinutes()))
            ->orderByDesc('last_activity_at')->orderByDesc('id')->get();
    }

    /** `{by, since, last_active}` of a presence, plus `mine` when a viewer is given. @return array{by: ?string, since: string, last_active: string, mine?: bool} */
    public static function present(ZonePresence $presence, ?Authenticatable $viewer = null): array
    {
        $by = app(GuestMode::class)->label($presence) ?? $presence->user?->name;
        $body = ['by' => $by, 'since' => $presence->entered_at->toIso8601String(), 'last_active' => $presence->last_activity_at->toIso8601String()];

        return $viewer === null ? $body : $body + ['mine' => $presence->holder_key === self::holder($viewer)['key']];
    }

    /**
     * Who is acting: the user, or for the guest account the chosen CAFCA user (MAG-12).
     *
     * @return array{key: string, user_id: int|string, guest_cafca_user_id: ?int, guest_cafca_login: ?string}
     */
    public static function holder(Authenticatable $user): array
    {
        $attribution = app(GuestMode::class)->attribution($user);
        $guestId = $attribution['guest_cafca_user_id'] ?? null;

        return [
            'key' => $guestId === null ? 'user:'.$user->getAuthIdentifier() : 'guest:'.$guestId,
            'user_id' => $user->getAuthIdentifier(),
            'guest_cafca_user_id' => $guestId,
            'guest_cafca_login' => $attribution['guest_cafca_login'] ?? null,
        ];
    }

    /**
     * Marks me present in the zone (or refreshes it). Never refused: several people can be in a zone at once.
     *
     * @param  string  $zone  the real name of the zone (see find())
     */
    public function enter(string $zone, Authenticatable $user): ZonePresence
    {
        $holder = self::holder($user);

        try {
            return $this->enterOnce($zone, $holder);
        } catch (UniqueConstraintViolationException) {
            // the same person entered twice at the same moment: the second one now sees the first one's row
            return $this->enterOnce($zone, $holder);
        }
    }

    /** @param array<string, mixed> $holder */
    private function enterOnce(string $zone, array $holder): ZonePresence
    {
        return DB::transaction(function () use ($zone, $holder) {
            $presence = ZonePresence::query()->where('zone_name', $zone)->where('holder_key', $holder['key'])->lockForUpdate()->first();
            $values = [
                'user_id' => $holder['user_id'], 'guest_cafca_user_id' => $holder['guest_cafca_user_id'],
                'guest_cafca_login' => $holder['guest_cafca_login'], 'last_activity_at' => now(),
            ];

            if ($presence === null) {
                return ZonePresence::create(['zone_name' => $zone, 'holder_key' => $holder['key'], 'entered_at' => now()] + $values)->fresh();
            }

            // a dead presence (expired) starts again: «since» is when I came back
            $values += $this->expired($presence) ? ['entered_at' => now()] : [];
            $presence->update($values);

            return $presence->fresh();
        });
    }

    /** Leaves the zone: removes only my presence. Nothing to remove is fine. */
    public function leave(string $zone, Authenticatable $user): void
    {
        ZonePresence::query()->where('zone_name', $zone)->where('holder_key', self::holder($user)['key'])->delete();
    }

    private function expired(ZonePresence $presence): bool
    {
        return ! $presence->last_activity_at->gt(now()->subMinutes(self::presenceMinutes()));
    }

    /** A count saved by a person present in the zone refreshes their presence. Nobody else's, and no presence is created. */
    public function touch(Product $product, Authenticatable $user): void
    {
        $zone = trim((string) $product->effectiveWarehouse());

        if ($zone !== '') {
            ZonePresence::query()->where('zone_name', $zone)->where('holder_key', self::holder($user)['key'])->update(['last_activity_at' => now()]);
        }
    }

    /** The own zone was renamed: its presences follow. */
    public function renamed(string $from, string $to): void
    {
        ZonePresence::query()->where('zone_name', $from)->update(['zone_name' => $to]);
    }

    public function forget(string $zone): void
    {
        ZonePresence::query()->where('zone_name', $zone)->delete();
    }
}

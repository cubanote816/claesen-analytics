<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * CLA-896: the single place where a date-time that reaches FieldOps from outside is read.
 *
 * The app stores date-times as naive `config('app.timezone')` (Europe/Brussels) wall-clock
 * values. A value that arrives with a zone (`2026-06-15T08:00:00Z`) must therefore be
 * converted to that zone BEFORE it is persisted, otherwise Eloquent writes the zone's wall
 * clock (08:00) and the app reads it back as Brussels time (08:00+02:00: two hours off in
 * summer, one in winter). A value without a zone is read as Brussels time, as always.
 */
final class FieldOpsDateTime
{
    /** Clock-skew margin (minutes) tolerated for a "when it happened" date sent from a device. */
    public const FUTURE_MARGIN_MINUTES = 5;

    /** Parses $value (string, DateTimeInterface) into the application timezone, keeping the instant. */
    public static function parse(mixed $value): Carbon
    {
        $timezone = (string) config('app.timezone');

        return Carbon::parse($value, $timezone)->setTimezone($timezone);
    }

    /**
     * Returns $data with every present, non-empty $keys converted through parse().
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public static function normalize(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && $data[$key] !== '') {
                $data[$key] = self::parse($data[$key]);
            }
        }

        return $data;
    }

    /** The latest instant a "happened at" date may have: now plus the clock-skew margin. */
    public static function latestAcceptable(): Carbon
    {
        return now()->addMinutes(self::FUTURE_MARGIN_MINUTES);
    }

    /** @throws ValidationException when $date is later than now plus the clock-skew margin */
    public static function assertNotFuture(Carbon $date, string $field): void
    {
        if ($date->greaterThan(self::latestAcceptable())) {
            throw ValidationException::withMessages([
                $field => __('fieldops::resource.luminaires.validation.maintenance_at_future'),
            ]);
        }
    }
}

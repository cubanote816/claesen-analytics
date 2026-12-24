<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

/**
 * MAG-17 B2: sorting for the Bertels warehouse tables. Every data column sorts both ways and the empty
 * values always come last (MySQL puts NULL first when ascending). Everything is ordered in SQL — Stock has
 * more than 5000 products — and the direction is validated here, so callers can pass the raw Filament one.
 */
final class TableSort
{
    private const NUMERIC = "'^[0-9]+$'";

    /** @param string|Builder|Expression $value qualified column, raw SQL expression, or a sub-select that returns one value */
    public static function nullsLast(Builder $query, string|Builder|Expression $value, string $direction): Builder
    {
        $direction = self::direction($direction);
        [$sql, $bindings] = self::sql($query, $value);

        return $query
            ->orderByRaw("$sql is null", $bindings)
            ->orderByRaw("$sql $direction", $bindings);
    }

    /**
     * Natural order for locations and positions: empty values (NULL or blank) last, whole numbers compared as
     * numbers (2, 3, 5, 10; not 10, 2, 3) and before text, text alphabetically.
     */
    public static function natural(Builder $query, string|Builder|Expression $value, string $direction): Builder
    {
        $direction = self::direction($direction);
        [$raw, $bindings] = self::sql($query, $value);
        $sql = "nullif(trim($raw), '')";
        $numeric = self::NUMERIC;

        return $query
            ->orderByRaw("$sql is null", $bindings)
            ->orderByRaw("($sql not regexp $numeric) $direction", $bindings)
            ->orderByRaw("case when $sql regexp $numeric then cast($sql as unsigned) end $direction", [...$bindings, ...$bindings])
            ->orderByRaw("$sql $direction", $bindings);
    }

    /**
     * Orders by a rank first (ascending, so the empty group stays last in both directions) and then by a
     * value inside the rank. Used for "who": users by name, guests after them by login, nobody last.
     *
     * @param  list<mixed>  $rankBindings
     * @param  list<mixed>  $withinBindings
     */
    public static function ranked(Builder $query, string $rank, string $within, string $direction, array $rankBindings = [], array $withinBindings = []): Builder
    {
        $direction = self::direction($direction);

        return $query
            ->orderByRaw($rank, $rankBindings)
            ->orderByRaw("$within $direction", $withinBindings);
    }

    public static function direction(string $direction): string
    {
        return strtolower($direction) === 'desc' ? 'desc' : 'asc';
    }

    /** @return array{0: string, 1: list<mixed>} */
    private static function sql(Builder $query, string|Builder|Expression $value): array
    {
        $grammar = $query->getQuery()->getGrammar();

        return match (true) {
            $value instanceof Builder => ['('.$value->toSql().')', $value->getBindings()],
            $value instanceof Expression => ['('.$value->getValue($grammar).')', []],
            default => [$grammar->wrap($value), []],
        };
    }
}

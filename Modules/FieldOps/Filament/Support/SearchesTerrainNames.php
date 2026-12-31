<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * CLA-919: terrain names are translatable JSON ({"nl": …, "en": …}). The attach searches only looked
 * at the Dutch key, so a field named in another language only could not be found. This matches the
 * term against every translation, case-insensitively (the JSON value comes back with a binary
 * collation, so a plain LIKE would be case-sensitive).
 */
trait SearchesTerrainNames
{
    /** @var list<string> */
    private const TERRAIN_NAME_LOCALES = ['nl', 'en', 'fr', 'de'];

    protected function whereTerrainNameMatches(Builder $query, string $search): Builder
    {
        $grammar = $query->getQuery()->getGrammar();
        $table = $query->getModel()->getTable();
        $pattern = '%'.mb_strtolower($search).'%';

        return $query->where(function (Builder $query) use ($grammar, $table, $pattern): void {
            foreach (self::TERRAIN_NAME_LOCALES as $locale) {
                $query->orWhereRaw('LOWER('.$grammar->wrap("{$table}.name->{$locale}").') like ?', [$pattern]);
            }
        });
    }
}

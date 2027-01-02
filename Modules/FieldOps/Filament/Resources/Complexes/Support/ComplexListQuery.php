<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Resources\Complexes\Support;

use Illuminate\Database\Eloquent\Builder;
use Modules\FieldOps\Services\ComplexCountsService;
use Modules\FieldOps\Services\ComplexMapService;

/**
 * CLA-908 (022 part C): the query of the Sites list. Fields, poles, electrical boards and open requests of
 * every row come from the same SELECT, as grouped sub-queries joined to the complexes (the very queries the
 * LightAtlas map uses, so both agree), so the number of queries does not grow with the rows. The client is
 * eager loaded: one more query however many rows. Filters and sorting use the same aliases.
 *
 * Adds to each complex: `fields_count`, `poles_count`, `boards_count`, `open_requests_count`.
 */
final class ComplexListQuery
{
    /** Kind of equipment (key of `equipment.*` in the language file) => the count the query adds to each row. */
    public const EQUIPMENT = [
        'fields' => 'fields_count',
        'poles' => 'poles_count',
        'electrical_boards' => 'boards_count',
    ];

    private const FIELDS = 'site_fields';

    private const POLES = 'site_poles';

    private const BOARDS = 'site_boards';

    private const REQUESTS = 'site_requests';

    /**
     * @param  Builder<\Modules\FieldOps\Models\Complex>  $query
     * @return Builder<\Modules\FieldOps\Models\Complex>
     */
    public static function apply(Builder $query): Builder
    {
        $counts = app(ComplexCountsService::class);
        $requests = app(ComplexMapService::class);

        return $query
            ->select('fo_complexes.*')
            ->selectRaw('coalesce('.self::FIELDS.'.c, 0) as fields_count')
            ->selectRaw('coalesce('.self::POLES.'.c, 0) as poles_count')
            ->selectRaw('coalesce('.self::BOARDS.'.c, 0) as boards_count')
            ->selectRaw('coalesce('.self::REQUESTS.'.c, 0) as open_requests_count')
            ->leftJoinSub($counts->terrainCountsQuery(), self::FIELDS, self::FIELDS.'.complex_id', '=', 'fo_complexes.id')
            ->leftJoinSub($counts->structureCountsQuery(), self::POLES, self::POLES.'.complex_id', '=', 'fo_complexes.id')
            ->leftJoinSub($counts->boardCountsQuery(), self::BOARDS, self::BOARDS.'.complex_id', '=', 'fo_complexes.id')
            ->leftJoinSub($requests->openRequestCountsQuery(), self::REQUESTS, self::REQUESTS.'.complex_id', '=', 'fo_complexes.id')
            ->with('client:id,name');
    }

    /** SQL of the equipment of a site: fields + poles + electrical boards. */
    public static function equipmentSql(): string
    {
        return 'coalesce('.self::FIELDS.'.c, 0) + coalesce('.self::POLES.'.c, 0) + coalesce('.self::BOARDS.'.c, 0)';
    }

    /** SQL of the open requests of a site. */
    public static function openRequestsSql(): string
    {
        return 'coalesce('.self::REQUESTS.'.c, 0)';
    }

    /**
     * SQL of «To review» (CLA-912): a review reason, no manual decision, not deleted. The same condition as
     * Complex::scopeToReview(), for the aggregate query of the tab badges.
     */
    public static function toReviewSql(string $table = 'fo_complexes'): string
    {
        // Same rule as Complex::scopeToReview(): duplicates (CLA-938) are left out.
        return "({$table}.sports_facility_review_reason is not null and {$table}.sports_facility_decided_at is null and {$table}.deleted_at is null and {$table}.duplicate_of_complex_id is null)";
    }
}

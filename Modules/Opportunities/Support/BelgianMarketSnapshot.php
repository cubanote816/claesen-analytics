<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Services\BosaPublicationMapper;

/**
 * CLA-753 — the read model behind the management page "Belgische markt".
 *
 * Database only, never a live call: the page shows what the system holds,
 * with the date it was last loaded, not a fresh count from BOSA or TED.
 *
 * - wins: BOSA awards Claesen won in the year, and whether each is also on
 *   TED (by the TED numbers the BOSA detail names, CLA-753 T1a).
 * - visibility: Belgian BOSA opportunities in Claesen's CPV scope, and how
 *   many BOSA itself does not link to TED. Deliberately no BOSA-vs-TED ratio:
 *   from the database it depends on how much TED was loaded, and TED serves
 *   only ~90 days (measured 120,5x in dev against a real 3,7x).
 * - open: Belgian competitions still open, in OpportunityRanking order.
 * - competitors: who wins BOSA awards carrying a core lighting CPV code.
 *   CPV-based on purpose, never title keywords (CLA-608).
 */
final class BelgianMarketSnapshot
{
    private const TIMEZONE = 'Europe/Brussels';

    /**
     * @return array{wins: list<array<string, mixed>>, visibility: array<string, mixed>, open: array<string, mixed>, competitors: list<array{name: string, wins: int}>}
     */
    public function build(CarbonImmutable $now, int $year, int $openLimit = 10, int $competitorLimit = 8): array
    {
        $awards = $this->latestPerOpportunity($this->bosaAwards($year));

        return [
            'wins' => $this->wins($awards),
            'visibility' => $this->visibility($year),
            'open' => $this->open($now, $openLimit),
            'competitors' => $this->competitors($awards, $competitorLimit),
        ];
    }

    /**
     * @return Collection<int, OpportunityNotice>
     */
    private function bosaAwards(int $year): Collection
    {
        return OpportunityNotice::query()
            ->whereHas('source', static fn (Builder $query) => $query->where('namespace', 'bosa'))
            ->whereYear('published_at', $year)
            ->with(['buyer', 'tedReferences'])
            ->get()
            ->filter(static fn (OpportunityNotice $notice): bool => BosaPublicationMapper::isAward($notice->source_status));
    }

    /**
     * One notice per opportunity: the latest observed, as latestNotice does,
     * so a revision is never counted twice.
     *
     * @param  Collection<int, OpportunityNotice>  $notices
     * @return Collection<int, OpportunityNotice>
     */
    private function latestPerOpportunity(Collection $notices): Collection
    {
        return $notices
            ->sortByDesc(static fn (OpportunityNotice $notice): array => [$notice->observed_at?->getTimestamp() ?? 0, $notice->id])
            ->unique('opportunity_id')
            ->values();
    }

    /**
     * @param  Collection<int, OpportunityNotice>  $awards
     * @return list<array<string, mixed>>
     */
    private function wins(Collection $awards): array
    {
        return $awards
            ->filter(static fn (OpportunityNotice $notice): bool => ClaesenIdentity::matches($notice->winner_identifier))
            ->sortByDesc(static fn (OpportunityNotice $notice): array => [$notice->published_at?->getTimestamp() ?? 0, $notice->id])
            ->map(static fn (OpportunityNotice $notice): array => [
                'opportunity_id' => $notice->opportunity_id,
                'evidence_url' => $notice->evidence_locator,
                'published_on' => $notice->published_at?->timezone(self::TIMEZONE)->format('Y-m-d'),
                'buyer' => $notice->buyer?->display_name,
                'title' => $notice->title,
                'ted_numbers' => $notice->tedReferences->pluck('publication_number')->sort()->values()->all(),
                'only_on_bosa' => $notice->tedReferences->isEmpty(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{bosa: int, competitions: array{total: int, without_ted: int}, awards: array{total: int, without_ted: int}, bosa_without_ted: int, bosa_without_ted_percent: int|null, bosa_observed_on: string|null, ted_observed_on: string|null}
     */
    private function visibility(int $year): array
    {
        $notices = OpportunityNotice::query()
            ->whereHas('source', static fn (Builder $query) => $query->where('namespace', 'bosa'))
            ->where('country_code', 'BE')
            ->whereYear('published_at', $year)
            ->withCount('tedReferences')
            ->get();

        $inScope = $this->latestPerOpportunity($notices)
            ->filter(fn (OpportunityNotice $notice): bool => $this->inScope($notice->cpv_codes, TedCpvScope::CODES));

        $bosa = $inScope->count();
        $withoutTed = $inScope->filter(static fn (OpportunityNotice $notice): bool => (int) $notice->ted_references_count === 0)->count();

        // Tenders Claesen can still bid on are not the same story as contracts
        // already awarded: report them apart.
        [$awards, $competitions] = $inScope->partition(static fn (OpportunityNotice $notice): bool => BosaPublicationMapper::isAward($notice->source_status));
        $split = static fn (Collection $notices): array => [
            'total' => $notices->count(),
            'without_ted' => $notices->filter(static fn (OpportunityNotice $notice): bool => (int) $notice->ted_references_count === 0)->count(),
        ];

        return [
            'bosa' => $bosa,
            'competitions' => $split($competitions),
            'awards' => $split($awards),
            'bosa_without_ted' => $withoutTed,
            'bosa_without_ted_percent' => $bosa > 0 ? (int) round(100 * $withoutTed / $bosa) : null,
            'bosa_observed_on' => $this->lastObservedOn('bosa'),
            'ted_observed_on' => $this->lastObservedOn('ted'),
        ];
    }

    private function lastObservedOn(string $namespace): ?string
    {
        $latest = OpportunityNotice::query()
            ->whereHas('source', static fn (Builder $query) => $query->where('namespace', $namespace))
            ->max('observed_at');

        return $latest === null ? null : CarbonImmutable::parse($latest)->timezone(self::TIMEZONE)->format('Y-m-d');
    }

    /**
     * @return array{total: int, core: int, items: list<array<string, mixed>>}
     */
    private function open(CarbonImmutable $now, int $limit): array
    {
        $query = Opportunity::query()
            ->whereHas('latestNotice', static fn (Builder $query) => $query
                ->where('country_code', 'BE')
                ->where('normalized_status', OpportunityStatus::Active->value)
                ->where('submission_deadline_at', '>', $now))
            ->with(['latestNotice.buyer', 'latestNotice.accreditations', 'latestEvaluation']);

        $rows = OpportunityRanking::apply($query)->get();

        return [
            'total' => $rows->count(),
            'core' => $rows->filter(fn (Opportunity $opportunity): bool => $this->tier($opportunity) === 'core')->count(),
            'items' => $rows->take($limit)->map(fn (Opportunity $opportunity): array => [
                'opportunity_id' => $opportunity->id,
                'evidence_url' => $opportunity->latestNotice->evidence_locator,
                'fit' => $opportunity->latestEvaluation?->fit_score === null ? null : (float) $opportunity->latestEvaluation->fit_score,
                'tier' => $this->tier($opportunity),
                'title' => $opportunity->latestNotice->title,
                'buyer' => $opportunity->latestNotice->buyer?->display_name,
                'deadline_on' => $opportunity->latestNotice->submission_deadline_at?->timezone(self::TIMEZONE)->format('Y-m-d'),
                'accreditations' => $opportunity->latestNotice->accreditations
                    ->sortBy('category')
                    ->map(static fn ($accreditation): array => ['category' => $accreditation->category, 'class' => (int) $accreditation->class])
                    ->values()
                    ->all(),
                'short_preparation' => in_array('short_preparation', array_column((array) ($opportunity->latestEvaluation?->flags ?? []), 'code'), true),
            ])->values()->all(),
        ];
    }

    private function tier(Opportunity $opportunity): ?string
    {
        foreach ((array) ($opportunity->latestEvaluation?->axes['technical_fit']['basis'] ?? []) as $basis) {
            if (($basis['code'] ?? null) === 'cpv_in_scope') {
                return $basis['params']['tier'] ?? null;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, OpportunityNotice>  $awards
     * @return list<array{name: string, wins: int}>
     */
    private function competitors(Collection $awards, int $limit): array
    {
        return $awards
            ->filter(fn (OpportunityNotice $notice): bool => $this->inScope($notice->cpv_codes, TedCpvScope::CORE)
                && trim((string) $notice->winner_name) !== ''
                && ! ClaesenIdentity::matches($notice->winner_identifier))
            ->groupBy(static function (OpportunityNotice $notice): string {
                $digits = ltrim(ClaesenIdentity::digits($notice->winner_identifier), '0');

                return $digits !== '' ? 'id:'.$digits : 'name:'.mb_strtolower(trim((string) $notice->winner_name));
            })
            ->map(static function (Collection $group): array {
                $names = $group->map(static fn (OpportunityNotice $notice): string => trim((string) $notice->winner_name))->countBy();
                $name = $names->sortKeys()->sortDesc()->keys()->first();

                return [
                    'name' => (string) $name,
                    'wins' => $group->count(),
                    // CLA-753 T5: the awards behind the count, so the name can be opened.
                    'awards' => $group
                        ->sortByDesc(static fn (OpportunityNotice $notice): array => [$notice->published_at?->getTimestamp() ?? 0, $notice->id])
                        ->map(static fn (OpportunityNotice $notice): array => [
                            'opportunity_id' => $notice->opportunity_id,
                            'evidence_url' => $notice->evidence_locator,
                            'published_on' => $notice->published_at?->timezone(self::TIMEZONE)->format('Y-m-d'),
                            'buyer' => $notice->buyer?->display_name,
                            'title' => $notice->title,
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->sort(static fn (array $a, array $b): int => [$b['wins'], $a['name']] <=> [$a['wins'], $b['name']])
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * @param  list<string>|null  $codes
     * @param  list<string>  $scope
     */
    private function inScope(?array $codes, array $scope): bool
    {
        $normalized = array_map(static fn (string $code): string => TedCpvScope::normalize($code), $codes ?? []);

        return array_intersect($normalized, $scope) !== [];
    }
}

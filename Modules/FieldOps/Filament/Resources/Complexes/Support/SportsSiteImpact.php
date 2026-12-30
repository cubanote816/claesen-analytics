<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Resources\Complexes\Support;

use Modules\FieldOps\Services\ComplexSportsFacilityService;

/**
 * CLA-907: what hiding one or more sites in LightAtlas leaves behind, summed, as the warning text of the
 * confirmation dialog. The numbers come from ComplexSportsFacilityService::impactFor(); nothing is deleted.
 */
final class SportsSiteImpact
{
    /** impactFor() key => language key under fieldops::resource.complexes.sports_site.counts */
    private const COUNTS = [
        'terrains' => 'fields',
        'structures' => 'poles',
        'electrical_boards' => 'electrical_boards',
        'open_requests' => 'open_requests',
        'open_work_orders' => 'open_work_orders',
    ];

    /** @param  array<string, int>  $totals */
    private function __construct(
        private readonly int $sites,
        private readonly array $totals,
    ) {}

    /** @param  array<int, int>  $complexIds */
    public static function for(array $complexIds): self
    {
        $totals = array_fill_keys(array_keys(self::COUNTS), 0);

        foreach (app(ComplexSportsFacilityService::class)->impactFor($complexIds) as $impact) {
            foreach ($totals as $key => $total) {
                $totals[$key] = $total + (int) ($impact[$key] ?? 0);
            }
        }

        return new self(count(array_unique($complexIds)), $totals);
    }

    public function isEmpty(): bool
    {
        return array_sum($this->totals) === 0;
    }

    public function sites(): int
    {
        return $this->sites;
    }

    /** The warning, or null when there is nothing to warn about. */
    public function describe(): ?string
    {
        if ($this->isEmpty()) {
            return null;
        }

        $items = [];
        foreach (self::COUNTS as $key => $language) {
            if ($this->totals[$key] > 0) {
                $items[] = trans_choice(
                    "fieldops::resource.complexes.sports_site.counts.{$language}",
                    $this->totals[$key],
                    ['count' => $this->totals[$key]],
                );
            }
        }

        return __(
            $this->sites === 1
                ? 'fieldops::resource.complexes.sports_site.impact_single'
                : 'fieldops::resource.complexes.sports_site.impact_bulk',
            ['count' => $this->sites, 'items' => implode(', ', $items)],
        );
    }
}

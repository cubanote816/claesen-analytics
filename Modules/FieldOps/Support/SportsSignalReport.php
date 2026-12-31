<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

/** CLA-911 — result of one classifier run: a signal per complex plus project statistics. */
final class SportsSignalReport
{
    /** @var array<int, ComplexSportsSignal> keyed by complex id */
    private array $byComplex = [];

    /**
     * @param  list<ComplexSportsSignal>  $signals
     * @param  array{total: int, linked: array<string, int>, unlinked: int, no_client: int, type_unclassified: int, customer_type_unclassified: int}  $projectStats
     */
    public function __construct(array $signals, public readonly array $projectStats)
    {
        foreach ($signals as $signal) {
            $this->byComplex[$signal->complexId] = $signal;
        }
    }

    /** @return list<ComplexSportsSignal> ordered by complex id */
    public function signals(): array
    {
        return array_values($this->byComplex);
    }

    public function signalFor(int $complexId): ?ComplexSportsSignal
    {
        return $this->byComplex[$complexId] ?? null;
    }

    /** @return list<ComplexSportsSignal> */
    public function forGroup(SportsSignalGroup $group): array
    {
        return array_values(array_filter($this->byComplex, fn (ComplexSportsSignal $s) => $s->group === $group));
    }

    /** @return array<string, int> every group A–G, in order, even when empty */
    public function groupCounts(): array
    {
        $counts = array_fill_keys(SportsSignalGroup::values(), 0);
        foreach ($this->byComplex as $signal) {
            $counts[$signal->group->value]++;
        }

        return $counts;
    }

    /** @return array<string, int> complexes per link method, every method present */
    public function linkCounts(): array
    {
        $counts = array_fill_keys(ComplexSportsSignalLinks::ALL, 0);
        foreach ($this->byComplex as $signal) {
            $counts[$signal->link]++;
        }

        return $counts;
    }
}

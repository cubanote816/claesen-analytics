<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring;

use Modules\Opportunities\Enums\ScoringParameterKey;
use Modules\Opportunities\Models\ScoringParameter;
use RuntimeException;

/**
 * Read model over the append-only opportunities_scoring_parameters table.
 * The "current" value of a key is its latest row by effective_from, then id.
 */
class ScoringParameters
{
    public function current(ScoringParameterKey $key): ScoringParameter
    {
        $row = ScoringParameter::query()
            ->where('key', $key)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($row === null) {
            throw new RuntimeException("No ScoringParameter row exists for key '{$key->value}'. Seed the module first.");
        }

        return $row;
    }

    /**
     * @return array<string, int> parameter key value => current row id
     */
    public function snapshot(): array
    {
        $snapshot = [];

        foreach (ScoringParameterKey::cases() as $key) {
            $snapshot[$key->value] = $this->current($key)->id;
        }

        return $snapshot;
    }
}

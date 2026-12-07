<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Modules\Opportunities\Enums\ScoringParameterKey;
use Modules\Opportunities\Models\ScoringParameter;

/**
 * CLA-747 — the deadline stops subtracting from the fit.
 *
 * Measured on BOSA: a public-lighting notice closing in four days scored 66
 * while a housing lot closing in 66 days scored 89, with the same technical
 * fit; the temporal axis alone decided the order. The temporal axis is still
 * computed and still raises `short_preparation`; it just weighs 0, and lists
 * use the deadline as a tie-break instead.
 *
 * Appends a row rather than editing one: ScoringParameter is append-only and
 * ScoringParameters::current() reads the latest row, so history stays.
 *
 * Only for environments that were already seeded. "Enabling the module seeds
 * nothing" is a pinned invariant, so an unseeded database gets nothing here;
 * OpportunityScoringParameterSeeder carries the same 60/40/0 for fresh ones.
 * Idempotent: does nothing when the latest row already holds these weights.
 */
return new class extends Migration
{
    private const WEIGHTS = [
        'technical_fit' => 60,
        'economic_attractiveness' => 40,
        'temporal_viability' => 0,
    ];

    public function up(): void
    {
        $latest = ScoringParameter::query()
            ->where('key', ScoringParameterKey::AxisWeights)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($latest === null || $latest->value == self::WEIGHTS) {
            return;
        }

        ScoringParameter::create([
            'key' => ScoringParameterKey::AxisWeights,
            'value' => self::WEIGHTS,
            'origin' => 'seed',
            'note' => 'CLA-747: the deadline is a tie-break and a flag, not a score penalty.',
            'effective_from' => now(),
        ]);
    }

    /**
     * No-op on purpose: deleting a ScoringParameter row would rewrite the
     * append-only history that past evaluations point to through their
     * parameters snapshot. To go back, append the previous weights as a new
     * row instead.
     */
    public function down(): void {}
};

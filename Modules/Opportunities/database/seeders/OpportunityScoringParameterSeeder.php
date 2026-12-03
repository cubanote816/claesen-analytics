<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Opportunities\Enums\ScoringParameterKey;
use Modules\Opportunities\Models\ScoringParameter;

/**
 * CLA-417 (OPP-006) — seeds the initial scoring parameters once. Values are
 * a management hypothesis, declared and editable, not derived statistically
 * (see openspec/changes/opportunities-scoring-v1/proposal.md).
 *
 * Parameters are append-only, so "idempotent" here means: insert a row for a
 * key only if that key has no row yet, never re-insert on repeat runs.
 *
 * Not registered anywhere automatic (no boot, no migration, no root
 * DatabaseSeeder). Invoke explicitly: php artisan db:seed --class=...
 */
class OpportunityScoringParameterSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        foreach ($this->initialValues() as $key => $value) {
            if (ScoringParameter::where('key', $key)->exists()) {
                continue;
            }

            ScoringParameter::create([
                'key' => $key,
                'value' => $value,
                'origin' => 'seed',
                'effective_from' => $now,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function initialValues(): array
    {
        return [
            ScoringParameterKey::MinMargin->value => [
                'amount' => '10000.00',
                'currency' => 'EUR',
            ],
            // CLA-747: the deadline is a tie-break and a flag, not a score
            // penalty. Seeded environments get the same row from the
            // 2026_11_29_100000 migration.
            ScoringParameterKey::AxisWeights->value => [
                'technical_fit' => 60,
                'economic_attractiveness' => 40,
                'temporal_viability' => 0,
            ],
            ScoringParameterKey::TechnicalFitRubric->value => [
                'cpv_in_scope' => 60,
                'verified_capability_match' => 25,
                'preferred_segment' => 15,
            ],
            ScoringParameterKey::RequiredCostCategories->value => [
                'execution', 'transport', 'lodging', 'per_diem',
            ],
            ScoringParameterKey::MinPreparationDays->value => 14,
            ScoringParameterKey::MinEvidenceCoverage->value => 0.5,
        ];
    }
}

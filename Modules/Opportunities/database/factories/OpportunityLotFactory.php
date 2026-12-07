<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityLot;
use Modules\Opportunities\Models\OpportunitySource;

/**
 * @extends Factory<OpportunityLot>
 */
class OpportunityLotFactory extends Factory
{
    protected $model = OpportunityLot::class;

    public function definition(): array
    {
        $observedAt = now();

        return [
            'opportunity_id' => Opportunity::factory(),
            'opportunity_source_id' => OpportunitySource::factory(),
            'external_lot_id' => 'lot-'.Str::random(12),
            'first_observed_at' => $observedAt,
            'last_observed_at' => $observedAt,
            'archived_at' => null,
        ];
    }
}

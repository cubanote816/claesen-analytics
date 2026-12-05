<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityLot;
use Modules\Opportunities\Models\OpportunityLotRevision;
use Modules\Opportunities\Models\OpportunityNotice;

/**
 * @extends Factory<OpportunityLotRevision>
 */
class OpportunityLotRevisionFactory extends Factory
{
    protected $model = OpportunityLotRevision::class;

    public function definition(): array
    {
        return [
            'opportunity_id' => Opportunity::factory(),
            'opportunity_lot_id' => OpportunityLot::factory(),
            'opportunity_notice_id' => OpportunityNotice::factory(),
            'title' => fake()->sentence(6),
            'description' => fake()->paragraph(),
            'normalized_status' => OpportunityStatus::Unknown,
            'source_status' => null,
            'value_amount' => null,
            'value_currency' => null,
        ];
    }

    public function unknownValue(): static
    {
        return $this->state(fn (array $attributes): array => [
            'value_amount' => null,
            'value_currency' => null,
        ]);
    }

    public function knownZeroValue(): static
    {
        return $this->state(fn (array $attributes): array => [
            'value_amount' => '0.0000',
            'value_currency' => 'EUR',
        ]);
    }

    public function knownValue(): static
    {
        return $this->state(fn (array $attributes): array => [
            'value_amount' => '1000.0000',
            'value_currency' => 'EUR',
        ]);
    }

    public function withoutCurrency(): static
    {
        return $this->state(fn (array $attributes): array => [
            'value_currency' => null,
        ]);
    }
}

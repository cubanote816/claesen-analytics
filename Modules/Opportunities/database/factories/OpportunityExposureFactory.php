<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Opportunities\Enums\ExposureContextType;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityExposure;

/**
 * @extends Factory<OpportunityExposure>
 */
class OpportunityExposureFactory extends Factory
{
    protected $model = OpportunityExposure::class;

    public function definition(): array
    {
        return [
            'opportunity_id' => Opportunity::factory(),
            'opportunity_notice_id' => null,
            'opportunity_lot_id' => null,
            'context_type' => ExposureContextType::Digest,
            'context_key' => 'digest-'.Str::random(12),
            'ranking_position' => null,
            'exposed_at' => now(),
        ];
    }

    public function digest(): static
    {
        return $this->state(fn (array $attributes): array => [
            'context_type' => ExposureContextType::Digest,
        ]);
    }

    public function reviewQueue(): static
    {
        return $this->state(fn (array $attributes): array => [
            'context_type' => ExposureContextType::ReviewQueue,
        ]);
    }

    public function unranked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'ranking_position' => null,
        ]);
    }

    public function atPosition(int $position): static
    {
        return $this->state(fn (array $attributes): array => [
            'ranking_position' => $position,
        ]);
    }
}

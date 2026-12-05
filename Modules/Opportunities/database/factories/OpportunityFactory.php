<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunitySource;

/**
 * @extends Factory<Opportunity>
 */
class OpportunityFactory extends Factory
{
    protected $model = Opportunity::class;

    public function definition(): array
    {
        $observedAt = fake()->dateTimeBetween('-30 days', 'now');

        return [
            'opportunity_source_id' => OpportunitySource::factory(),
            'external_process_id' => 'proc-'.Str::random(12),
            'ocid' => null,
            'first_observed_at' => $observedAt,
            'last_observed_at' => $observedAt,
            'archived_at' => null,
        ];
    }

    public function withoutExternalProcessId(): static
    {
        return $this->state(fn (array $attributes): array => [
            'external_process_id' => null,
        ]);
    }

    public function withRealOcid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'ocid' => 'ocds-1l04xe-'.Str::lower(Str::random(10)),
        ]);
    }
}

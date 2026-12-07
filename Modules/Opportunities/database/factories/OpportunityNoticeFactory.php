<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;

/**
 * @extends Factory<OpportunityNotice>
 */
class OpportunityNoticeFactory extends Factory
{
    protected $model = OpportunityNotice::class;

    public function definition(): array
    {
        $observedAt = now();

        return [
            'opportunity_id' => Opportunity::factory(),
            'opportunity_source_id' => OpportunitySource::factory(),
            'buyer_id' => null,
            'external_notice_id' => 'notice-'.Str::random(12),
            'external_revision_id' => null,
            'ocid' => null,
            'title' => fake()->sentence(6),
            'description' => fake()->paragraph(),
            'normalized_status' => OpportunityStatus::Unknown,
            'source_status' => null,
            'value_amount' => null,
            'value_currency' => null,
            'published_at' => $observedAt->copy()->subDays(5),
            'revised_at' => null,
            'observed_at' => $observedAt,
            'evidence_locator' => 'https://example.test/evidence/'.Str::random(10),
            'evidence_sha256' => hash('sha256', Str::random(24)),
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

    public function revision(): static
    {
        return $this->state(fn (array $attributes): array => [
            'external_revision_id' => 'rev-'.Str::random(8),
        ]);
    }
}

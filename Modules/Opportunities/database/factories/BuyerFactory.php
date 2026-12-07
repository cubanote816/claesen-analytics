<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\OpportunitySource;

/**
 * @extends Factory<Buyer>
 */
class BuyerFactory extends Factory
{
    protected $model = Buyer::class;

    public function definition(): array
    {
        return [
            'opportunity_source_id' => OpportunitySource::factory(),
            'external_buyer_id' => 'buyer-'.Str::random(12),
            'display_name' => fake()->company(),
            'evidence_locator' => 'https://example.test/evidence/'.Str::random(10),
            'evidence_sha256' => hash('sha256', Str::random(24)),
            'observed_at' => now(),
            'archived_at' => null,
        ];
    }
}

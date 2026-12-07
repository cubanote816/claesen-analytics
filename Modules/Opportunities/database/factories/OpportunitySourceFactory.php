<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Opportunities\Models\OpportunitySource;

/**
 * @extends Factory<OpportunitySource>
 */
class OpportunitySourceFactory extends Factory
{
    protected $model = OpportunitySource::class;

    public function definition(): array
    {
        return [
            'namespace' => 'source-'.Str::lower(Str::random(12)),
            'name' => fake()->company(),
            'is_enabled' => false,
            'archived_at' => null,
        ];
    }
}

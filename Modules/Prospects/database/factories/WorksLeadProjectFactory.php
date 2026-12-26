<?php

declare(strict_types=1);

namespace Modules\Prospects\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Prospects\Models\WorksLead;
use Modules\Prospects\Models\WorksLeadProject;

/**
 * @extends Factory<WorksLeadProject>
 */
class WorksLeadProjectFactory extends Factory
{
    protected $model = WorksLeadProject::class;

    public function definition(): array
    {
        return [
            'works_lead_id' => WorksLead::factory(),
            'publication_number' => 'award-'.Str::random(10),
            'title' => fake()->sentence(6),
            'buyer_name' => fake()->company(),
            'value_amount' => null,
            'value_currency' => 'EUR',
            'published_at' => now()->subDays(5),
            'cpv_codes' => ['45210000'],
            'observed_at' => now(),
        ];
    }
}

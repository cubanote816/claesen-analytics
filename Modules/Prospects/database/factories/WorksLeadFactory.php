<?php

declare(strict_types=1);

namespace Modules\Prospects\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Prospects\Models\WorksLead;

/**
 * @extends Factory<WorksLead>
 */
class WorksLeadFactory extends Factory
{
    protected $model = WorksLead::class;

    public function definition(): array
    {
        $observedAt = now();

        return [
            'company_key' => 'name:'.Str::upper(Str::random(12)).'|DE',
            'company_name' => fake()->company(),
            'company_identifier' => null,
            'country_code' => 'DE',
            'first_seen_at' => $observedAt,
            'last_seen_at' => $observedAt,
        ];
    }
}

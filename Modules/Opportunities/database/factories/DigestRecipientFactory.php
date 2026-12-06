<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Models\User;
use Modules\Opportunities\Models\DigestRecipient;

/**
 * @extends Factory<DigestRecipient>
 */
class DigestRecipientFactory extends Factory
{
    protected $model = DigestRecipient::class;

    public function definition(): array
    {
        return [
            'user_id' => null,
            'display_name' => null,
            'delivery_email' => null,
            'is_active' => false,
            'confirmed_at' => null,
            'confirmed_by_user_id' => null,
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'delivery_email' => fake()->unique()->safeEmail(),
            'confirmed_at' => now(),
            'confirmed_by_user_id' => User::factory(),
        ]);
    }

    public function activeConfirmed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'delivery_email' => fake()->unique()->safeEmail(),
            'is_active' => true,
            'confirmed_at' => now(),
            'confirmed_by_user_id' => User::factory(),
        ]);
    }
}

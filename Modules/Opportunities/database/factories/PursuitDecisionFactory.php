<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\PursuitState;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\PursuitDecision;

/**
 * @extends Factory<PursuitDecision>
 */
class PursuitDecisionFactory extends Factory
{
    protected $model = PursuitDecision::class;

    public function definition(): array
    {
        return [
            'opportunity_id' => Opportunity::factory(),
            'state' => PursuitState::Unknown,
            'rationale' => null,
            'evidence_notice_id' => null,
            'evidence_locator' => null,
            'evidence_sha256' => null,
            'actor_user_id' => User::factory(),
            'actor_user_id_snapshot' => fn (array $attributes): mixed => $attributes['actor_user_id'],
            'decided_at' => now(),
        ];
    }

    public function unknown(): static
    {
        return $this->state(fn (array $attributes): array => [
            'state' => PursuitState::Unknown,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'state' => PursuitState::Pending,
        ]);
    }

    public function bid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'state' => PursuitState::Bid,
        ]);
    }

    public function noBid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'state' => PursuitState::NoBid,
        ]);
    }

    public function asActor(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'actor_user_id' => $user->id,
            'actor_user_id_snapshot' => $user->id,
        ]);
    }
}

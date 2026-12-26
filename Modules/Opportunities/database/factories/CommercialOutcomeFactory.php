<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\CommercialOutcomeState;
use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\Opportunity;

/**
 * @extends Factory<CommercialOutcome>
 */
class CommercialOutcomeFactory extends Factory
{
    protected $model = CommercialOutcome::class;

    public function definition(): array
    {
        return [
            'opportunity_id' => Opportunity::factory(),
            'state' => CommercialOutcomeState::Unknown,
            'rationale' => null,
            'evidence_notice_id' => null,
            'evidence_locator' => null,
            'evidence_sha256' => null,
            'actor_user_id' => User::factory(),
            'actor_user_id_snapshot' => fn (array $attributes): mixed => $attributes['actor_user_id'],
            'recorded_at' => now(),
            'outcome_at' => null,
        ];
    }

    public function unknown(): static
    {
        return $this->state(fn (array $attributes): array => [
            'state' => CommercialOutcomeState::Unknown,
            'outcome_at' => null,
        ]);
    }

    public function notYetKnown(): static
    {
        return $this->state(fn (array $attributes): array => [
            'state' => CommercialOutcomeState::NotYetKnown,
            'outcome_at' => null,
        ]);
    }

    public function wonWithEvidence(): static
    {
        return $this->state(fn (array $attributes): array => [
            'state' => CommercialOutcomeState::Won,
            'outcome_at' => now(),
            'evidence_locator' => 'https://example.test/evidence/'.Str::random(10),
        ]);
    }

    public function lostWithEvidence(): static
    {
        return $this->state(fn (array $attributes): array => [
            'state' => CommercialOutcomeState::Lost,
            'outcome_at' => now(),
            'evidence_locator' => 'https://example.test/evidence/'.Str::random(10),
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

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\RelevanceAssessment;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityExposure;

/**
 * @extends Factory<Feedback>
 */
class FeedbackFactory extends Factory
{
    protected $model = Feedback::class;

    public function definition(): array
    {
        return [
            'opportunity_id' => Opportunity::factory(),
            'opportunity_exposure_id' => OpportunityExposure::factory(),
            'assessment' => RelevanceAssessment::Relevant,
            'reason' => fake()->sentence(),
            'actor_user_id' => User::factory(),
            'actor_user_id_snapshot' => fn (array $attributes): mixed => $attributes['actor_user_id'],
            'assessed_at' => now(),
        ];
    }

    public function relevant(): static
    {
        return $this->state(fn (array $attributes): array => [
            'assessment' => RelevanceAssessment::Relevant,
        ]);
    }

    public function irrelevant(): static
    {
        return $this->state(fn (array $attributes): array => [
            'assessment' => RelevanceAssessment::Irrelevant,
        ]);
    }

    public function withoutReason(): static
    {
        return $this->state(fn (array $attributes): array => [
            'reason' => null,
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

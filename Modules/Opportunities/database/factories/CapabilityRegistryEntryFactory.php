<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Opportunities\Enums\CapabilityStatus;
use Modules\Opportunities\Enums\CapabilityVerificationStatus;
use Modules\Opportunities\Models\CapabilityRegistryEntry;

/**
 * @extends Factory<CapabilityRegistryEntry>
 */
class CapabilityRegistryEntryFactory extends Factory
{
    protected $model = CapabilityRegistryEntry::class;

    public function definition(): array
    {
        return [
            'key' => 'capability-'.Str::lower(Str::random(12)),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'status' => CapabilityStatus::Draft,
            'verification_status' => CapabilityVerificationStatus::Unknown,
            'evidence_ref' => null,
            'archived_at' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => CapabilityStatus::Active,
        ]);
    }

    public function verified(string $evidenceRef): static
    {
        return $this->state(fn (array $attributes): array => [
            'verification_status' => CapabilityVerificationStatus::Verified,
            'evidence_ref' => $evidenceRef,
        ]);
    }

    public function partiallyVerified(string $evidenceRef): static
    {
        return $this->state(fn (array $attributes): array => [
            'verification_status' => CapabilityVerificationStatus::PartiallyVerified,
            'evidence_ref' => $evidenceRef,
        ]);
    }

    public function notAvailable(): static
    {
        return $this->state(fn (array $attributes): array => [
            'verification_status' => CapabilityVerificationStatus::NotAvailable,
            'evidence_ref' => null,
        ]);
    }
}

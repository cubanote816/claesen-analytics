<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Opportunities\Enums\CommercialPreferenceDimension;
use Modules\Opportunities\Enums\CommercialPreferenceDisposition;
use Modules\Opportunities\Enums\CommercialPreferenceScope;
use Modules\Opportunities\Enums\CommercialPreferenceValueType;
use Modules\Opportunities\Models\CommercialPreference;
use Modules\Opportunities\Models\OpportunitySource;

/**
 * @extends Factory<CommercialPreference>
 */
class CommercialPreferenceFactory extends Factory
{
    protected $model = CommercialPreference::class;

    public function definition(): array
    {
        return [
            'scope' => CommercialPreferenceScope::Global,
            'opportunity_source_id' => null,
            'dimension' => CommercialPreferenceDimension::GeographyCountry,
            'value_type' => CommercialPreferenceValueType::IsoCountryCode,
            'declared_value' => 'BE',
            'disposition' => CommercialPreferenceDisposition::Preferred,
            'is_active' => false,
            'archived_at' => null,
        ];
    }

    public function global(): static
    {
        return $this->state(fn (array $attributes): array => [
            'scope' => CommercialPreferenceScope::Global,
            'opportunity_source_id' => null,
        ]);
    }

    public function sourceScoped(OpportunitySource $source): static
    {
        return $this->state(fn (array $attributes): array => [
            'scope' => CommercialPreferenceScope::Source,
            'opportunity_source_id' => $source->id,
        ]);
    }

    public function geography(): static
    {
        return $this->state(fn (array $attributes): array => [
            'dimension' => CommercialPreferenceDimension::GeographyCountry,
            'value_type' => CommercialPreferenceValueType::IsoCountryCode,
            'declared_value' => 'BE',
        ]);
    }

    public function category(): static
    {
        return $this->state(fn (array $attributes): array => [
            'dimension' => CommercialPreferenceDimension::ProcurementCategory,
            'value_type' => CommercialPreferenceValueType::InternalCategoryCode,
            'declared_value' => 'outdoor-lighting',
        ]);
    }
}

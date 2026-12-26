<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\CommercialPreferenceDimension;
use Modules\Opportunities\Enums\CommercialPreferenceValueType;
use Modules\Opportunities\Models\CommercialPreference;

/**
 * The only writer for CommercialPreference. Hardcodes dimension/value_type
 * to geography_country/iso_country_code -- the only dimension
 * Scoring/EvaluationInput.php actually reads (procurement_category has no
 * live consumer, see openspec/changes/opportunities-commercial-preference-ui/proposal.md).
 * Validates country shape and duplicate declarations -- including against
 * archived rows, since the DB's own composite unique index does not exempt
 * them either -- ahead of the CHECK/index backstop.
 */
final class CommercialPreferenceService
{
    public function create(User $actor, array $data): CommercialPreference
    {
        $countryCode = $this->assertValidCountryShape($data['declared_value']);
        $this->assertNotAlreadyDeclared($data, $countryCode);

        $isActive = $data['is_active'] ?? false;

        return CommercialPreference::create([
            'scope' => $data['scope'],
            'opportunity_source_id' => $data['opportunity_source_id'] ?? null,
            'dimension' => CommercialPreferenceDimension::GeographyCountry,
            'value_type' => CommercialPreferenceValueType::IsoCountryCode,
            'declared_value' => $countryCode,
            'disposition' => $data['disposition'],
            'is_active' => $isActive,
            'archived_at' => $isActive ? null : now(),
            'created_by_user_id' => $actor->id,
            'created_by_user_id_snapshot' => $actor->id,
            'updated_by_user_id' => $actor->id,
            'updated_by_user_id_snapshot' => $actor->id,
        ]);
    }

    public function update(CommercialPreference $preference, User $actor, array $data): CommercialPreference
    {
        $countryCode = $this->assertValidCountryShape($data['declared_value']);
        $this->assertNotAlreadyDeclared($data, $countryCode, ignoring: $preference);

        $isActive = $data['is_active'] ?? $preference->is_active;

        $preference->fill([
            'scope' => $data['scope'],
            'opportunity_source_id' => $data['opportunity_source_id'] ?? null,
            'declared_value' => $countryCode,
            'disposition' => $data['disposition'],
            'is_active' => $isActive,
            'archived_at' => $isActive ? null : now(),
            'updated_by_user_id' => $actor->id,
            'updated_by_user_id_snapshot' => $actor->id,
        ]);
        $preference->save();

        return $preference;
    }

    public function archive(CommercialPreference $preference, User $actor): CommercialPreference
    {
        $preference->fill([
            'is_active' => false,
            'archived_at' => now(),
            'updated_by_user_id' => $actor->id,
            'updated_by_user_id_snapshot' => $actor->id,
        ])->save();

        return $preference;
    }

    public function activate(CommercialPreference $preference, User $actor): CommercialPreference
    {
        $preference->fill([
            'is_active' => true,
            'archived_at' => null,
            'updated_by_user_id' => $actor->id,
            'updated_by_user_id_snapshot' => $actor->id,
        ])->save();

        return $preference;
    }

    private function assertValidCountryShape(string $value): string
    {
        if (! preg_match('/^[A-Za-z]{2}$/', $value)) {
            throw ValidationException::withMessages([
                'declared_value' => 'The country code must be exactly two letters (ISO alpha-2).',
            ]);
        }

        return strtoupper($value);
    }

    private function assertNotAlreadyDeclared(array $data, string $countryCode, ?CommercialPreference $ignoring = null): void
    {
        $query = CommercialPreference::query()
            ->where('scope', $data['scope'])
            ->where('opportunity_source_id', $data['opportunity_source_id'] ?? null)
            ->where('dimension', CommercialPreferenceDimension::GeographyCountry)
            ->where('value_type', CommercialPreferenceValueType::IsoCountryCode)
            ->where('declared_value', $countryCode)
            ->where('disposition', $data['disposition']);

        if ($ignoring !== null) {
            $query->whereKeyNot($ignoring->getKey());
        }

        $existing = $query->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'declared_value' => "This declaration already exists (record #{$existing->id}, ".
                    ($existing->is_active ? 'active' : 'archived').'). Edit that record instead of creating a new one.',
            ]);
        }
    }
}

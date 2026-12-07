<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Opportunities\Enums\CapabilityVerificationStatus;
use Modules\Opportunities\Models\CapabilityRegistryEntry;

/**
 * CLA-411 (OPP-002) — populates the capability registry once, idempotently,
 * from the reviewed docs/oportunities/Claesen_perfil.docx. Capabilities the
 * profile states explicitly are VERIFIED with a citation; everything the
 * wider project needs but the profile does not confirm is UNKNOWN.
 *
 * Not registered anywhere automatic (no boot, no migration, no root
 * DatabaseSeeder). Invoke explicitly: php artisan db:seed --class=...
 */
class OpportunityCapabilityRegistrySeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->verifiedCapabilities() as $key => [$name, $section]) {
            $this->upsert($key, $name, CapabilityVerificationStatus::Verified, "Claesen_perfil.docx#{$section}");
        }

        foreach ($this->unknownCapabilities() as $key => $name) {
            $this->upsert($key, $name, CapabilityVerificationStatus::Unknown, null);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    private function verifiedCapabilities(): array
    {
        return [
            'sports_field_lighting' => ['Sports field lighting', 'Sports Lighting'],
            'stadium_complex_lighting' => ['Stadium and sports complex lighting', 'Sports Lighting'],
            'led_modernization_retrofit' => ['LED modernization and retrofit', 'LED Modernization and Retrofit'],
            'outdoor_site_lighting' => ['Outdoor and site lighting', 'Outdoor and Industrial Lighting'],
            'industrial_logistics_lighting' => ['Industrial and logistics lighting', 'Outdoor and Industrial Lighting'],
            'floodlighting_systems' => ['Floodlighting systems', 'What We Do'],
            'lighting_masts_structures' => ['Lighting masts and support structures', 'Lighting Masts and Structures'],
            'electrical_panels_distribution' => ['Electrical panels and power distribution', 'Associated Electrical Installations'],
            'cabling_connections' => ['Cabling and electrical connections', 'Associated Electrical Installations'],
            'lighting_control_systems' => ['Lighting control and management systems', 'Associated Electrical Installations'],
            'lighting_engineering' => ['Lighting engineering (studies, calculations, simulations)', 'Lighting Engineering'],
            'testing_commissioning' => ['Testing, commissioning and optimization', 'How We Approach a Project'],
            'maintenance_renovation' => ['Maintenance, repair and renovation', 'Maintenance and Operational Continuity'],
            'turnkey_delivery' => ['Turnkey project delivery', 'Turnkey Projects'],
            'geographic_reach_be_nl_de' => ['Geographic reach: Belgium, Netherlands, Germany', 'Geographic Scope'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function unknownCapabilities(): array
    {
        return [
            'vca_certification' => 'VCA* certification',
            'financial_capacity' => 'Financial capacity / turnover',
            'comparable_references_count' => 'Comparable client references',
            'insurance_policies' => 'Insurance policies',
        ];
    }

    private function upsert(string $key, string $name, CapabilityVerificationStatus $status, ?string $evidenceRef): void
    {
        CapabilityRegistryEntry::updateOrCreate(
            ['key' => $key],
            [
                'name' => $name,
                'verification_status' => $status,
                'evidence_ref' => $evidenceRef,
            ]
        );
    }
}

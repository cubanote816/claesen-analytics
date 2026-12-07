<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Opportunities\Database\Seeders\OpportunityCapabilityRegistrySeeder;
use Modules\Opportunities\Enums\CapabilityVerificationStatus;
use Modules\Opportunities\Models\CapabilityRegistryEntry;
use Tests\TestCase;

/**
 * CLA-411 Work Unit 2 — an idempotent, explicitly-invoked seeder that records
 * Claesen's capabilities from the reviewed technical profile, honestly
 * separating verified capabilities from unproven ones.
 */
class CapabilityRegistrySeedTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFIED_KEYS = [
        'sports_field_lighting',
        'stadium_complex_lighting',
        'led_modernization_retrofit',
        'outdoor_site_lighting',
        'industrial_logistics_lighting',
        'floodlighting_systems',
        'lighting_masts_structures',
        'electrical_panels_distribution',
        'cabling_connections',
        'lighting_control_systems',
        'lighting_engineering',
        'testing_commissioning',
        'maintenance_renovation',
        'turnkey_delivery',
        'geographic_reach_be_nl_de',
    ];

    private const UNKNOWN_KEYS = [
        'vca_certification',
        'financial_capacity',
        'comparable_references_count',
        'insurance_policies',
    ];

    public function test_enabling_the_module_seeds_nothing(): void
    {
        $this->assertSame(0, CapabilityRegistryEntry::count());
    }

    public function test_seed_records_verified_capabilities_with_citations(): void
    {
        (new OpportunityCapabilityRegistrySeeder)->run();

        foreach (self::VERIFIED_KEYS as $key) {
            $entry = CapabilityRegistryEntry::where('key', $key)->first();

            $this->assertNotNull($entry, "Missing verified capability: {$key}");
            $this->assertSame(CapabilityVerificationStatus::Verified, $entry->verification_status);
            $this->assertNotNull($entry->evidence_ref, "Verified capability without evidence: {$key}");
            $this->assertStringContainsString('Claesen_perfil.docx', $entry->evidence_ref);
        }
    }

    public function test_seed_records_unproven_capabilities_as_unknown(): void
    {
        (new OpportunityCapabilityRegistrySeeder)->run();

        foreach (self::UNKNOWN_KEYS as $key) {
            $entry = CapabilityRegistryEntry::where('key', $key)->first();

            $this->assertNotNull($entry, "Missing unknown capability: {$key}");
            $this->assertSame(CapabilityVerificationStatus::Unknown, $entry->verification_status);
            $this->assertNull($entry->evidence_ref, "Unknown capability unexpectedly has evidence: {$key}");
        }
    }

    public function test_seeding_is_idempotent(): void
    {
        (new OpportunityCapabilityRegistrySeeder)->run();
        $firstCount = CapabilityRegistryEntry::count();

        (new OpportunityCapabilityRegistrySeeder)->run();
        $secondCount = CapabilityRegistryEntry::count();

        $this->assertSame($firstCount, $secondCount);

        $keys = CapabilityRegistryEntry::pluck('key');
        $this->assertSame($keys->count(), $keys->unique()->count());
    }

    public function test_no_unproven_capability_is_verified(): void
    {
        (new OpportunityCapabilityRegistrySeeder)->run();

        foreach (self::UNKNOWN_KEYS as $key) {
            $entry = CapabilityRegistryEntry::where('key', $key)->first();

            $this->assertNotSame(CapabilityVerificationStatus::Verified, $entry->verification_status);
            $this->assertNotSame(CapabilityVerificationStatus::PartiallyVerified, $entry->verification_status);
        }
    }

    public function test_seed_contains_exactly_the_expected_number_of_entries(): void
    {
        (new OpportunityCapabilityRegistrySeeder)->run();

        $this->assertSame(
            count(self::VERIFIED_KEYS) + count(self::UNKNOWN_KEYS),
            CapabilityRegistryEntry::count()
        );
    }

    public function test_seeded_content_names_no_real_person(): void
    {
        (new OpportunityCapabilityRegistrySeeder)->run();

        $haystack = CapabilityRegistryEntry::query()
            ->pluck('name')
            ->concat(CapabilityRegistryEntry::pluck('evidence_ref'))
            ->implode(' ');

        foreach (['Bert Bertels', 'Bert Kenis', 'Orelvys'] as $realName) {
            $this->assertStringNotContainsString($realName, $haystack);
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Opportunities\Enums\CapabilityStatus;
use Modules\Opportunities\Enums\CapabilityVerificationStatus;
use Modules\Opportunities\Models\CapabilityRegistryEntry;
use Tests\TestCase;

/**
 * CLA-411 Work Unit 1 — an independent verification/evidence axis on
 * CapabilityRegistryEntry, orthogonal to the CLA-410 lifecycle status.
 */
class CapabilityVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_status_defaults_to_unknown(): void
    {
        $entry = CapabilityRegistryEntry::factory()->create();

        $this->assertSame(CapabilityVerificationStatus::Unknown, $entry->verification_status);
        $this->assertNull($entry->evidence_ref);
    }

    public function test_lifecycle_status_default_is_unaffected(): void
    {
        $entry = CapabilityRegistryEntry::factory()->create();

        $this->assertSame(CapabilityStatus::Draft, $entry->status);
    }

    public function test_verification_status_is_limited_to_known_values(): void
    {
        $this->expectException(QueryException::class);

        DB::table('opportunities_capability_registry_entries')->insert([
            'key' => 'unknown-verification-value',
            'name' => 'Unknown verification value',
            'status' => 'draft',
            'verification_status' => 'PROBABLY',
            'evidence_ref' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_verified_without_evidence_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('opportunities_capability_registry_entries')->insert([
            'key' => 'verified-without-evidence',
            'name' => 'Verified without evidence',
            'status' => 'draft',
            'verification_status' => 'VERIFIED',
            'evidence_ref' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_partially_verified_without_evidence_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('opportunities_capability_registry_entries')->insert([
            'key' => 'partially-verified-without-evidence',
            'name' => 'Partially verified without evidence',
            'status' => 'draft',
            'verification_status' => 'PARTIALLY_VERIFIED',
            'evidence_ref' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_unknown_with_evidence_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('opportunities_capability_registry_entries')->insert([
            'key' => 'unknown-with-evidence',
            'name' => 'Unknown with evidence',
            'status' => 'draft',
            'verification_status' => 'UNKNOWN',
            'evidence_ref' => 'Claesen_perfil.docx#Somewhere',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_not_available_with_evidence_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('opportunities_capability_registry_entries')->insert([
            'key' => 'not-available-with-evidence',
            'name' => 'Not available with evidence',
            'status' => 'draft',
            'verification_status' => 'NOT_AVAILABLE',
            'evidence_ref' => 'Claesen_perfil.docx#Somewhere',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_verified_with_a_citation_is_accepted(): void
    {
        $entry = CapabilityRegistryEntry::factory()->verified('Claesen_perfil.docx#Sports Lighting')->create();

        $this->assertSame(CapabilityVerificationStatus::Verified, $entry->verification_status);
        $this->assertSame('Claesen_perfil.docx#Sports Lighting', $entry->evidence_ref);
    }

    public function test_partially_verified_with_a_citation_is_accepted(): void
    {
        $entry = CapabilityRegistryEntry::factory()->partiallyVerified('Claesen_perfil.docx#Somewhere')->create();

        $this->assertSame(CapabilityVerificationStatus::PartiallyVerified, $entry->verification_status);
        $this->assertSame('Claesen_perfil.docx#Somewhere', $entry->evidence_ref);
    }

    public function test_not_available_without_evidence_is_accepted(): void
    {
        $entry = CapabilityRegistryEntry::factory()->notAvailable()->create();

        $this->assertSame(CapabilityVerificationStatus::NotAvailable, $entry->verification_status);
        $this->assertNull($entry->evidence_ref);
    }
}

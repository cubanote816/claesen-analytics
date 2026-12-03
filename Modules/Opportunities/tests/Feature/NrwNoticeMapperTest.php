<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\NrwNoticeMapper;
use Tests\TestCase;
use ZipArchive;

/**
 * CLA-441 Work Unit 2 — NrwNoticeMapper reads the real evergabe.nrw.de
 * opendata ZIP batch, recognizes both real notice formats (NOTICE_NAT and
 * UBL eForms-DE), filters client-side by TedCpvScope (this endpoint accepts
 * no server-side query), and maps only in-scope notices into the CLA-410
 * foundation. Never persists raw XML. Idempotent on re-run.
 */
class NrwNoticeMapperTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__.'/../Fixtures/nrw/open-data-batch.zip';

    private function source(): OpportunitySource
    {
        return OpportunitySource::firstOrCreate(
            ['namespace' => 'nrw'],
            ['name' => 'Vergabemarktplatz NRW', 'is_enabled' => true]
        );
    }

    private function fixtureBytes(): string
    {
        return file_get_contents(self::FIXTURE);
    }

    public function test_it_creates_exactly_the_three_in_scope_notices(): void
    {
        (new NrwNoticeMapper($this->source()))->mapBatch($this->fixtureBytes());

        $this->assertSame(3, Opportunity::count());
        $this->assertSame(3, OpportunityNotice::count());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'CXS0YYWYT1RBP78Z')->exists());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'CXPNYEKD2KZ')->exists());
        $this->assertTrue(OpportunityNotice::where('external_notice_id', 'CXPNY6AD2JR')->exists());
    }

    public function test_the_open_notice_nat_notice_maps_with_real_fields(): void
    {
        (new NrwNoticeMapper($this->source()))->mapBatch($this->fixtureBytes());

        $notice = OpportunityNotice::where('external_notice_id', 'CXS0YYWYT1RBP78Z')->firstOrFail();

        $this->assertSame('UzK, Geb. 130, AWR, Elektroarbeiten', $notice->title);
        $this->assertSame(OpportunityStatus::Active, $notice->normalized_status);
        $this->assertSame('DE', $notice->country_code);
        $this->assertEqualsCanonicalizing(['45311200-2', '45315600-4', '45311000-0'], $notice->cpv_codes);
        $this->assertSame(
            'https://www.evergabe.nrw.de/VMPSatellite/notice/CXS0YYWYT1RBP78Z',
            $notice->evidence_locator,
        );
        $this->assertTrue(
            $notice->submission_deadline_at->equalTo(
                CarbonImmutable::parse('2026-10-13 10:00:00', 'Europe/Berlin')
            )
        );
        $this->assertSame('Universität zu Köln Vergabestelle Bau', $notice->buyer->display_name);
    }

    public function test_the_awarded_notice_nat_notice_maps_as_complete(): void
    {
        (new NrwNoticeMapper($this->source()))->mapBatch($this->fixtureBytes());

        $notice = OpportunityNotice::where('external_notice_id', 'CXPNYEKD2KZ')->firstOrFail();

        $this->assertSame(OpportunityStatus::Complete, $notice->normalized_status);
        $this->assertNull($notice->submission_deadline_at);
        $this->assertSame(
            'https://www.evergabe.nrw.de/VMPSatellite/notice/CXPNYEKD2KZ',
            $notice->evidence_locator,
        );
    }

    /**
     * CXPNY6AD2JR (the UBL PriorInformationNotice fixture) is deliberately
     * NOT in this list: it is a large multi-trade renovation PIN whose real,
     * full CPV list (verified: 57 codes) includes 45310000 (general
     * electrical installation work), genuinely inside TedCpvScope -- see
     * test_the_prior_information_notice_maps_as_active() below.
     */
    public function test_out_of_scope_cpv_notices_are_never_persisted(): void
    {
        (new NrwNoticeMapper($this->source()))->mapBatch($this->fixtureBytes());

        foreach (['CXPNY0QD22X', 'CXPNY0QD2WP', 'CXPNY03D220'] as $outOfScopeId) {
            $this->assertFalse(
                OpportunityNotice::where('external_notice_id', $outOfScopeId)->exists(),
                "Expected {$outOfScopeId} to be filtered out by CPV scope.",
            );
        }
    }

    public function test_the_prior_information_notice_maps_as_active(): void
    {
        (new NrwNoticeMapper($this->source()))->mapBatch($this->fixtureBytes());

        $notice = OpportunityNotice::where('external_notice_id', 'CXPNY6AD2JR')->firstOrFail();

        $this->assertSame(OpportunityStatus::Active, $notice->normalized_status);
        // UBL's own Country/IdentificationCode is ISO 3166-1 alpha-3 ("DEU"),
        // unlike NOTICE_NAT's alpha-2 ("DE") -- this source alone publishes
        // both formats. Since CLA-583 both paths normalise to alpha-2 at
        // ingestion, so the scoring rules see one canonical format.
        $this->assertSame('DE', $notice->country_code);
        $this->assertContains('45310000', $notice->cpv_codes);
        $this->assertNull($notice->submission_deadline_at);
        $this->assertSame(
            'https://www.evergabe.nrw.de/VMPSatellite/notice/CXPNY6AD2JR',
            $notice->evidence_locator,
        );
    }

    public function test_the_batch_manifest_is_skipped_without_raising(): void
    {
        (new NrwNoticeMapper($this->source()))->mapBatch($this->fixtureBytes());

        $this->assertFalse(OpportunityNotice::where('external_notice_id', 'index')->exists());
    }

    public function test_reprocessing_the_same_batch_does_not_duplicate_anything(): void
    {
        $mapper = new NrwNoticeMapper($this->source());

        $mapper->mapBatch($this->fixtureBytes());
        $mapper->mapBatch($this->fixtureBytes());

        $this->assertSame(3, Opportunity::count());
        $this->assertSame(3, OpportunityNotice::count());
    }

    public function test_no_raw_payload_column_exists_on_notices_or_opportunities(): void
    {
        (new NrwNoticeMapper($this->source()))->mapBatch($this->fixtureBytes());

        foreach (['opportunities_opportunities', 'opportunities_notices'] as $table) {
            $columns = collect(DB::select("SHOW COLUMNS FROM {$table}"))->pluck('Field');

            foreach (['raw_payload', 'payload', 'raw_response', 'raw_json', 'raw_xml'] as $forbidden) {
                $this->assertFalse($columns->contains($forbidden), "{$table} unexpectedly has a {$forbidden} column");
            }
        }
    }

    public function test_a_malformed_entry_does_not_lose_the_rest_of_the_batch(): void
    {
        $corruptedZipPath = tempnam(sys_get_temp_dir(), 'nrw-corrupted-');
        copy(self::FIXTURE, $corruptedZipPath);

        $zip = new ZipArchive;
        $zip->open($corruptedZipPath);
        $zip->addFromString('CXBROKEN0000000.xml', '<this is not valid xml');
        $zip->close();

        (new NrwNoticeMapper($this->source()))->mapBatch(file_get_contents($corruptedZipPath));

        unlink($corruptedZipPath);

        $this->assertSame(3, Opportunity::count());
        $this->assertSame(3, OpportunityNotice::count());
    }
}

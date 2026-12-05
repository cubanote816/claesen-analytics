<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Opportunities\Models\DigestRecipient;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Tests\TestCase;

/**
 * CLA-410 Work Unit 7 — the six Opportunities migrations must be reversible
 * in dependency order without touching unrelated schema/data, and Opportunities
 * schema must stay locally owned (no CAFCA/SQL Server surface).
 */
class MigrationOwnershipTest extends TestCase
{
    private const MIGRATION_PATH = __DIR__.'/../../database/migrations';

    private const OPPORTUNITIES_TABLES = [
        'opportunities_sources',
        'opportunities_opportunities',
        'opportunities_buyers',
        'opportunities_notices',
        'opportunities_lots',
        'opportunities_lot_revisions',
        'opportunities_exposures',
        'opportunities_feedback',
        'opportunities_pursuit_decisions',
        'opportunities_commercial_outcomes',
        'opportunities_capability_registry_entries',
        'opportunities_commercial_preferences',
        'opportunities_digest_recipients',
        'opportunities_scoring_parameters',
        'opportunities_cost_assessments',
        'opportunities_notice_extractions',
        'opportunities_evaluations',
        'opportunities_digest_deliveries',
        'opportunities_notice_terms',
        'opportunities_document_manifests',
        'opportunities_works_awards',
        'opportunities_notice_accreditations',
        'opportunities_notice_ted_references',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('opportunities_sources')) {
            Artisan::call('migrate', ['--force' => true]);
        }
    }

    /**
     * @return list<string>
     */
    private function migrationFiles(): array
    {
        $files = glob(self::MIGRATION_PATH.'/*.php');
        sort($files);

        return $files;
    }

    public function test_all_opportunities_tables_exist_after_migration(): void
    {
        foreach (self::OPPORTUNITIES_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }
    }

    public function test_reversing_only_opportunities_migrations_leaves_unrelated_schema_and_data_untouched(): void
    {
        Schema::create('zzz_migration_ownership_sentinel', function ($table) {
            $table->id();
            $table->string('label');
        });
        DB::table('zzz_migration_ownership_sentinel')->insert(['label' => 'unrelated-sentinel-row']);

        $usersCountBefore = DB::table('users')->count();

        $files = $this->migrationFiles();
        // CLA-747 added the axis-weights data migration (the 26th); CLA-750 the
        // notice accreditations table (the 27th).
        // CLA-753 added the TED references table (the 28th).
        $this->assertCount(28, $files, 'Expected exactly twenty-eight Opportunities migration files.');

        try {
            foreach (array_reverse($files) as $path) {
                $migration = require $path;
                $migration->down();
            }

            foreach (self::OPPORTUNITIES_TABLES as $table) {
                $this->assertFalse(Schema::hasTable($table), "Table survived rollback: {$table}");
            }

            $this->assertTrue(Schema::hasTable('zzz_migration_ownership_sentinel'));
            $this->assertSame(1, DB::table('zzz_migration_ownership_sentinel')->count());
            $this->assertSame('unrelated-sentinel-row', DB::table('zzz_migration_ownership_sentinel')->value('label'));

            $this->assertTrue(Schema::hasTable('users'));
            $this->assertSame($usersCountBefore, DB::table('users')->count());
        } finally {
            foreach ($files as $path) {
                $migration = require $path;
                $migration->up();
            }
            Schema::dropIfExists('zzz_migration_ownership_sentinel');
        }

        foreach (self::OPPORTUNITIES_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table not restored after re-apply: {$table}");
        }
    }

    public function test_the_country_backfill_normalises_legacy_alpha_3_rows_only(): void
    {
        // This class deliberately does not use RefreshDatabase (it rolls
        // migrations back and forward for real), so this test must clean up
        // after itself or it leaks a 'ted' source and stray notices into
        // every later test in the run.
        DB::beginTransaction();

        try {
            $source = OpportunitySource::factory()->create(['namespace' => 'ted']);
            $opportunity = Opportunity::factory()->for($source, 'source')->create();

            $legacy = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)
                ->create(['country_code' => 'DEU']);
            $alreadyAlpha2 = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)
                ->create(['country_code' => 'NL']);
            $unmappable = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)
                ->create(['country_code' => 'XYZ']);

            $migration = require self::MIGRATION_PATH.'/2026_09_26_100000_normalise_notice_country_codes_to_alpha2.php';
            $migration->up();

            $read = static fn (int $id): ?string => DB::table('opportunities_notices')->where('id', $id)->value('country_code');

            $this->assertSame('DE', trim((string) $read($legacy->id)));
            $this->assertSame('NL', trim((string) $read($alreadyAlpha2->id)));
            // Unmappable degrades exactly as at ingestion: untouched, never
            // nulled or guessed.
            $this->assertSame('XYZ', trim((string) $read($unmappable->id)));
        } finally {
            DB::rollBack();
        }
    }

    public function test_all_foreign_keys_from_opportunities_tables_target_only_opportunities_or_users(): void
    {
        $placeholders = implode(',', array_fill(0, count(self::OPPORTUNITIES_TABLES), '?'));

        $rows = DB::select(
            "SELECT TABLE_NAME, REFERENCED_TABLE_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ({$placeholders})
               AND REFERENCED_TABLE_NAME IS NOT NULL",
            self::OPPORTUNITIES_TABLES
        );

        $this->assertNotEmpty($rows, 'Expected at least one foreign key across Opportunities tables.');

        foreach ($rows as $row) {
            $referenced = $row->REFERENCED_TABLE_NAME;

            $this->assertTrue(
                $referenced === 'users' || str_starts_with($referenced, 'opportunities_'),
                "Unexpected foreign key target outside Opportunities/users: {$referenced} (from {$row->TABLE_NAME})"
            );
        }
    }

    public function test_no_opportunities_migration_references_cafca_or_a_non_default_connection(): void
    {
        foreach ($this->migrationFiles() as $path) {
            $contents = file_get_contents($path);

            $this->assertStringNotContainsString('sqlsrv', $contents);
            $this->assertStringNotContainsString('Cafca', $contents);
            $this->assertStringNotContainsString('->connection(', $contents);
        }
    }

    public function test_seeding_the_application_creates_zero_digest_recipients(): void
    {
        DB::beginTransaction();

        try {
            Artisan::call('db:seed', ['--force' => true]);

            $this->assertSame(0, DigestRecipient::count());
        } finally {
            DB::rollBack();
        }
    }
}

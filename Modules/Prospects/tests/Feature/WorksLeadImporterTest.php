<?php

declare(strict_types=1);

namespace Modules\Prospects\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\WorksAward;
use Modules\Prospects\Models\WorksLead;
use Modules\Prospects\Models\WorksLeadProject;
use Modules\Prospects\Services\WorksLeadImporter;
use Tests\TestCase;

/**
 * CLA-612 (OPP-022) — the bridge between the works awards the connector marked
 * and the leads they produce.
 */
class WorksLeadImporterTest extends TestCase
{
    use RefreshDatabase;

    private function markedNotice(string $publication, string $winner, array $overrides = []): OpportunityNotice
    {
        // firstOrCreate: the namespace is unique, and a test that marks two
        // awards would otherwise collide on the second one.
        $source = OpportunitySource::firstOrCreate(
            ['namespace' => 'ted'],
            ['name' => 'TED (Tenders Electronic Daily)', 'is_enabled' => true],
        );
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        $notice = OpportunityNotice::factory()
            ->for($source, 'source')
            ->for($opportunity)
            ->create(array_merge([
                'external_notice_id' => $publication,
                'winner_name' => $winner,
                'winner_identifier' => 'DE293317752',
                'country_code' => 'DE',
                'title' => 'Neubau einer zweizügigen Grundschule',
                'normalized_status' => OpportunityStatus::Complete,
                'value_amount' => '125298348.0000',
                'value_currency' => 'EUR',
                'published_at' => now()->subDays(10),
                'observed_at' => now(),
            ], $overrides));

        WorksAward::create([
            'opportunity_notice_id' => $notice->id,
            'observed_at' => now(),
        ]);

        return $notice;
    }

    public function test_it_builds_a_lead_from_a_marked_works_award(): void
    {
        $this->markedNotice('417413-2026', 'VORNDRAN Metallbau GmbH & Co. KG');

        $result = app(WorksLeadImporter::class)->import();

        $this->assertSame(['leads' => 1, 'skipped_without_winner' => 0], $result);
        $this->assertSame(1, WorksLead::count());

        $lead = WorksLead::first();
        $this->assertSame('VORNDRAN Metallbau GmbH & Co. KG', $lead->company_name);
        $this->assertSame('id:DE293317752', $lead->company_key);
        $this->assertSame(1, $lead->projects()->count());
        $this->assertSame('417413-2026', $lead->projects()->first()->publication_number);
    }

    public function test_an_unmarked_notice_produces_no_lead(): void
    {
        // A lighting award: its winner is a competitor, not a client. Nothing
        // marked it, so nothing is built from it — no CPV guessing involved.
        $source = OpportunitySource::factory()->create(['namespace' => 'ted']);
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'winner_name' => 'illerelektro GmbH',
        ]);

        $result = app(WorksLeadImporter::class)->import();

        $this->assertSame(0, $result['leads']);
        $this->assertSame(0, WorksLead::count());
    }

    public function test_an_award_without_a_published_winner_is_counted_and_skipped(): void
    {
        $this->markedNotice('417413-2026', 'VORNDRAN Metallbau GmbH & Co. KG');
        $this->markedNotice('418000-2026', 'placeholder', ['winner_name' => null]);

        $result = app(WorksLeadImporter::class)->import();

        $this->assertSame(1, $result['leads']);
        $this->assertSame(1, $result['skipped_without_winner']);
        $this->assertSame(1, WorksLead::count());
        $this->assertSame(1, WorksLeadProject::count());
    }

    public function test_importing_twice_does_not_duplicate_leads_or_projects(): void
    {
        $this->markedNotice('417413-2026', 'VORNDRAN Metallbau GmbH & Co. KG');

        app(WorksLeadImporter::class)->import();
        app(WorksLeadImporter::class)->import();

        $this->assertSame(1, WorksLead::count());
        $this->assertSame(1, WorksLeadProject::count());
    }

    public function test_two_awards_from_one_company_are_grouped_under_a_single_lead(): void
    {
        $this->markedNotice('417413-2026', 'VORNDRAN Metallbau GmbH & Co. KG');
        $this->markedNotice('417336-2026', 'VORNDRAN Metallbau GmbH & Co. KG', [
            'winner_identifier' => 'USt.-ID-Nr.: DE 293 317 752',
        ]);

        app(WorksLeadImporter::class)->import();

        $this->assertSame(1, WorksLead::count());
        $this->assertSame(2, WorksLeadProject::count());
        $this->assertSame(2, WorksLead::first()->projects()->count());
    }
}

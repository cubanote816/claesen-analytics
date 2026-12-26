<?php

declare(strict_types=1);

namespace Modules\Prospects\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Models\WorksAward;
use Modules\Prospects\Models\WorksLead;
use Modules\Prospects\Models\WorksLeadProject;
use Tests\TestCase;

/**
 * CLA-622 (OPP-031) — the step that was missing from the chain.
 *
 * `WorksLeadImporter` has existed since CLA-612 and nothing called it: the
 * ingestion marked award notices as works awards and stopped, so fetching awards
 * never produced a lead. Every lead in dev was imported by hand, and a schedule
 * that only fetches cannot fill a call list.
 */
class ImportWorksLeadsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function awardWithWinner(string $publicationNumber = '417336-2026', string $winner = 'Josef Neite GmbH'): WorksAward
    {
        // `firstOrCreate`: the namespace is unique, and a test that marks two
        // awards would otherwise collide on the second one. The notice needs its
        // own source and opportunity too — a bare `OpportunityNotice::factory()`
        // pairs ids that a composite foreign key rejects.
        $source = OpportunitySource::firstOrCreate(
            ['namespace' => 'ted'],
            ['name' => 'TED (Tenders Electronic Daily)', 'is_enabled' => true],
        );
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        $notice = OpportunityNotice::factory()
            ->for($source, 'source')
            ->for($opportunity)
            ->create([
                'external_notice_id' => $publicationNumber,
                'winner_name' => $winner,
                'winner_identifier' => '5363 Paderborn',
                'country_code' => 'DE',
                'title' => 'Neubau einer zweizügigen Grundschule',
                'published_at' => now()->subDays(10),
                'observed_at' => now(),
            ]);

        return WorksAward::create([
            'opportunity_notice_id' => $notice->id,
            'observed_at' => now(),
        ]);
    }

    public function test_it_turns_marked_awards_into_leads(): void
    {
        $this->awardWithWinner();

        $this->artisan('prospects:import-works-leads')
            ->expectsOutputToContain('Works leads imported: 1')
            ->assertSuccessful();

        $this->assertSame(1, WorksLead::count());
        $this->assertSame('Josef Neite GmbH', WorksLead::firstOrFail()->company_name);
    }

    public function test_it_counts_the_awards_that_published_no_winner_instead_of_hiding_them(): void
    {
        // Measured at ~13% of award notices (CLA-606, CLA-607): TED simply does
        // not always publish a winner.
        $this->awardWithWinner('111111-2026');
        $this->awardWithWinner('222222-2026', 'no-publicado');

        OpportunityNotice::where('external_notice_id', '222222-2026')->update(['winner_name' => null]);

        $this->artisan('prospects:import-works-leads')
            ->expectsOutputToContain('skipped, no published winner: 1')
            ->assertSuccessful();

        $this->assertSame(1, WorksLead::count());
    }

    public function test_running_it_again_does_not_build_the_same_lead_twice(): void
    {
        // The schedule runs it every day on the same window, so the second run
        // has to be cheap and boring: an award that already produced a lead is
        // skipped rather than re-recorded.
        $this->awardWithWinner();

        $this->artisan('prospects:import-works-leads')->assertSuccessful();
        $this->artisan('prospects:import-works-leads')
            ->expectsOutputToContain('Works leads imported: 0')
            ->assertSuccessful();

        $this->assertSame(1, WorksLead::count());
        $this->assertSame(1, WorksLeadProject::count());
    }

    public function test_it_does_nothing_when_nothing_was_marked(): void
    {
        $this->artisan('prospects:import-works-leads')
            ->expectsOutputToContain('Works leads imported: 0')
            ->assertSuccessful();

        $this->assertSame(0, WorksLead::count());
    }
}

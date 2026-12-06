<?php

declare(strict_types=1);

namespace Modules\Prospects\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Prospects\Models\WorksLead;
use Modules\Prospects\Models\WorksLeadProject;
use Modules\Prospects\Services\WorksLeadRegistry;
use Modules\Prospects\Support\WorksAwardFacts;
use Tests\TestCase;

/**
 * CLA-612 (OPP-022) — recording awarded contracts as leads, grouped by the
 * company that won them.
 *
 * The facts here mirror real awards (VORNDRAN, Ramboll, the "Neubau Rathaus"
 * family) rather than invented ones, because the identity rules were derived
 * from what real payloads actually look like.
 */
class WorksLeadRegistryTest extends TestCase
{
    use RefreshDatabase;

    private function registry(): WorksLeadRegistry
    {
        return new WorksLeadRegistry;
    }

    private function facts(string $publicationNumber, string $winner, array $overrides = []): WorksAwardFacts
    {
        return new WorksAwardFacts(...array_merge([
            'publicationNumber' => $publicationNumber,
            'winnerName' => $winner,
            'winnerIdentifier' => 'DE293317752',
            'countryCode' => 'DE',
            'title' => 'Neubau einer zweizügigen Grundschule',
            'buyerName' => 'Stadt Hagen',
            'valueAmount' => '125298348.0000',
            'valueCurrency' => 'EUR',
            'publishedAt' => now()->subDays(10),
            'cpvCodes' => ['45210000'],
            'observedAt' => now(),
        ], $overrides));
    }

    public function test_recording_an_award_creates_the_lead_and_its_project(): void
    {
        $lead = $this->registry()->record($this->facts('417413-2026', 'VORNDRAN Metallbau GmbH & Co. KG'));

        $this->assertSame(1, WorksLead::count());
        $this->assertSame('VORNDRAN Metallbau GmbH & Co. KG', $lead->company_name);
        $this->assertSame('DE293317752', $lead->company_identifier);
        $this->assertSame('id:DE293317752', $lead->company_key);
        $this->assertSame('DE', $lead->country_code);

        $this->assertSame(1, $lead->projects()->count());
        $project = $lead->projects()->first();
        $this->assertSame('417413-2026', $project->publication_number);
        $this->assertSame('Stadt Hagen', $project->buyer_name);
        $this->assertSame('125298348.0000', $project->value_amount);
        $this->assertSame(['45210000'], $project->cpv_codes);
    }

    public function test_recording_the_same_award_twice_does_not_duplicate_anything(): void
    {
        $first = $this->registry()->record($this->facts('417413-2026', 'VORNDRAN Metallbau GmbH & Co. KG', [
            'observedAt' => now()->subDay(),
        ]));
        $firstSeen = $first->first_seen_at;

        $second = $this->registry()->record($this->facts('417413-2026', 'VORNDRAN Metallbau GmbH & Co. KG'));

        $this->assertSame(1, WorksLead::count());
        $this->assertSame(1, WorksLeadProject::count());
        $this->assertTrue($firstSeen->equalTo($second->fresh()->first_seen_at), 'first_seen_at must not move');
        $this->assertTrue($second->fresh()->last_seen_at->greaterThan($firstSeen), 'last_seen_at must move');
    }

    public function test_two_awards_of_the_same_company_become_one_lead_with_two_projects(): void
    {
        $this->registry()->record($this->facts('417413-2026', 'VORNDRAN Metallbau GmbH & Co. KG'));
        // Same company, different spelling of the identifier field.
        $this->registry()->record($this->facts('419360-2026', 'VORNDRAN Metallbau GmbH & Co. KG', [
            'winnerIdentifier' => 'USt.-ID-Nr.: DE 293 317 752',
        ]));

        $this->assertSame(1, WorksLead::count());
        $this->assertSame(2, WorksLeadProject::count());
        $this->assertSame(2, WorksLead::first()->projects()->count());
    }

    public function test_two_different_companies_stay_two_leads(): void
    {
        $this->registry()->record($this->facts('417413-2026', 'VORNDRAN Metallbau GmbH & Co. KG'));
        $this->registry()->record($this->facts('419360-2026', 'Ramboll Deutschland GmbH', [
            'winnerIdentifier' => 'DE815357197',
        ]));

        $this->assertSame(2, WorksLead::count());
        $this->assertSame(2, WorksLeadProject::count());
    }

    public function test_the_same_number_in_two_countries_does_not_share_a_lead(): void
    {
        $this->registry()->record($this->facts('1-2026', 'Acme', ['winnerIdentifier' => '24913230538', 'countryCode' => 'DE']));
        $this->registry()->record($this->facts('2-2026', 'Acme', ['winnerIdentifier' => '24913230538', 'countryCode' => 'FR']));

        $this->assertSame(2, WorksLead::count());
    }

    public function test_companies_that_published_no_identifier_are_grouped_by_name_not_by_the_sentinel(): void
    {
        // The trap this exists to prevent: both companies answered
        // "keine Angabe", which must not become a shared identity.
        $this->registry()->record($this->facts('1-2026', 'Alpha Bau GmbH', ['winnerIdentifier' => 'keine Angabe']));
        $this->registry()->record($this->facts('2-2026', 'Beta Bau GmbH', ['winnerIdentifier' => 'keine Angabe']));

        $this->assertSame(2, WorksLead::count());
        $this->assertNull(WorksLead::first()->company_identifier);
    }

    public function test_an_award_already_recorded_is_not_duplicated_even_under_another_lead(): void
    {
        $existing = WorksLead::factory()->create(['company_key' => 'name:OTRO|DE']);
        WorksLeadProject::factory()->create([
            'works_lead_id' => $existing->id,
            'publication_number' => '417413-2026',
        ]);

        $this->registry()->record($this->facts('417413-2026', 'VORNDRAN Metallbau GmbH & Co. KG'));

        $this->assertSame(1, WorksLeadProject::where('publication_number', '417413-2026')->count());
        $this->assertSame(2, WorksLead::count());
    }
}

<?php

declare(strict_types=1);

namespace Modules\Prospects\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Core\Models\User;
use Modules\Prospects\Models\Prospect;
use Modules\Prospects\Models\ProspectLocation;
use Modules\Prospects\Models\WorksLead;
use Modules\Prospects\Models\WorksLeadProject;
use Modules\Prospects\Models\WorksLeadPromotion;
use Modules\Prospects\Services\WorksLeadPromoter;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-615 (OPP-025) — promoting a lead into the CRM.
 *
 * The XML used here is the real award 417336-2026, so this exercises the whole
 * chain: promotion → eForms fetch → winner resolution → prospect and contact.
 */
class WorksLeadPromoterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The real award XML lives in Opportunities' fixtures, and is referenced
     * from here rather than copied. Duplicating 24 KB of real payload to avoid a
     * relative path would create two copies of the same evidence that can drift;
     * the module that owns eForms owns the fixture.
     */
    private const FIXTURE = __DIR__.'/../../../Opportunities/tests/Fixtures/ted/eforms-award-417336-2026.xml';

    private function fakeAwardXml(): void
    {
        Http::fake([
            'ted.europa.eu/*' => Http::response((string) file_get_contents(self::FIXTURE), 200),
        ]);
    }

    private function leadWithAward(string $company = 'Josef Neite GmbH'): WorksLead
    {
        $lead = WorksLead::factory()->create([
            'company_name' => $company,
            'company_key' => 'name:'.mb_strtoupper($company).'|DE',
            'country_code' => 'DE',
            'company_identifier' => '5363 Paderborn',
        ]);

        WorksLeadProject::factory()->create([
            'works_lead_id' => $lead->id,
            'publication_number' => '417336-2026',
            'title' => 'Carpentry installation work – Kita Prentzelweg',
            'buyer_name' => 'Stadt Hagen',
            'published_at' => now()->subDays(10),
        ]);

        return $lead;
    }

    public function test_promoting_creates_the_prospect_with_the_published_contact(): void
    {
        $this->fakeAwardXml();
        $lead = $this->leadWithAward();
        $actor = User::factory()->create();

        $promotion = app(WorksLeadPromoter::class)->promote($lead, $actor);

        $prospect = Prospect::findOrFail($promotion->prospect_id);
        $this->assertSame('Josef Neite GmbH', $prospect->name);
        $this->assertSame('works_company', $prospect->type);
        $this->assertSame('DE', $prospect->country_code);
        $this->assertNull($prospect->region_id, 'A German company has no Belgian province.');
        $this->assertNull($prospect->federation);
        // CLA-621 (OPP-030) — the email goes out in the prospect's language, and
        // the fallback for a missing one is Dutch.
        $this->assertSame('de', $prospect->language);

        $location = ProspectLocation::where('prospect_id', $prospect->id)->firstOrFail();
        $this->assertSame('e.ruppertz@neite-gmbh.de', $location->email);
        $this->assertSame('02943 9717-0', $location->phone);
        $this->assertSame('Holzweg 14, 59597 Erwitte', $location->address);

        $this->assertSame('417336-2026', $promotion->publication_number);
        $this->assertSame($actor->id, $promotion->promoted_by_user_id);
        $this->assertNotNull($promotion->xml_observed_at);
    }

    public function test_the_chosen_language_wins_over_the_country(): void
    {
        // The promotion form pre-fills the language the country implies and the
        // person can change it — a Belgian company could be either language, and
        // a country's default can simply be wrong for a particular company.
        $this->fakeAwardXml();
        $lead = $this->leadWithAward();

        $promotion = app(WorksLeadPromoter::class)->promote($lead, null, 'fr');

        $this->assertSame('fr', Prospect::findOrFail($promotion->prospect_id)->language);
    }

    public function test_an_unknown_language_falls_back_to_the_country(): void
    {
        // `Prospect::language` is a two-character column with no constraint, so
        // nothing stops a bad value from being written except this.
        $this->fakeAwardXml();
        $lead = $this->leadWithAward();

        $promotion = app(WorksLeadPromoter::class)->promote($lead, null, 'xx');

        $this->assertSame('de', Prospect::findOrFail($promotion->prospect_id)->language);
    }

    public function test_the_promotion_record_says_where_the_contact_came_from(): void
    {
        // This is the evidence the legitimate-interest test asks for: which
        // award, when the source was read, and who decided.
        $this->fakeAwardXml();
        $lead = $this->leadWithAward();
        $actor = User::factory()->create();

        $promotion = app(WorksLeadPromoter::class)->promote($lead, $actor);

        $this->assertSame($lead->id, $promotion->lead->id);
        $this->assertSame($actor->id, $promotion->promotedBy->id);
        $this->assertSame('417336-2026', $promotion->publication_number);
    }

    public function test_promoting_twice_does_not_create_a_second_prospect(): void
    {
        $this->fakeAwardXml();
        $lead = $this->leadWithAward();

        $first = app(WorksLeadPromoter::class)->promote($lead);
        $second = app(WorksLeadPromoter::class)->promote($lead);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Prospect::count());
        $this->assertSame(1, ProspectLocation::count());
        $this->assertSame(1, WorksLeadPromotion::count());
    }

    public function test_a_lead_with_no_published_contact_is_not_promoted(): void
    {
        // 'Somebody Else GmbH' never wins a party in that notice, so the hint
        // matches nothing and the parser refuses to hand back another company's
        // contact. Nothing may be written.
        $this->fakeAwardXml();
        $lead = $this->leadWithAward('Somebody Else GmbH');

        $this->expectException(RuntimeException::class);

        try {
            app(WorksLeadPromoter::class)->promote($lead);
        } finally {
            $this->assertSame(0, Prospect::count());
            $this->assertSame(0, WorksLeadPromotion::count());
        }
    }

    public function test_a_lead_with_no_awards_is_not_promoted(): void
    {
        Http::fake();
        $lead = WorksLead::factory()->create(['company_name' => 'Nobody Ltd']);

        $this->expectException(RuntimeException::class);

        try {
            app(WorksLeadPromoter::class)->promote($lead);
        } finally {
            $this->assertSame(0, Prospect::count());
            Http::assertNothingSent();
        }
    }

    public function test_a_failing_award_does_not_block_a_later_one(): void
    {
        // The newest award 404s; the older one resolves. Newest-first ordering
        // must not turn one unreadable notice into a lost lead.
        Http::fake([
            'ted.europa.eu/en/notice/999999-2026/xml' => Http::response('not found', 404),
            'ted.europa.eu/*' => Http::response((string) file_get_contents(self::FIXTURE), 200),
        ]);

        $lead = $this->leadWithAward();
        WorksLeadProject::factory()->create([
            'works_lead_id' => $lead->id,
            'publication_number' => '999999-2026',
            'published_at' => now(),
        ]);

        $promotion = app(WorksLeadPromoter::class)->promote($lead);

        $this->assertSame('417336-2026', $promotion->publication_number);
        $this->assertSame(1, Prospect::count());
    }
}

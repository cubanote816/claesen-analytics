<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\BosaPublicationMapper;
use Modules\Opportunities\Support\WinnerContact;
use Tests\TestCase;

/**
 * CLA-727 — BosaPublicationMapper against the real (redacted) search fixture.
 */
class BosaPublicationMapperTest extends TestCase
{
    use RefreshDatabase;

    private BosaPublicationMapper $mapper;

    private OpportunitySource $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = OpportunitySource::create(['namespace' => 'bosa', 'name' => 'BOSA e-Procurement (demo)', 'is_enabled' => true]);
        $this->mapper = new BosaPublicationMapper($this->source);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function publication(int $index): array
    {
        return json_decode(file_get_contents(__DIR__.'/../Fixtures/bosa/search-page.json'), true)['publications'][$index];
    }

    public function test_it_maps_the_national_award_publication(): void
    {
        $notice = $this->mapper->map($this->publication(1));

        $this->assertSame('Ledverlichting voor 4 voetballocaties', $notice->title);
        $this->assertSame('PPP01P-2958/6414/2026-646_006', $notice->external_notice_id);
        $this->assertSame('E4', $notice->source_status);
        $this->assertSame(OpportunityStatus::Complete, $notice->normalized_status);
        $this->assertSame('BE', $notice->country_code);
        $this->assertSame(['31527200'], $notice->cpv_codes);
        $this->assertNull($notice->submission_deadline_at);
        $this->assertNull($notice->value_amount);
        $this->assertSame('2026-09-28', $notice->published_at->format('Y-m-d'));
        $this->assertSame(
            'https://www.publicprocurement.be/publication-workspaces/e27193a2-b24e-426c-83df-2712cc328da9/general',
            $notice->evidence_locator
        );

        $buyer = Buyer::first();
        $this->assertSame($buyer->id, $notice->buyer_id);
        $this->assertSame('223', $buyer->external_buyer_id);
        $this->assertSame('Sint-Pieters-Leeuw', $buyer->display_name);
        $this->assertSame('dd891fc1-b72f-4e40-b3ad-4618c7f35691', $notice->opportunity->external_process_id);
    }

    public function test_it_maps_the_lighting_competition_with_a_brussels_deadline_and_normalized_cpv(): void
    {
        $notice = $this->mapper->map($this->publication(2));

        $this->assertSame(OpportunityStatus::Active, $notice->normalized_status);
        $this->assertSame('16', $notice->source_status);
        $this->assertSame(['45316000', '45316100', '45316110'], $notice->cpv_codes);
        // 2026-11-24T11:00 Europe/Brussels (CET, UTC+1) is 10:00 UTC.
        $this->assertSame('2026-11-24 10:00:00', $notice->submission_deadline_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('Directie Vervoerinfrastructuur', Buyer::where('external_buyer_id', '4636')->value('display_name'));
        $this->assertStringContainsString('openbare verlichting', mb_strtolower((string) $notice->description));
    }

    public function test_cpv_codes_are_de_duplicated_and_titles_prefer_nl_then_fr_de_en(): void
    {
        $notice = $this->mapper->map($this->publication(0));

        $this->assertSame(['50232100', '50511000'], $notice->cpv_codes);
        $this->assertStringStartsWith('Overheidsopdracht', $notice->title);

        $publication = $this->publication(1);
        $publication['procedureId'] = 'p-lang';
        $publication['referenceNumber'] = 'lang';
        $publication['dossier']['titles'] = [
            ['language' => 'EN', 'text' => 'English'],
            ['language' => 'DE', 'text' => 'Deutsch'],
            ['language' => 'FR', 'text' => 'Français'],
        ];

        $this->assertSame('Français', $this->mapper->map($publication)->title);
    }

    public function test_a_past_deadline_is_unknown_not_active(): void
    {
        $publication = $this->publication(2);
        $publication['procedureId'] = 'p-past';
        $publication['referenceNumber'] = 'past';
        $publication['vaultSubmissionDeadline'] = '2026-01-01T10:00:00';

        $this->assertSame(OpportunityStatus::Unknown, $this->mapper->map($publication)->normalized_status);
    }

    public function test_missing_identifiers_fall_back_to_the_workspace_id(): void
    {
        $publication = $this->publication(2);
        unset($publication['procedureId'], $publication['referenceNumber']);

        $notice = $this->mapper->map($publication);

        $this->assertSame('a7978cee-372c-46ed-8562-5fa3ac31a227', $notice->external_notice_id);
        $this->assertSame('a7978cee-372c-46ed-8562-5fa3ac31a227', $notice->opportunity->external_process_id);
    }

    public function test_mapping_twice_is_idempotent_and_touches_last_observed_at(): void
    {
        $first = $this->mapper->map($this->publication(2));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-21 10:00:00', 'UTC'));
        $second = $this->mapper->map($this->publication(2));

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Opportunity::count());
        $this->assertSame(1, OpportunityNotice::count());
        $this->assertSame(1, Buyer::count());
        $this->assertSame('2026-11-21', Opportunity::first()->last_observed_at->format('Y-m-d'));
    }

    public function test_the_award_winner_company_fields_are_stored_and_no_contact_data(): void
    {
        $winner = new WinnerContact(
            companyName: 'APK INFRA GROUP WEST',
            companyIdentifier: 'BE 0427121088',
            contactName: 'Jan Janssens',
            email: 'jan@apk.example',
            phone: '+32 111 22 33',
            street: 'Wissenstraat 24',
            postalCode: '9200',
            city: 'Dendermonde',
            countryCode: 'BE',
        );

        $notice = $this->mapper->map($this->publication(1), $winner);

        $this->assertSame('APK INFRA GROUP WEST', $notice->winner_name);
        $this->assertSame('BE 0427121088', $notice->winner_identifier);
        $stored = json_encode(OpportunityNotice::whereKey($notice->id)->first()->getAttributes());
        foreach (['Jan Janssens', 'jan@apk.example', '+32 111 22 33', 'Wissenstraat', 'Dendermonde'] as $personal) {
            $this->assertStringNotContainsString($personal, $stored);
        }
    }

    public function test_without_a_winner_the_winner_fields_stay_null(): void
    {
        $notice = $this->mapper->map($this->publication(1));

        $this->assertNull($notice->winner_name);
        $this->assertNull($notice->winner_identifier);
    }

    public function test_an_existing_notice_is_not_rewritten_with_a_winner(): void
    {
        $first = $this->mapper->map($this->publication(1));
        $second = $this->mapper->map($this->publication(1), new WinnerContact('LATE WINNER NV'));

        $this->assertSame($first->id, $second->id);
        $this->assertNull(OpportunityNotice::first()->winner_name);
    }

    public function test_the_award_subtype_set_is_exposed_for_the_job(): void
    {
        foreach (['E4', '29', '37'] as $award) {
            $this->assertTrue(BosaPublicationMapper::isAward($award));
        }
        foreach (['16', '28', '38', null] as $other) {
            $this->assertFalse(BosaPublicationMapper::isAward($other));
        }
    }
}

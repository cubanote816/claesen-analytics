<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Services\TedWinnerContactParser;
use Tests\TestCase;

/**
 * CLA-614 (OPP-024) — the winner's contact, resolved from the real eForms XML
 * of award 417336-2026 rather than from an invented document.
 */
class TedWinnerContactParserTest extends TestCase
{
    private const FIXTURE = __DIR__.'/../Fixtures/ted/eforms-award-417336-2026.xml';

    private function winnerXml(): string
    {
        return (string) file_get_contents(self::FIXTURE);
    }

    /**
     * A minimal notice with the four namespaces the real one declares, so the
     * negative and partial cases do not need hand-edited copies of a real file.
     */
    private function synthetic(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<ContractAwardNotice xmlns="urn:oasis:names:specification:ubl:schema:xsd:ContractAwardNotice-2"'
            .' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"'
            .' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2"'
            .' xmlns:efac="http://data.europa.eu/p27/eforms-ubl-extension-aggregate-components/1">'
            .$body
            .'</ContractAwardNotice>';
    }

    public function test_it_resolves_the_real_winner_and_their_contact(): void
    {
        $contact = (new TedWinnerContactParser)->parse($this->winnerXml(), 'Josef Neite GmbH');

        $this->assertNotNull($contact);
        $this->assertSame('Josef Neite GmbH', $contact->companyName);
        $this->assertSame('e.ruppertz@neite-gmbh.de', $contact->email);
        $this->assertSame('02943 9717-0', $contact->phone);
        $this->assertSame('Holzweg 14', $contact->street);
        $this->assertSame('59597', $contact->postalCode);
        $this->assertSame('Erwitte', $contact->city);
        $this->assertSame('5363 Paderborn', $contact->companyIdentifier);
        $this->assertTrue($contact->hasDirectChannel());
    }

    public function test_the_real_payload_also_carries_a_named_person(): void
    {
        // The email belongs to a person, not to a generic inbox: this is exactly
        // the personal data whose handling CLA-442 has to justify.
        $contact = (new TedWinnerContactParser)->parse($this->winnerXml(), 'Josef Neite GmbH');

        $this->assertNotNull($contact);
        $this->assertStringStartsWith('e.ruppertz@', (string) $contact->email);
    }

    public function test_a_hint_that_matches_nothing_returns_no_contact_instead_of_the_wrong_one(): void
    {
        // A notice can have several winning parties. Handing back another
        // company's email would be worse than handing back none.
        $contact = (new TedWinnerContactParser)->parse($this->winnerXml(), 'Somebody Else GmbH');

        $this->assertNull($contact);
    }

    public function test_without_a_hint_it_still_resolves_the_winning_party(): void
    {
        $contact = (new TedWinnerContactParser)->parse($this->winnerXml());

        $this->assertNotNull($contact);
        $this->assertSame('Josef Neite GmbH', $contact->companyName);
    }

    public function test_malformed_xml_yields_no_contact_rather_than_an_error(): void
    {
        $this->assertNull((new TedWinnerContactParser)->parse('<not-xml'));
        $this->assertNull((new TedWinnerContactParser)->parse(''));
    }

    public function test_a_notice_with_no_winning_lot_yields_no_contact(): void
    {
        $xml = $this->synthetic(
            '<efac:NoticeResult><efac:LotResult>'
            .'<cbc:ID>RES-0001</cbc:ID>'
            .'<cbc:TenderResultCode listName="winner-selection-status">selec-nw</cbc:TenderResultCode>'
            .'</efac:LotResult></efac:NoticeResult>'
        );

        $this->assertNull((new TedWinnerContactParser)->parse($xml));
    }

    public function test_a_winner_without_a_contact_block_keeps_the_name_and_leaves_the_rest_null(): void
    {
        $xml = $this->synthetic(
            '<efac:NoticeResult><efac:LotResult>'
            .'<cbc:ID>RES-0001</cbc:ID>'
            .'<cbc:TenderResultCode listName="winner-selection-status">selec-w</cbc:TenderResultCode>'
            .'<efac:LotTender><cbc:ID schemeName="tender">TEN-0001</cbc:ID></efac:LotTender>'
            .'</efac:LotResult></efac:NoticeResult>'
            .'<efac:LotTender>'
            .'<cbc:ID schemeName="tender">TEN-0001</cbc:ID>'
            .'<efac:TenderingParty><cbc:ID schemeName="tendering-party">TPA-0001</cbc:ID></efac:TenderingParty>'
            .'</efac:LotTender>'
            .'<efac:TenderingParty>'
            .'<cbc:ID schemeName="tendering-party">TPA-0001</cbc:ID>'
            .'<efac:Tenderer><cbc:ID schemeName="organization">ORG-0001</cbc:ID></efac:Tenderer>'
            .'</efac:TenderingParty>'
            .'<efac:Organization>'
            .'<cbc:ID>ORG-0001</cbc:ID>'
            .'<efac:Company>'
            .'<cac:PartyIdentification><cbc:ID>ORG-0001</cbc:ID></cac:PartyIdentification>'
            .'<cac:PartyName><cbc:Name>Alpha Bau GmbH</cbc:Name></cac:PartyName>'
            .'</efac:Company>'
            .'</efac:Organization>'
        );

        $contact = (new TedWinnerContactParser)->parse($xml, 'Alpha Bau GmbH');

        $this->assertNotNull($contact);
        $this->assertSame('Alpha Bau GmbH', $contact->companyName);
        $this->assertNull($contact->email);
        $this->assertNull($contact->phone);
        $this->assertFalse($contact->hasDirectChannel());
    }
}

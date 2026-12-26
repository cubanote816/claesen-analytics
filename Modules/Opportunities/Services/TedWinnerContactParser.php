<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Modules\Opportunities\Support\CountryCode;
use Modules\Opportunities\Support\WinnerContact;

/**
 * CLA-614 (OPP-024) — resolves the winner's contact details out of a TED award
 * notice's eForms XML. Deterministic, offline, no LLM.
 *
 * The search API publishes the winner's *name* (`winner-name`) and their
 * identifier, but not how to reach them. The eForms XML does, and the chain was
 * verified live on a real award (417336-2026):
 *
 *     efac:NoticeResult → efac:LotResult (winner-selection-status = selec-w)
 *       → efac:LotTender → efac:TenderingParty → efac:Tenderer
 *         → efac:Organization → efac:Company → cac:Contact
 *
 * Yielding: Josef Neite GmbH · e.ruppertz@neite-gmbh.de · 02943 9717-0
 *           Holzweg 14, 59597 Erwitte · CompanyID 5363 Paderborn
 *
 * DOMXPath rather than the simplexml the terms parser uses: this is a
 * path-based lookup across four namespaces, and an exploratory regex version
 * silently lost chains that were present. Nothing here is paired by index, so
 * the sibling-collapse trap that CLA-565 hit cannot apply.
 *
 * `winnerNameHint` is not a convenience. A notice can have several winning
 * tendering parties, and handing back the wrong company's contact details would
 * be worse than handing back none: the caller knows which company it is asking
 * about, so when a hint is given and nothing matches, this returns null.
 */
class TedWinnerContactParser
{
    private const CAC_NS = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';

    private const CBC_NS = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    private const EFAC_NS = 'http://data.europa.eu/p27/eforms-ubl-extension-aggregate-components/1';

    private const WINNER_STATUS = 'selec-w';

    public function parse(string $xml, ?string $winnerNameHint = null): ?WinnerContact
    {
        if (trim($xml) === '') {
            return null;
        }

        $dom = new DOMDocument;

        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return null;
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('cac', self::CAC_NS);
        $xpath->registerNamespace('cbc', self::CBC_NS);
        $xpath->registerNamespace('efac', self::EFAC_NS);

        foreach ($this->nodes($xpath, '//efac:LotResult') as $lotResult) {
            if ($this->text($xpath, 'cbc:TenderResultCode[@listName="winner-selection-status"]', $lotResult) !== self::WINNER_STATUS) {
                continue;
            }

            $organisation = $this->winningOrganisation($xpath, $lotResult);

            if ($organisation === null) {
                continue;
            }

            $company = $this->firstNode($xpath, 'efac:Company', $organisation);

            if ($company === null) {
                continue;
            }

            $contact = $this->contactFrom($xpath, $company);

            // A hint that matches nothing means this is not the company the
            // caller is asking about. Keep looking; never guess.
            if ($winnerNameHint !== null && ! $this->nameMatches($contact->companyName, $winnerNameHint)) {
                continue;
            }

            return $contact;
        }

        return null;
    }

    /**
     * LotResult → LotTender → TenderingParty → Tenderer → Organization.
     */
    private function winningOrganisation(DOMXPath $xpath, DOMNode $lotResult): ?DOMNode
    {
        $tenderId = $this->text($xpath, 'efac:LotTender/cbc:ID[@schemeName="tender"]', $lotResult);

        if ($tenderId === null) {
            return null;
        }

        // The LotTender carrying the reference is not always the first one, so
        // the id is compared in PHP rather than interpolated into the query.
        $tender = null;

        foreach ($this->nodes($xpath, '//efac:LotTender') as $candidate) {
            if ($this->text($xpath, 'cbc:ID[@schemeName="tender"]', $candidate) !== $tenderId) {
                continue;
            }

            if ($this->firstNode($xpath, 'efac:TenderingParty', $candidate) !== null) {
                $tender = $candidate;
                break;
            }
        }

        if ($tender === null) {
            return null;
        }

        // Real payloads spell the scheme both "tendering-party" and
        // "tenderingparty", so the attribute is not trusted.
        $partyId = $this->text($xpath, 'efac:TenderingParty/cbc:ID', $tender);

        if ($partyId === null) {
            return null;
        }

        foreach ($this->nodes($xpath, '//efac:TenderingParty') as $party) {
            if ($this->text($xpath, 'cbc:ID', $party) !== $partyId) {
                continue;
            }

            $organisationId = $this->text($xpath, 'efac:Tenderer/cbc:ID[@schemeName="organization"]', $party);

            if ($organisationId === null) {
                continue;
            }

            foreach ($this->nodes($xpath, '//efac:Organization') as $organisation) {
                // The path has to include efac:Company: on the real payload the
                // tree is Organization → Company → PartyIdentification → cbc:ID,
                // and looking for it as a direct child of the organization finds
                // nothing at all.
                if ($this->text($xpath, 'efac:Company/cac:PartyIdentification/cbc:ID', $organisation) === $organisationId) {
                    return $organisation;
                }
            }
        }

        return null;
    }

    private function contactFrom(DOMXPath $xpath, DOMNode $company): WinnerContact
    {
        // Paths verified against the real payload, where none of these are
        // direct children of efac:Company:
        //   cac:PartyName/cbc:Name               the company name
        //   cac:PartyLegalEntity/cbc:CompanyID   the registry id
        //   cac:PostalAddress/...                street, zone, city, country
        //   cac:Contact/...                      telephone, email
        return new WinnerContact(
            companyName: $this->text($xpath, 'cac:PartyName/cbc:Name', $company) ?? '',
            companyIdentifier: $this->text($xpath, 'cac:PartyLegalEntity/cbc:CompanyID', $company),
            contactName: $this->text($xpath, 'cac:Contact/cbc:Name', $company),
            email: $this->text($xpath, 'cac:Contact/cbc:ElectronicMail', $company),
            phone: $this->text($xpath, 'cac:Contact/cbc:Telephone', $company),
            street: $this->text($xpath, 'cac:PostalAddress/cbc:StreetName', $company),
            postalCode: $this->text($xpath, 'cac:PostalAddress/cbc:PostalZone', $company),
            city: $this->text($xpath, 'cac:PostalAddress/cbc:CityName', $company),
            countryCode: $this->country($xpath, $company),
        );
    }

    /**
     * UBL normally nests the code in cbc:IdentificationCode; the eForms payloads
     * seen carry it there, but the element's own text is accepted as a fallback
     * rather than silently yielding null.
     *
     * Normalised to alpha-2 because TED publishes alpha-3 ("DEU") and the rest
     * of the system settled on alpha-2 as canonical (CLA-583, CLA-608). Doing it
     * here keeps the conversion next to the parsing that produced the value,
     * instead of asking every consumer to remember it.
     */
    private function country(DOMXPath $xpath, DOMNode $company): ?string
    {
        $raw = $this->text($xpath, 'cac:PostalAddress/cac:Country/cbc:IdentificationCode', $company)
            ?? $this->text($xpath, 'cac:PostalAddress/cac:Country', $company);

        return CountryCode::toAlpha2($raw);
    }

    private function nameMatches(string $published, string $hint): bool
    {
        $normalise = static fn (string $value): string => (string) preg_replace('/\s+/u', ' ', mb_strtoupper(trim($value)));

        return $normalise($published) === $normalise($hint);
    }

    /**
     * @return list<DOMNode>
     */
    private function nodes(DOMXPath $xpath, string $expression, ?DOMNode $context = null): array
    {
        $list = $xpath->query($expression, $context);

        if ($list === false) {
            return [];
        }

        $nodes = [];

        foreach ($list as $node) {
            $nodes[] = $node;
        }

        return $nodes;
    }

    private function firstNode(DOMXPath $xpath, string $expression, DOMNode $context): ?DOMNode
    {
        return $this->nodes($xpath, $expression, $context)[0] ?? null;
    }

    private function text(DOMXPath $xpath, string $expression, DOMNode $context): ?string
    {
        $node = $this->firstNode($xpath, $expression, $context);

        if (! $node instanceof DOMElement) {
            return null;
        }

        $value = trim($node->textContent);

        return $value === '' ? null : $value;
    }
}

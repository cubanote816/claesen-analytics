<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use SimpleXMLElement;

/**
 * Parses the structured tendering terms out of a TED notice's eForms XML
 * (CLA-565). Deterministic, offline, no LLM.
 *
 * Three invariants, each forced by a real observation across the five
 * committed fixtures:
 *
 * 1. Every repeated structure is read by iterating its own parent element.
 *    Reading two flat lists and pairing them by index would fabricate
 *    pairings: 5863-2025 carries 23 requirement codes but a single
 *    description, and 16021-2025 carries 4 codes and none at all.
 * 2. An absent element means unknown, never a default. A notice with no
 *    RequiredFinancialGuarantee (5863-2025) yields null, which is not the
 *    explicit false of 15802-2025.
 * 3. An award criterion's weight is meaningless without its parameter
 *    code: "1" under ord-imp is a rank, "100" under poi-exa is points.
 *    Both are kept together or neither is trusted.
 */
class TedEformsTermsParser
{
    private const CAC_NS = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';

    private const CBC_NS = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    private const EFAC_NS = 'http://data.europa.eu/p27/eforms-ubl-extension-aggregate-components/1';

    private const EFBC_NS = 'http://data.europa.eu/p27/eforms-ubl-extension-basic-components/1';

    /**
     * @return array<string, mixed>
     */
    public function parse(string $xml): array
    {
        $document = new SimpleXMLElement($xml);
        $this->registerNamespaces($document);

        return [
            'procedure_code' => $this->firstValue($document, '//cbc:ProcedureCode[@listName="procurement-procedure-type"]'),
            'notice_language' => $this->firstValue($document, '//cbc:NoticeLanguageCode'),
            'submission_languages' => $this->distinctValues($document, '//cac:TenderingTerms//cac:Language/cbc:ID'),
            'tender_guarantee_required' => $this->guaranteeRequired($document),
            'award_criteria' => $this->awardCriteria($document),
            'tenderer_requirements' => $this->tendererRequirements($document),
            'document_references' => $this->documentReferences($document),
            'lot_count' => count($document->xpath('//cac:ProcurementProjectLot') ?: []),
            'source_sha256' => hash('sha256', $xml),
        ];
    }

    private function registerNamespaces(SimpleXMLElement $element): void
    {
        $element->registerXPathNamespace('cac', self::CAC_NS);
        $element->registerXPathNamespace('cbc', self::CBC_NS);
        $element->registerXPathNamespace('efac', self::EFAC_NS);
        $element->registerXPathNamespace('efbc', self::EFBC_NS);
    }

    private function firstValue(SimpleXMLElement $element, string $path): ?string
    {
        $matches = $element->xpath($path) ?: [];
        $value = isset($matches[0]) ? trim((string) $matches[0]) : '';

        return $value === '' ? null : $value;
    }

    /**
     * @return list<string>
     */
    private function distinctValues(SimpleXMLElement $element, string $path): array
    {
        $values = [];

        foreach ($element->xpath($path) ?: [] as $match) {
            $value = trim((string) $match);

            if ($value !== '' && ! in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * Tri-state. A missing element is "not stated", which the module never
     * collapses into "not required".
     */
    private function guaranteeRequired(SimpleXMLElement $document): ?bool
    {
        $value = $this->firstValue(
            $document,
            '//cac:RequiredFinancialGuarantee/cbc:GuaranteeTypeCode[@listName="tender-guarantee-required"]'
        );

        return match ($value) {
            'true' => true,
            'false' => false,
            default => null,
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function awardCriteria(SimpleXMLElement $document): array
    {
        $criteria = [];

        foreach ($document->xpath('//cac:SubordinateAwardingCriterion') ?: [] as $criterion) {
            $this->registerNamespaces($criterion);

            $criteria[] = [
                'type' => $this->firstValue($criterion, 'cbc:AwardingCriterionTypeCode'),
                'description' => $this->firstValue($criterion, 'cbc:Description'),
                'weight_value' => $this->firstValue($criterion, './/efbc:ParameterNumeric'),
                'weight_code' => $this->firstValue($criterion, './/efbc:ParameterCode'),
            ];
        }

        return $this->distinctRows($criteria);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tendererRequirements(SimpleXMLElement $document): array
    {
        $requirements = [];

        foreach ($document->xpath('//cac:SpecificTendererRequirement') ?: [] as $requirement) {
            $this->registerNamespaces($requirement);

            $codeElements = $requirement->xpath('cbc:TendererRequirementTypeCode') ?: [];
            $code = isset($codeElements[0]) ? trim((string) $codeElements[0]) : '';

            if ($code === '') {
                continue;
            }

            $listName = isset($codeElements[0])
                ? (string) ($codeElements[0]->attributes()['listName'] ?? '')
                : '';

            $requirements[] = [
                'list_name' => $listName === '' ? null : $listName,
                'code' => $code,
                'description' => $this->firstValue($requirement, 'cbc:Description'),
            ];
        }

        return $this->distinctRows($requirements);
    }

    /**
     * A reference carrying only a DocumentType is kept with a null uri --
     * observed in 15802-2025 and 27268-2025. No URL is ever synthesized.
     *
     * @return list<array<string, mixed>>
     */
    private function documentReferences(SimpleXMLElement $document): array
    {
        $references = [];

        foreach ($document->xpath('//cac:CallForTendersDocumentReference') ?: [] as $reference) {
            $this->registerNamespaces($reference);

            $references[] = [
                'document_type' => $this->firstValue($reference, 'cbc:DocumentType'),
                'uri' => $this->firstValue($reference, './/cbc:URI'),
            ];
        }

        return $this->distinctRows($references);
    }

    /**
     * Lot-level repetition collapses to distinct rows, preserving first-seen
     * order. Lots that genuinely differ still produce separate rows, so a
     * real difference is never lost -- only which lot it came from, which
     * lot_count keeps auditable.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function distinctRows(array $rows): array
    {
        $distinct = [];
        $seen = [];

        foreach ($rows as $row) {
            $key = json_encode($row);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $distinct[] = $row;
        }

        return $distinct;
    }
}

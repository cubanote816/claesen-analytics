<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Support\CountryCode;
use Modules\Opportunities\Support\TedCpvScope;
use SimpleXMLElement;
use Throwable;
use ZipArchive;

/**
 * Maps a raw evergabe.nrw.de opendata ZIP batch directly into the CLA-410
 * foundation entities. Unlike TED/TenderNed, this endpoint accepts no
 * server-side query, so every notice's CPV codes are checked against
 * TedCpvScope::matches() here; no match means the notice is silently
 * skipped (the expected outcome for most of any real batch, not an error).
 * Recognizes two real notice formats (NOTICE_NAT and UBL eForms-DE); an
 * unrecognized root (including the batch's own index.xml manifest) or a
 * malformed entry is logged and skipped without losing the rest of the
 * batch. Never persists the raw XML payload.
 */
class NrwNoticeMapper
{
    /**
     * Fixed OASIS UBL 2.1 namespace URIs -- identical across every real
     * eForms-DE document verified during research, never guessed.
     */
    private const CAC_NS = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';

    private const CBC_NS = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    private const EFAC_NS = 'http://data.europa.eu/p27/eforms-ubl-extension-aggregate-components/1';

    /**
     * Verified live: both real formats' own evidence-URL fields
     * (NOTICE_NAT's URL_PARTICIPATION, UBL's AccessToolsURI) resolve to
     * exactly this pattern for every open notice sampled. An already-awarded
     * NOTICE_NAT notice leaves that field empty (it only tracks live
     * participation requests), but the notice's own page at this same URL
     * pattern still exists -- constructing it directly from the id, instead
     * of only reading a field that a real notice type leaves blank, avoids
     * violating opportunities_notices.evidence_locator's NOT NULL constraint
     * without fabricating a URL shape that wasn't independently verified.
     */
    private const NOTICE_URL_BASE = 'https://www.evergabe.nrw.de/VMPSatellite/notice/';

    /**
     * Closed mapping from the recognized UBL root element to its resolved
     * status. Anything not listed here is not a recognized UBL notice type.
     */
    private const UBL_ROOT_STATUS = [
        'ContractNotice' => OpportunityStatus::Active,
        'PriorInformationNotice' => OpportunityStatus::Active,
        'ContractAwardNotice' => OpportunityStatus::Complete,
    ];

    public function __construct(private readonly OpportunitySource $source) {}

    public function mapBatch(string $zipBytes): void
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'nrw-batch-');
        file_put_contents($tempPath, $zipBytes);

        $zip = new ZipArchive;

        try {
            if ($zip->open($tempPath) !== true) {
                throw new \RuntimeException('Unable to open the NRW opendata batch as a ZIP archive.');
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);

                if ($name === null || $name === 'index.xml') {
                    continue;
                }

                try {
                    $this->mapEntry(str_ends_with($name, '.xml') ? substr($name, 0, -4) : $name, $zip->getFromIndex($i));
                } catch (Throwable $exception) {
                    Log::warning('Opportunities: failed to map an NRW notice, continuing with the rest of the batch.', [
                        'entry' => $name,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            }
        } finally {
            $zip->close();
            unlink($tempPath);
        }
    }

    private function mapEntry(string $noticeId, string|false $xml): void
    {
        if ($xml === false) {
            throw new \RuntimeException('Could not read a ZIP entry from the NRW opendata batch.');
        }

        $document = new SimpleXMLElement($xml);
        $root = $document->getName();

        $extracted = match (true) {
            $root === 'NOTICE_NAT' => $this->extractNoticeNat($document),
            array_key_exists($root, self::UBL_ROOT_STATUS) => $this->extractUbl($document, $root),
            default => null,
        };

        if ($extracted === null) {
            return;
        }

        if (! $this->matchesScope($extracted['cpv_codes'])) {
            return;
        }

        /**
         * The ZIP entry's own filename is the one identifier stable and
         * present across both formats -- NOTICE_NAT's own PUBLICATION_ID
         * happens to equal it, but UBL's internal notice-id (a document
         * UUID unrelated to the portal's own URL scheme) does not, so the
         * filename is used unconditionally rather than trusting either
         * format's self-reported id. It is also the exact id embedded in
         * this portal's real, verified notice-page URL pattern.
         */
        $extracted['external_notice_id'] = $noticeId;
        $extracted['evidence_locator'] = self::NOTICE_URL_BASE.$noticeId;

        $this->persist($extracted);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractNoticeNat(SimpleXMLElement $document): array
    {
        /**
         * iterator_to_array() on a SimpleXMLElement of repeated same-named
         * siblings preserves each item's tag name as its array key (not a
         * sequential index) -- multiple CPV_CODE elements would collapse
         * into a single 'CPV_CODE' key holding only the last one. Cast each
         * node explicitly via foreach instead.
         */
        $cpvCodes = [];
        foreach ($document->OBJECT_CONTRACT->CPV_CODES->CPV_CODE as $code) {
            $cpvCodes[] = (string) $code;
        }

        $awarded = isset($document->AWARD_CONTRACT->AWARDED_CONTRACT)
            && $document->AWARD_CONTRACT->AWARDED_CONTRACT->count() > 0;

        return [
            'title' => $this->nullableString((string) $document->OBJECT_CONTRACT->TITLE),
            'cpv_codes' => $cpvCodes,
            'country_code' => CountryCode::toAlpha2($this->nullableString((string) $document->CONTRACTING_BODY->ADDRESS_CONTRACTING_BODY->COUNTRY)),
            'submission_deadline_at' => $this->noticeNatDeadline($document),
            'buyer_name' => $this->nullableString((string) $document->CONTRACTING_BODY->ADDRESS_CONTRACTING_BODY->OFFICIALNAME),
            'status' => $awarded ? OpportunityStatus::Complete : OpportunityStatus::Active,
        ];
    }

    private function noticeNatDeadline(SimpleXMLElement $document): ?CarbonImmutable
    {
        $receipt = $document->PROCEDURE->RECEIPT_TENDER ?? null;

        if ($receipt === null || (string) $receipt->DAY === '') {
            return null;
        }

        $hour = (string) $receipt->HOUR !== '' ? (string) $receipt->HOUR : '0';
        $minute = (string) $receipt->MIN !== '' ? (string) $receipt->MIN : '0';

        return CarbonImmutable::create(
            (int) (string) $receipt->YEAR,
            (int) (string) $receipt->MONTH,
            (int) (string) $receipt->DAY,
            (int) $hour,
            (int) $minute,
            0,
            'Europe/Berlin',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function extractUbl(SimpleXMLElement $document, string $root): array
    {
        $document->registerXPathNamespace('cac', self::CAC_NS);
        $document->registerXPathNamespace('cbc', self::CBC_NS);
        $document->registerXPathNamespace('efac', self::EFAC_NS);

        $title = (string) ($document->xpath('//cac:ProcurementProject/cbc:Name')[0] ?? '');

        $cpvCodes = array_map(
            static fn ($node): string => (string) $node,
            $document->xpath('//cbc:ItemClassificationCode[@listName="cpv"]'),
        );

        $countryCode = (string) ($document->xpath('//cac:ProcurementProject/cac:RealizedLocation/cac:Address/cac:Country/cbc:IdentificationCode')[0] ?? '');
        $buyerName = $this->ublBuyerName($document);

        return [
            'title' => $this->nullableString($title),
            'cpv_codes' => array_values(array_unique($cpvCodes)),
            'country_code' => CountryCode::toAlpha2($this->nullableString($countryCode)),
            'submission_deadline_at' => $this->ublDeadline($document),
            'buyer_name' => $this->nullableString($buyerName),
            'status' => self::UBL_ROOT_STATUS[$root],
        ];
    }

    /**
     * Resolves the buyer's display name by following the real ID reference
     * chain (ContractingParty -> Party -> PartyIdentification/ID, matched
     * against the efac:Organizations list by that same local ID) rather than
     * assuming the first listed organization is the buyer -- a notice's
     * Organizations list also includes non-buyer parties (e.g. the appeal
     * body), verified in a live sample.
     */
    private function ublBuyerName(SimpleXMLElement $document): string
    {
        $buyerOrgId = (string) ($document->xpath('//cac:ContractingParty/cac:Party/cac:PartyIdentification/cbc:ID')[0] ?? '');

        if ($buyerOrgId === '') {
            return '';
        }

        $matches = $document->xpath("//efac:Organization[efac:Company/cac:PartyIdentification/cbc:ID='{$buyerOrgId}']//cac:PartyName/cbc:Name");

        return (string) ($matches[0] ?? '');
    }

    private function ublDeadline(SimpleXMLElement $document): ?CarbonImmutable
    {
        $endDate = (string) ($document->xpath('//cac:TenderSubmissionDeadlinePeriod/cbc:EndDate')[0] ?? '');

        if ($endDate === '') {
            return null;
        }

        $endTime = (string) ($document->xpath('//cac:TenderSubmissionDeadlinePeriod/cbc:EndTime')[0] ?? '00:00:00+00:00');

        return CarbonImmutable::parse("{$endDate}T{$endTime}");
    }

    /**
     * @param  list<string>  $cpvCodes
     */
    private function matchesScope(array $cpvCodes): bool
    {
        foreach ($cpvCodes as $code) {
            if (TedCpvScope::matches($code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $extracted
     */
    private function persist(array $extracted): void
    {
        $now = CarbonImmutable::now();

        $opportunity = Opportunity::firstOrCreate(
            [
                'opportunity_source_id' => $this->source->id,
                'external_process_id' => $extracted['external_notice_id'],
            ],
            [
                'first_observed_at' => $now,
                'last_observed_at' => $now,
            ]
        );

        if (! $opportunity->wasRecentlyCreated) {
            $opportunity->update(['last_observed_at' => $now]);
        }

        $existing = OpportunityNotice::query()
            ->where('opportunity_source_id', $this->source->id)
            ->where('opportunity_id', $opportunity->id)
            ->where('external_notice_id', $extracted['external_notice_id'])
            ->whereNull('external_revision_id')
            ->first();

        if ($existing !== null) {
            return;
        }

        OpportunityNotice::create([
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $this->source->id,
            'buyer_id' => $this->resolveBuyer($extracted)?->id,
            'external_notice_id' => $extracted['external_notice_id'],
            'title' => $extracted['title'],
            'normalized_status' => $extracted['status'],
            'value_amount' => null,
            'value_currency' => null,
            'country_code' => $extracted['country_code'],
            'cpv_codes' => $extracted['cpv_codes'] === [] ? null : $extracted['cpv_codes'],
            'submission_deadline_at' => $extracted['submission_deadline_at'],
            'published_at' => null,
            'observed_at' => $now,
            'evidence_locator' => $extracted['evidence_locator'],
        ]);
    }

    /**
     * Neither NRW notice format exposes a stable buyer registry id (unlike
     * TED's buyer-identifier) -- the UBL ORG-000x reference and the
     * NOTICE_NAT contracting body have no cross-notice identifier at all.
     * The display name is the only real, stable identifying string
     * available, so it is used as this source's buyer identity key.
     *
     * @param  array<string, mixed>  $extracted
     */
    private function resolveBuyer(array $extracted): ?Buyer
    {
        if ($extracted['buyer_name'] === null) {
            return null;
        }

        return Buyer::firstOrCreate(
            [
                'opportunity_source_id' => $this->source->id,
                'external_buyer_id' => $extracted['buyer_name'],
            ],
            [
                'display_name' => $extracted['buyer_name'],
                'evidence_locator' => $extracted['evidence_locator'],
                'observed_at' => CarbonImmutable::now(),
            ]
        );
    }

    private function nullableString(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}

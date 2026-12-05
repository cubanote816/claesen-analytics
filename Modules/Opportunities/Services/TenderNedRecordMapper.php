<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Carbon\CarbonImmutable;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Support\CountryCode;
use Modules\Opportunities\Support\TedCpvScope;

/**
 * Maps one decoded TenderNed OCDS release directly into the CLA-410
 * foundation entities. Never persists the raw record. Never fabricates a
 * value the record did not supply: absent fields stay null.
 */
class TenderNedRecordMapper
{
    /**
     * Closed mapping from TenderNed's tender.noticeType to OpportunityStatus.
     * Anything not listed here, including an absent notice type, resolves to
     * Unknown rather than an assumed affirmative state.
     */
    private const NOTICE_TYPE_STATUS = [
        'AAO' => OpportunityStatus::Active,
    ];

    public function __construct(private readonly OpportunitySource $source) {}

    /**
     * @param  array<string, mixed>  $record
     */
    public function map(array $record): OpportunityNotice
    {
        $ocid = (string) $record['ocid'];
        $now = CarbonImmutable::now();

        $opportunity = Opportunity::firstOrCreate(
            [
                'opportunity_source_id' => $this->source->id,
                'external_process_id' => $ocid,
            ],
            [
                'ocid' => $ocid,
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
            ->where('external_notice_id', $ocid)
            ->whereNull('external_revision_id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $tender = $record['tender'] ?? [];
        $award = $this->resolveAward($record);

        return OpportunityNotice::create([
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $this->source->id,
            'buyer_id' => $this->resolveBuyer($record)?->id,
            'external_notice_id' => $ocid,
            'ocid' => $ocid,
            'title' => $tender['title'] ?? null,
            'description' => $tender['description'] ?? null,
            'normalized_status' => $this->resolveStatus($tender),
            'source_status' => $tender['noticeType'] ?? null,
            'value_amount' => $award['amount'],
            'value_currency' => $award['currency'],
            'winner_name' => $award['winner_name'],
            'country_code' => $this->countryCode($record),
            'cpv_codes' => $this->cpvCodes($tender),
            'submission_deadline_at' => $this->submissionDeadline($tender),
            'published_at' => isset($record['date']) ? CarbonImmutable::parse($record['date']) : null,
            'observed_at' => $now,
            'evidence_locator' => $this->evidenceLocator($tender),
        ]);
    }

    /**
     * TenderNed's own vocabulary returns countryName as ISO 3166-1 alpha-2
     * (verified live: "NL"), unlike TED's alpha-3. Read from the buyer-role
     * party independently of whether a Buyer row is created — country_code
     * is a notice-level fact, not tied to buyer identity.
     *
     * @param  array<string, mixed>  $record
     */
    private function countryCode(array $record): ?string
    {
        $buyerParty = collect($record['parties'] ?? [])
            ->first(static fn (array $party): bool => in_array('buyer', $party['roles'] ?? [], true));

        $country = is_string($buyerParty['address']['countryName'] ?? null)
            ? CountryCode::toAlpha2($buyerParty['address']['countryName'])
            : null;

        // The alpha-2 check stays after normalisation (CLA-583): TenderNed
        // already publishes alpha-2, so anything still not two letters here
        // is malformed rather than merely un-normalised, and staying null
        // beats truncating it into a different country.
        return $country !== null && strlen($country) === 2 ? $country : null;
    }

    /**
     * @param  array<string, mixed>  $tender
     * @return list<string>|null
     */
    private function cpvCodes(array $tender): ?array
    {
        $id = $tender['classification']['id'] ?? null;

        return $id !== null ? [TedCpvScope::normalize($id)] : null;
    }

    /**
     * @param  array<string, mixed>  $tender
     */
    private function submissionDeadline(array $tender): ?CarbonImmutable
    {
        $end = $tender['tenderPeriod']['endDate'] ?? null;

        return $end !== null ? CarbonImmutable::parse($end) : null;
    }

    /**
     * Resolves value and winner name from the same award, never two
     * different awards — a notice's known value and its known winner must
     * always describe the same underlying award.
     *
     * @param  array<string, mixed>  $record
     * @return array{amount: mixed, currency: mixed, winner_name: ?string}
     */
    private function resolveAward(array $record): array
    {
        foreach ($record['awards'] ?? [] as $award) {
            if (! empty($award['suppliers']) && isset($award['value']['amount'])) {
                return [
                    'amount' => $award['value']['amount'],
                    'currency' => $award['value']['currency'] ?? null,
                    'winner_name' => $award['suppliers'][0]['name'] ?? null,
                ];
            }
        }

        $tenderValue = $record['tender']['value'] ?? null;

        if ($tenderValue !== null && isset($tenderValue['amount'])) {
            return [
                'amount' => $tenderValue['amount'],
                'currency' => $tenderValue['currency'] ?? null,
                'winner_name' => null,
            ];
        }

        return ['amount' => null, 'currency' => null, 'winner_name' => null];
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function resolveBuyer(array $record): ?Buyer
    {
        $hasBuyerRole = collect($record['parties'] ?? [])
            ->contains(static fn (array $party): bool => in_array('buyer', $party['roles'] ?? [], true));

        $buyer = $record['buyer'] ?? null;

        if (! $hasBuyerRole || $buyer === null || ! isset($buyer['id'])) {
            return null;
        }

        return Buyer::firstOrCreate(
            [
                'opportunity_source_id' => $this->source->id,
                'external_buyer_id' => (string) $buyer['id'],
            ],
            [
                'display_name' => $buyer['name'] ?? null,
                'evidence_locator' => $this->evidenceLocator($record['tender'] ?? []),
                'observed_at' => CarbonImmutable::now(),
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $tender
     */
    private function resolveStatus(array $tender): OpportunityStatus
    {
        $noticeType = $tender['noticeType'] ?? null;

        return self::NOTICE_TYPE_STATUS[$noticeType] ?? OpportunityStatus::Unknown;
    }

    /**
     * @param  array<string, mixed>  $tender
     */
    private function evidenceLocator(array $tender): string
    {
        return $tender['documents'][0]['url'] ?? '';
    }
}

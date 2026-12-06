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
 * Maps one decoded Germany (BeschA) OCDS release directly into the
 * CLA-410 foundation entities. Never persists the raw record. Never
 * fabricates a value the record did not supply: absent fields stay null.
 *
 * Field paths were verified against the real, full 2024 dataset
 * (220,220 records, downloaded and inspected live 2026-09-19) rather than
 * assumed identical to TenderNedRecordMapper's OCDS field paths -- two of
 * them genuinely differ (CPV location, buyer identifier location), and
 * four fields TenderNed reads never appear at all in this source. See
 * openspec/changes/opportunities-germany-connector/proposal.md's
 * Research section for the exact counts.
 */
class GermanyRecordMapper
{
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
        $value = $this->resolveValue($record);

        return OpportunityNotice::create([
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $this->source->id,
            'buyer_id' => $this->resolveBuyer($record)?->id,
            'external_notice_id' => $ocid,
            'ocid' => $ocid,
            'title' => $tender['title'] ?? null,
            'description' => $tender['description'] ?? null,
            'normalized_status' => $this->resolveStatus($record),
            'source_status' => null,
            'value_amount' => $value['amount'] ?? null,
            'value_currency' => $value['currency'] ?? null,
            'country_code' => $this->countryCode($record),
            'cpv_codes' => $this->cpvCodes($tender),
            'submission_deadline_at' => $this->submissionDeadline(),
            'published_at' => isset($record['date']) ? CarbonImmutable::parse($record['date']) : null,
            'observed_at' => $now,
            'evidence_locator' => $this->evidenceLocator($tender),
        ]);
    }

    /**
     * This source's buyer.address.countryName is ISO 3166-1 alpha-3
     * ("DEU"), the same convention TED uses, unlike TenderNed's alpha-2.
     * Normalised to alpha-2 at ingestion since CLA-583, replacing CLA-540's
     * store-as-received rule.
     *
     * @param  array<string, mixed>  $record
     */
    private function countryCode(array $record): ?string
    {
        $country = $record['buyer']['address']['countryName'] ?? null;

        return is_string($country) ? CountryCode::toAlpha2($country) : null;
    }

    /**
     * Germany's real OCDS data never populates the tender-level
     * `classification` field TenderNed uses -- CPV lives per-item instead
     * (verified: 0/220,220 vs. 209,260/220,220 records respectively).
     *
     * @param  array<string, mixed>  $tender
     * @return list<string>|null
     */
    private function cpvCodes(array $tender): ?array
    {
        $codes = [];

        foreach ($tender['items'] ?? [] as $item) {
            $id = $item['classification']['id'] ?? null;

            if ($id !== null) {
                $codes[] = TedCpvScope::normalize($id);
            }
        }

        $codes = array_values(array_unique($codes));

        return $codes === [] ? null : $codes;
    }

    /**
     * Always null: verified 0/220,220 real records carry
     * tender.tenderPeriod.endDate (or any other deadline field) -- this
     * source simply does not provide one. Never fabricated from another
     * date field.
     */
    private function submissionDeadline(): ?CarbonImmutable
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array{amount: mixed, currency: mixed}
     */
    private function resolveValue(array $record): array
    {
        foreach ($record['awards'] ?? [] as $award) {
            if (! empty($award['suppliers']) && isset($award['value']['amount'])) {
                return [
                    'amount' => $award['value']['amount'],
                    'currency' => $award['value']['currency'] ?? null,
                ];
            }
        }

        return ['amount' => null, 'currency' => null];
    }

    /**
     * Keyed on buyer.identifier.id, not TenderNed's top-level buyer.id --
     * verified present on 220,217/220,220 records vs. 81,178/220,220
     * respectively.
     *
     * @param  array<string, mixed>  $record
     */
    private function resolveBuyer(array $record): ?Buyer
    {
        $buyer = $record['buyer'] ?? null;
        $identifierId = $buyer['identifier']['id'] ?? null;

        if ($buyer === null || $identifierId === null) {
            return null;
        }

        return Buyer::firstOrCreate(
            [
                'opportunity_source_id' => $this->source->id,
                'external_buyer_id' => (string) $identifierId,
            ],
            [
                'display_name' => $buyer['name'] ?? null,
                'evidence_locator' => $this->evidenceLocator($record['tender'] ?? []),
                'observed_at' => CarbonImmutable::now(),
            ]
        );
    }

    /**
     * Closed mapping, never Active: this source provides no noticeType,
     * status, or milestone field in any observed record (verified: 0 of
     * 220,220), so there is no genuine "still open" signal to read --
     * only a real award with a supplier and a value counts as evidence
     * the process concluded. Everything else stays Unknown rather than
     * an assumed affirmative.
     *
     * @param  array<string, mixed>  $record
     */
    private function resolveStatus(array $record): OpportunityStatus
    {
        foreach ($record['awards'] ?? [] as $award) {
            if (! empty($award['suppliers']) && isset($award['value']['amount'])) {
                return OpportunityStatus::Complete;
            }
        }

        return OpportunityStatus::Unknown;
    }

    /**
     * @param  array<string, mixed>  $tender
     */
    private function evidenceLocator(array $tender): string
    {
        return $tender['documents'][0]['url'] ?? '';
    }
}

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

/**
 * Maps one decoded TED Search API notice directly into the CLA-410
 * foundation entities. Never persists the raw notice payload. Never
 * fabricates a value TED did not supply: absent fields stay null.
 *
 * Handles both notice kinds TED returns with this shape: a competition
 * (form-type=competition) and an award (form-type=result). Only the award
 * carries winner-name, so winner_name stays null for every competition --
 * which is correct, not a gap (CLA-606).
 */
class TedNoticeMapper
{
    /**
     * Closed mapping from TED's form-type to OpportunityStatus. Anything not
     * listed here, including an absent form-type, resolves to Unknown rather
     * than an assumed affirmative state.
     */
    private const FORM_TYPE_STATUS = [
        'competition' => OpportunityStatus::Active,
        'result' => OpportunityStatus::Complete,
    ];

    public function __construct(private readonly OpportunitySource $source) {}

    /**
     * @param  array<string, mixed>  $notice
     */
    public function map(array $notice): OpportunityNotice
    {
        $publicationNumber = (string) $notice['publication-number'];
        $now = CarbonImmutable::now();

        $opportunity = Opportunity::firstOrCreate(
            [
                'opportunity_source_id' => $this->source->id,
                'external_process_id' => $publicationNumber,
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
            ->where('external_notice_id', $publicationNumber)
            ->whereNull('external_revision_id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return OpportunityNotice::create([
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $this->source->id,
            'buyer_id' => $this->resolveBuyer($notice)?->id,
            'external_notice_id' => $publicationNumber,
            'title' => $this->plainMultilingual($notice['notice-title'] ?? null),
            'normalized_status' => $this->resolveStatus($notice),
            'source_status' => $notice['form-type'] ?? null,
            'value_amount' => $notice['total-value'] ?? null,
            'value_currency' => $this->firstOf($notice['total-value-cur'] ?? null),
            'winner_name' => $this->listMultilingual($notice['winner-name'] ?? null),
            'winner_identifier' => $this->firstOf($notice['winner-identifier'] ?? null),
            'country_code' => $this->countryCode($notice),
            'cpv_codes' => $this->cpvCodes($notice),
            'submission_deadline_at' => $this->submissionDeadline($notice),
            'published_at' => isset($notice['publication-date'])
                ? CarbonImmutable::parse($notice['publication-date'])
                : null,
            'observed_at' => $now,
            'evidence_locator' => $this->evidenceLocator($notice),
        ]);
    }

    /**
     * TED's own vocabulary returns buyer-country as ISO 3166-1 alpha-3
     * (verified live: "FRA", "DEU", "HRV"), unlike TenderNed's alpha-2.
     * CLA-540 deliberately stored it unconverted until a real
     * excluded-country rule made normalisation matter; CLA-582 measured that
     * it does, so it is normalised to alpha-2 here (CLA-583).
     *
     * @param  array<string, mixed>  $notice
     */
    private function countryCode(array $notice): ?string
    {
        return CountryCode::toAlpha2($this->firstOf($notice['buyer-country'] ?? null));
    }

    /**
     * classification-cpv repeats per lot in the real API response; this
     * deduplicates while preserving first-seen order. No lot modelling.
     *
     * @param  array<string, mixed>  $notice
     * @return list<string>|null
     */
    private function cpvCodes(array $notice): ?array
    {
        $codes = $notice['classification-cpv'] ?? [];

        return $codes === [] ? null : array_values(array_unique($codes));
    }

    /**
     * Pairs deadline-receipt-tender-date-lot/-time-lot by index and returns
     * the earliest across lots. A date without a paired time defaults to
     * that date's own UTC offset at 00:00 (date-only precision), never a
     * different lot's time or a bare UTC assumption.
     *
     * @param  array<string, mixed>  $notice
     */
    private function submissionDeadline(array $notice): ?CarbonImmutable
    {
        $dates = $notice['deadline-receipt-tender-date-lot'] ?? [];
        $times = $notice['deadline-receipt-tender-time-lot'] ?? [];

        if ($dates === []) {
            return null;
        }

        $deadlines = [];

        foreach ($dates as $index => $date) {
            $time = $times[$index] ?? ('00:00:00'.$this->offsetOf($date));
            $deadlines[] = CarbonImmutable::parse($this->combineDateAndTime($date, $time));
        }

        return min($deadlines);
    }

    /**
     * TED sometimes sends both the date and time already suffixed with
     * their own timezone marker -- a trailing "Z" or "+HH:MM" -- which a
     * naive "{$date}T{$time}" concatenation turns into an invalid string
     * like "2029-01-23ZT11:00:00Z" (verified live, CLA-571: 22% of a real
     * batch failed this way). The date's own marker is stripped before
     * concatenating; the time's marker is the one that survives, since
     * time is always present here (real or defaulted via offsetOf()
     * above using that same date) and is the more specific of the two.
     */
    private function combineDateAndTime(string $date, string $time): string
    {
        $datePart = preg_replace('/(?:Z|[+-]\d{2}:\d{2})$/', '', $date) ?? $date;

        return "{$datePart}T{$time}";
    }

    /**
     * Extracts the trailing "+HH:MM" offset from a TED date string
     * (e.g. "2025-02-05+01:00" -> "+01:00") so a missing paired time still
     * parses in the correct offset instead of silently defaulting to UTC.
     */
    private function offsetOf(string $date): string
    {
        return preg_match('/([+-]\d{2}:\d{2})$/', $date, $matches) === 1 ? $matches[1] : '+00:00';
    }

    /**
     * @param  array<string, mixed>  $notice
     */
    private function resolveBuyer(array $notice): ?Buyer
    {
        $identifier = $this->firstOf($notice['buyer-identifier'] ?? null);

        if ($identifier === null) {
            return null;
        }

        return Buyer::firstOrCreate(
            [
                'opportunity_source_id' => $this->source->id,
                'external_buyer_id' => $identifier,
            ],
            [
                'display_name' => $this->listMultilingual($notice['buyer-name'] ?? null),
                'evidence_locator' => $this->evidenceLocator($notice),
                'observed_at' => CarbonImmutable::now(),
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $notice
     */
    private function resolveStatus(array $notice): OpportunityStatus
    {
        $formType = $notice['form-type'] ?? null;

        return self::FORM_TYPE_STATUS[$formType] ?? OpportunityStatus::Unknown;
    }

    /**
     * @param  array<string, mixed>  $notice
     */
    private function evidenceLocator(array $notice): string
    {
        $links = $notice['links']['htmlDirect'] ?? [];

        return $links['ENG'] ?? (array_values($links)[0] ?? '');
    }

    /**
     * Unwraps a multilingual field whose value per language is a plain string
     * (e.g. notice-title), preferring English.
     *
     * @param  array<string, string>|null  $value
     */
    private function plainMultilingual(?array $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value['eng'] ?? (array_values($value)[0] ?? null);
    }

    /**
     * Unwraps a multilingual field whose value per language is a list of
     * strings (e.g. buyer-name), preferring English.
     *
     * @param  array<string, list<string>>|null  $value
     */
    private function listMultilingual(?array $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $preferred = $value['eng'] ?? array_values($value)[0] ?? null;

        return is_array($preferred) ? ($preferred[0] ?? null) : $preferred;
    }

    /**
     * @param  list<mixed>|null  $value
     */
    private function firstOf(?array $value): ?string
    {
        if ($value === null || $value === []) {
            return null;
        }

        return (string) $value[0];
    }
}

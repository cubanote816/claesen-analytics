<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Carbon\CarbonImmutable;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Support\TedCpvScope;
use Modules\Opportunities\Support\WinnerContact;

/**
 * CLA-727 — maps one BOSA search-result publication into the foundation
 * entities. Idempotent and append-only like TenderNedRecordMapper. Never
 * persists the raw record; absent fields stay null (value is always null: the
 * search results carry no amount).
 */
class BosaPublicationMapper
{
    private const LANGUAGE_PREFERENCE = ['NL', 'FR', 'DE', 'EN'];

    /**
     * Award-result subtypes: E4 (national award) and the eForms/TED result
     * forms 29-37.
     */
    private const AWARD_SUBTYPES = ['E4', '29', '30', '31', '32', '33', '34', '35', '36', '37'];

    public function __construct(private readonly OpportunitySource $source) {}

    public static function isAward(?string $subtype): bool
    {
        return $subtype !== null && in_array($subtype, self::AWARD_SUBTYPES, true);
    }

    /**
     * `$winner` is read at creation time (notices are append-only; an existing
     * notice is never rewritten). Only the company-level fields are persisted:
     * contact person, email and phone are the CLA-615 promotion step and never
     * reach this table.
     *
     * @param  array<string, mixed>  $publication
     */
    public function map(array $publication, ?WinnerContact $winner = null): OpportunityNotice
    {
        $workspaceId = (string) $publication['publicationWorkspaceId'];
        $processId = (string) ($publication['procedureId'] ?? $workspaceId);
        $noticeId = (string) ($publication['referenceNumber'] ?? $workspaceId);
        $now = CarbonImmutable::now();

        $opportunity = Opportunity::firstOrCreate(
            [
                'opportunity_source_id' => $this->source->id,
                'external_process_id' => $processId,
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
            ->where('external_notice_id', $noticeId)
            ->whereNull('external_revision_id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $deadline = $this->submissionDeadline($publication);
        $subtype = isset($publication['noticeSubType']) ? (string) $publication['noticeSubType'] : null;
        $dossier = $publication['dossier'] ?? [];
        $evidenceLocator = $this->evidenceLocator($workspaceId);

        return OpportunityNotice::create([
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $this->source->id,
            'buyer_id' => $this->resolveBuyer($publication, $evidenceLocator)?->id,
            'external_notice_id' => $noticeId,
            'title' => $this->localized($dossier['titles'] ?? []),
            'description' => $this->localized($dossier['descriptions'] ?? []),
            'normalized_status' => $this->resolveStatus($subtype, $deadline, $now),
            'source_status' => $subtype,
            'value_amount' => null,
            'value_currency' => null,
            'winner_name' => $winner?->companyName,
            'winner_identifier' => $winner?->companyIdentifier,
            'country_code' => 'BE',
            'cpv_codes' => $this->cpvCodes($publication),
            'submission_deadline_at' => $deadline,
            'published_at' => ! empty($publication['publicationDate'])
                ? CarbonImmutable::parse($publication['publicationDate'])
                : null,
            'observed_at' => $now,
            'evidence_locator' => $evidenceLocator,
        ]);
    }

    /**
     * Status mapping (closed, never an assumed affirmative state):
     *  - award subtypes (E4, 29-37)                        => Complete
     *  - any other subtype with a deadline still in future => Active
     *  - everything else (no deadline, deadline passed)    => Unknown
     */
    private function resolveStatus(?string $subtype, ?CarbonImmutable $deadline, CarbonImmutable $now): OpportunityStatus
    {
        if (self::isAward($subtype)) {
            return OpportunityStatus::Complete;
        }

        if ($deadline !== null && $deadline->greaterThan($now)) {
            return OpportunityStatus::Active;
        }

        return OpportunityStatus::Unknown;
    }

    /**
     * `vaultSubmissionDeadline` is wall-clock time without an offset
     * ("2026-12-03T14:00:00"); BOSA is Belgian, so it is read as
     * Europe/Brussels. The instant is stored like every other connector's
     * (TED sends explicit offsets and is parsed to an instant as well).
     *
     * @param  array<string, mixed>  $publication
     */
    private function submissionDeadline(array $publication): ?CarbonImmutable
    {
        $deadline = $publication['vaultSubmissionDeadline'] ?? null;

        return is_string($deadline) && $deadline !== ''
            ? CarbonImmutable::parse($deadline, 'Europe/Brussels')
            : null;
    }

    /**
     * Main + additional codes, check digit stripped, de-duplicated.
     *
     * @param  array<string, mixed>  $publication
     * @return list<string>|null
     */
    private function cpvCodes(array $publication): ?array
    {
        $codes = [];

        if (isset($publication['cpvMainCode']['code'])) {
            $codes[] = (string) $publication['cpvMainCode']['code'];
        }

        foreach ($publication['cpvAdditionalCodes'] ?? [] as $additional) {
            if (isset($additional['code'])) {
                $codes[] = (string) $additional['code'];
            }
        }

        if ($codes === []) {
            return null;
        }

        return array_values(array_unique(array_map(TedCpvScope::normalize(...), $codes)));
    }

    /**
     * @param  array<string, mixed>  $publication
     */
    private function resolveBuyer(array $publication, string $evidenceLocator): ?Buyer
    {
        $organisation = $publication['organisation'] ?? null;

        if (! isset($organisation['organisationId'])) {
            return null;
        }

        return Buyer::firstOrCreate(
            [
                'opportunity_source_id' => $this->source->id,
                'external_buyer_id' => (string) $organisation['organisationId'],
            ],
            [
                'display_name' => $this->localized($organisation['organisationNames'] ?? []),
                'evidence_locator' => $evidenceLocator,
                'observed_at' => CarbonImmutable::now(),
            ]
        );
    }

    /**
     * NL, then FR, DE, EN.
     *
     * @param  array<int, array{language?: string, text?: string}>  $entries
     */
    private function localized(array $entries): ?string
    {
        foreach (self::LANGUAGE_PREFERENCE as $language) {
            foreach ($entries as $entry) {
                if (strtoupper((string) ($entry['language'] ?? '')) === $language && trim((string) ($entry['text'] ?? '')) !== '') {
                    return trim((string) $entry['text']);
                }
            }
        }

        return null;
    }

    /**
     * Inferred from the portal SPA's router, not from a documented contract:
     * the URL pattern may change without notice.
     */
    private function evidenceLocator(string $publicationWorkspaceId): string
    {
        return 'https://www.publicprocurement.be/publication-workspaces/'.$publicationWorkspaceId.'/general';
    }
}

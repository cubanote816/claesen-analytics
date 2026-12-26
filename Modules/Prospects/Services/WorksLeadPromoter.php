<?php

declare(strict_types=1);

namespace Modules\Prospects\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\Opportunities\Services\TedEformsClient;
use Modules\Opportunities\Services\TedWinnerContactParser;
use Modules\Opportunities\Support\WinnerContact;
use Modules\Prospects\Models\Prospect;
use Modules\Prospects\Models\WorksLead;
use Modules\Prospects\Models\WorksLeadPromotion;
use Modules\Prospects\Support\ProspectLanguage;
use RuntimeException;
use Throwable;

/**
 * CLA-615 (OPP-025) — promotes a works lead into the CRM, capturing the winner's
 * contact from the award's eForms XML.
 *
 * This is the only place in the system that writes a person's contact details,
 * and it is meant to be a deliberate act: one lead, started by a named user,
 * with the award it came from recorded. That record is the evidence the
 * legitimate-interest test of CLA-442 asks for. **The code can make the
 * processing justifiable; signing it off is not a code decision.**
 *
 * Two schema facts forced decisions, both taken with the user:
 *
 * - `region_id` is nullable now. The eleven regions are Belgian provinces and
 *   93 % of these leads are German or Dutch, so "no region" is the truth.
 *   `country_code` is what replaces it for management.
 * - `type` is set explicitly to `works_company`. The column defaults to
 *   `football_club`, so without this a German contractor would enter the CRM as
 *   a sports club.
 */
final class WorksLeadPromoter
{
    public const TYPE = 'works_company';

    /**
     * The CRM's contact-type options are sports-shaped (headquarters, stadium,
     * club house…). A company's registered address is its headquarters, which is
     * the one that applies without inventing a new vocabulary.
     */
    private const CONTACT_TYPE = 'headquarters';

    public function __construct(
        private readonly TedEformsClient $eforms,
        private readonly TedWinnerContactParser $parser,
    ) {}

    /**
     * Idempotent: promoting a lead that is already in the CRM returns the
     * existing record instead of creating a second prospect for the same
     * company.
     *
     * CLA-621 (OPP-030) — `$language` is what the person chose in the promotion
     * form, which is pre-filled with what the country implies. It has to be set:
     * the campaign email renders in the prospect's language, and the fallback for
     * a missing one is Dutch.
     */
    public function promote(WorksLead $lead, ?User $actor = null, ?string $language = null): WorksLeadPromotion
    {
        $existing = WorksLeadPromotion::query()
            ->where('works_lead_id', $lead->id)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $resolved = $this->resolveContact($lead);

        if ($resolved === null) {
            throw new RuntimeException(
                "Lead {$lead->id} ({$lead->company_name}): none of its awards published a contact for the winner, so there is nothing to call. Nothing was written."
            );
        }

        [$contact, $publicationNumber] = $resolved;

        return DB::transaction(function () use ($lead, $actor, $contact, $publicationNumber, $language): WorksLeadPromotion {
            $countryCode = $contact->countryCode ?? $lead->country_code;

            $prospect = Prospect::create([
                'external_id' => 'works-lead-'.$lead->id,
                'name' => $contact->companyName !== '' ? $contact->companyName : $lead->company_name,
                'type' => self::TYPE,
                'region_id' => null,
                'country_code' => $countryCode,
                // Never null: `ProspectResource` requires a language, and the
                // campaign email falls back to Dutch without one.
                'language' => ProspectLanguage::normalise($language, $countryCode),
                'federation' => null,
                'contact_person' => $contact->contactName,
            ]);

            $prospect->locations()->create([
                'contact_type' => self::CONTACT_TYPE,
                'contact_name' => $contact->contactName,
                'email' => $contact->email,
                'phone' => $contact->phone,
                'address' => $this->addressLine($contact),
            ]);

            return WorksLeadPromotion::create([
                'works_lead_id' => $lead->id,
                'prospect_id' => $prospect->id,
                'publication_number' => $publicationNumber,
                'xml_observed_at' => now(),
                'promoted_by_user_id' => $actor?->id,
                'promoted_at' => now(),
            ]);
        });
    }

    /**
     * Awards are tried newest first: the company's current contact is the one on
     * its most recent win. `winnerNameHint` is the lead's own name, so a notice
     * with several winning parties can never hand back the wrong company.
     *
     * @return array{0: WinnerContact, 1: string}|null
     */
    private function resolveContact(WorksLead $lead): ?array
    {
        $projects = $lead->projects()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        foreach ($projects as $project) {
            try {
                $xml = $this->eforms->fetchXml($project->publication_number);
            } catch (Throwable) {
                // One unreadable award must not block the others.
                continue;
            }

            $contact = $this->parser->parse($xml, $lead->company_name);

            if ($contact !== null) {
                return [$contact, $project->publication_number];
            }
        }

        return null;
    }

    private function addressLine(WinnerContact $contact): ?string
    {
        $cityLine = trim(($contact->postalCode ?? '').' '.($contact->city ?? ''));

        $line = trim(implode(', ', array_filter([$contact->street, $cityLine])));

        return $line === '' ? null : $line;
    }
}

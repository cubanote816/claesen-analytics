<?php

declare(strict_types=1);

namespace Modules\Mailing\Services;

use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;
use Modules\Mailing\Models\CampaignMessage;
use Modules\Mailing\Models\EngagementScore;
use Modules\Prospects\Filament\Resources\Prospects\ProspectResource;
use Modules\Prospects\Models\ContactLog;
use Modules\Prospects\Models\Prospect;

/**
 * CLA-715 (S9b-S9d): on-demand AI summary, next step and draft follow-up for
 * a hot lead, through TextGenerationManager task "lead_summary".
 *
 * Minimal data only: club name, sport, region, language, score, reasons,
 * signals, last human activity date, number of campaign mails received and
 * the method, direction and date of the last contact. Never e-mail
 * addresses, phone numbers, person names, contact notes or campaign text
 * (subjects and template names are free text and can carry personal data).
 * Website contacts (type "lead") are refused before any AI call: their
 * name is a person's name. Nothing is stored or sent.
 */
class LeadSummaryService
{
    public const TASK = 'lead_summary';

    /** Prospect type created by website intake (LeadService): its name is a person, not a club. */
    public const PERSONAL_CONTACT_TYPE = 'lead';

    private const LANGUAGES = ['nl' => 'Dutch', 'fr' => 'French', 'en' => 'English', 'de' => 'German'];

    public function __construct(private readonly TextGenerationManager $ai) {}

    public static function isAllowedFor(Prospect $prospect): bool
    {
        return $prospect->type !== self::PERSONAL_CONTACT_TYPE;
    }

    /**
     * @return array{summary: string, next_step: string, email_subject: string, email_body: string}
     *
     * @throws TextGenerationException
     */
    public function summarize(EngagementScore $score): array
    {
        $prospect = $score->prospect()->with('region')->firstOrFail();

        if (! static::isAllowedFor($prospect)) {
            throw new TextGenerationException('The AI summary is only available for clubs, not for personal website contacts.');
        }

        $draftLanguage = self::LANGUAGES[$prospect->language] ?? self::LANGUAGES['nl'];
        $userLanguage = self::LANGUAGES[app()->getLocale()] ?? self::LANGUAGES['en'];

        $mailsReceived = CampaignMessage::query()->where('prospect_id', $prospect->id)->where('status', 'sent')->count();
        $lastContact = ContactLog::query()->where('prospect_id', $prospect->id)->latest('contacted_at')->first();

        $context = [
            'club' => $prospect->name,
            'sport' => filled($prospect->type) ? ProspectResource::sportLabel($prospect->type) : null,
            'region' => $prospect->region?->name,
            'language' => $prospect->language,
            'engagement_score' => $score->score,
            'reasons' => $score->reasons,
            'signals' => $score->signals,
            'last_human_activity' => $score->last_human_activity_at?->toDateString(),
            'campaign_mails_received' => $mailsReceived,
            'last_contact' => $lastContact === null ? null : [
                'method' => $lastContact->method->value,
                'direction' => $lastContact->direction->value,
                'date' => $lastContact->contacted_at->toDateString(),
            ],
        ];

        $system = 'You help the sales team of Claesen Verlichting, a Belgian contractor for outdoor and sports lighting (LED pitches, halls, parking lots). '
            .'You get facts about a sports club that reacted to a mailing campaign. Use only these facts and do not invent any. '
            ."Write summary and next_step in {$userLanguage}: summary explains in 2 or 3 sentences why the club is a hot lead; next_step is one concrete action for management. "
            ."Write email_subject and email_body in {$draftLanguage}: a short, polite, personal follow-up mail from Claesen Verlichting to the club, with a generic greeting because no person names are given, no placeholders for prices, and a clear invitation to talk.";

        $result = $this->ai->generate(new TextGenerationRequest(
            task: self::TASK,
            prompt: (string) json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            system: $system,
            jsonSchema: [
                'type' => 'object',
                'required' => ['summary', 'next_step', 'email_subject', 'email_body'],
                'properties' => [
                    'summary' => ['type' => 'string', 'description' => 'Why the club is a hot lead, 2 or 3 sentences.'],
                    'next_step' => ['type' => 'string', 'description' => 'One concrete next action for management.'],
                    'email_subject' => ['type' => 'string', 'description' => 'Subject of the follow-up mail.'],
                    'email_body' => ['type' => 'string', 'description' => 'Body of the follow-up mail.'],
                ],
            ],
            maxTokens: 1200,
            temperature: 0.4,
        ));

        return [
            'summary' => (string) $result->json['summary'],
            'next_step' => (string) $result->json['next_step'],
            'email_subject' => (string) $result->json['email_subject'],
            'email_body' => (string) $result->json['email_body'],
        ];
    }
}

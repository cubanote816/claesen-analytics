<?php

declare(strict_types=1);

namespace App\Support\Documentation\Rag;

/**
 * CLA-786: curated synonyms for the docs index. Rules (see docs/rag/README.md):
 *  - domain vocabulary only: what the guides, the UI labels and everyday backoffice talk call the same thing;
 *  - true equivalents, never broader or narrower terms (those would pull wrong guides);
 *  - one language per group, and no term shared between the two languages (Meilisearch synonyms are index-wide);
 *  - lower-case (questions are lower-cased) and no stop words;
 *  - never tuned on evaluation questions.
 * Plurals are listed on their own: Meilisearch does no stemming.
 */
final class DocsSynonyms
{
    /** @var array{en: list<list<string>>, nl: list<list<string>>} */
    public const GROUPS = [
        'en' => [
            ['user', 'account', 'user account'],
            ['users', 'accounts', 'user accounts'],
            ['sign in', 'login', 'log in', 'signing in', 'logging in'],
            ['sign out', 'log out', 'logout'],
            ['microsoft account', 'work account', 'office 365 account'],
            ['forgotten password', 'forgot password', 'password reset', 'reset password', 'lost password'],
            ['two-factor', 'two factor', '2fa', 'mfa', 'two-step verification'],
            ['activation email', 'activation mail', 'invitation email', 'activation link'],
            ['email', 'e-mail'],
            ['permission', 'privilege', 'access right'],
            ['permissions', 'privileges', 'access rights'],
            ['revoke sessions', 'sign out everywhere', 'end sessions'],
            ['session timeout', 'session expired', 'session expires'],
            ['audit log', 'audit trail', 'activity log'],
            ['employee', 'staff member', 'worker'],
            ['employees', 'staff', 'workers', 'personnel'],
            ['hours', 'working hours', 'worked hours', 'timesheet'],
            ['work order', 'job order', 'workorder'],
            ['work orders', 'job orders', 'workorders'],
            ['service request', 'service call', 'fault report', 'malfunction report', 'maintenance request'],
            ['service requests', 'service calls', 'fault reports', 'malfunction reports', 'maintenance requests'],
            ['maintenance record', 'maintenance log', 'maintenance history'],
            ['maintenance plan', 'maintenance schedule'],
            ['luminaire', 'light fixture', 'fixture'],
            ['luminaires', 'light fixtures', 'fixtures'],
            ['luminaire frame', 'fixture frame'],
            ['pole', 'light pole', 'lamp post'],
            ['electrical board', 'electrical panel', 'switchboard', 'distribution board', 'fuse box'],
            ['electrical boards', 'electrical panels', 'switchboards', 'distribution boards', 'fuse boxes'],
            ['client', 'customer'],
            ['clients', 'customers'],
            ['catalog', 'catalogue'],
            ['sync', 'synchronise', 'synchronize', 'synchronisation', 'synchronization'],
            ['billing', 'invoicing'],
            ['billing check', 'billing control', 'invoice check', 'invoice control'],
            ['offer', 'quote', 'quotation'],
            ['offers', 'quotes', 'quotations'],
            ['inspection', 'safety inspection', 'safety check'],
            ['inspections', 'safety inspections', 'safety checks'],
            ['campaign', 'mailing campaign', 'email campaign'],
            ['campaigns', 'mailing campaigns', 'email campaigns'],
            ['audience', 'target group', 'recipient list'],
            ['schedule', 'scheduling', 'send later'],
            ['a/b test', 'split test', 'ab test'],
            ['follow-up', 'follow up', 'followup'],
            ['hot lead', 'hot leads'],
            ['metrics', 'statistics', 'stats'],
            ['template tokens', 'template variables', 'merge fields'],
            ['publish', 'go live', 'put online'],
            ['announcement', 'notice', 'news item'],
            ['consultation request', 'advice request', 'enquiry', 'inquiry'],
            ['translation review', 'translation check'],
            ['media slots', 'image slots', 'photo slots'],
            ['ai', 'artificial intelligence'],
            ['bi', 'business intelligence'],
        ],
        'nl' => [
            ['gebruiker', 'gebruikersaccount', 'inlogaccount'],
            ['gebruikers', 'gebruikersaccounts', 'inlogaccounts'],
            ['inloggen', 'aanmelden', 'inlog'],
            ['uitloggen', 'afmelden'],
            ['microsoft-account', 'werkaccount', 'office 365-account'],
            ['wachtwoord vergeten', 'wachtwoord kwijt', 'wachtwoord resetten', 'wachtwoord herstellen'],
            ['tweestapsverificatie', 'tweefactorauthenticatie', 'twee-factor-authenticatie'],
            ['activatiemail', 'activatie-e-mail', 'activatiebericht', 'uitnodigingsmail', 'activatielink'],
            ['recht', 'permissie', 'toegangsrecht', 'bevoegdheid', 'machtiging'],
            ['rechten', 'permissies', 'toegangsrechten', 'bevoegdheden', 'machtigingen'],
            ['sessies intrekken', 'overal uitloggen', 'sessies beëindigen'],
            ['sessie verloopt', 'sessie verlopen', 'sessie time-out'],
            ['auditlogboek', 'auditlog', 'activiteitenlogboek'],
            ['medewerker', 'werknemer', 'personeelslid'],
            ['medewerkers', 'werknemers', 'personeel', 'personeelsleden'],
            ['uren', 'werkuren', 'gewerkte uren', 'urenregistratie'],
            ['werkorder', 'werkbon', 'werkopdracht'],
            ['werkorders', 'werkbonnen', 'werkopdrachten'],
            ['servicemelding', 'storingsmelding', 'probleemmelding', 'serviceverzoek', 'onderhoudsverzoek'],
            ['servicemeldingen', 'storingsmeldingen', 'probleemmeldingen', 'serviceverzoeken', 'onderhoudsverzoeken'],
            ['onderhoudsregistratie', 'onderhoudslogboek', 'onderhoudshistorie'],
            ['onderhoudsregistraties', 'onderhoudslogboeken'],
            ['onderhoudsplan', 'onderhoudsschema'],
            ['onderhoudsplannen', 'onderhoudsschema\'s'],
            ['armatuur', 'lamp', 'lichtarmatuur', 'verlichtingsarmatuur', 'lichtpunt'],
            ['armaturen', 'lampen', 'lichtarmaturen', 'verlichtingsarmaturen', 'lichtpunten'],
            ['armatuurframe', 'lampframe'],
            ['armatuurframes', 'lampframes'],
            ['mast', 'paal', 'lichtmast'],
            ['elektriciteitsbord', 'schakelkast', 'verdeelkast', 'meterkast', 'stroomkast', 'verdeelbord'],
            ['elektriciteitsborden', 'schakelkasten', 'verdeelkasten', 'meterkasten', 'stroomkasten', 'verdeelborden'],
            ['klant', 'opdrachtgever'],
            ['klanten', 'opdrachtgevers'],
            ['synchroniseren', 'synchronisatie', 'syncen'],
            ['factuur', 'factuurnota'],
            ['facturatie', 'facturering'],
            ['facturatiecontrole', 'factuurcontrole', 'facturatie controle'],
            ['offerte', 'prijsofferte', 'prijsopgave'],
            ['offertes', 'prijsoffertes', 'prijsopgaven'],
            ['inspectie', 'keuring', 'veiligheidscontrole'],
            ['inspecties', 'keuringen', 'veiligheidscontroles'],
            ['checklist', 'controlelijst'],
            ['checklists', 'controlelijsten'],
            ['campagne', 'mailcampagne', 'e-mailcampagne'],
            ['campagnes', 'mailcampagnes', 'e-mailcampagnes'],
            ['doelgroep', 'ontvangerslijst', 'mailinglijst', 'verzendlijst'],
            ['inplannen', 'schedulen', 'verzending plannen'],
            ['a/b-test', 'splittest', 'ab-test'],
            ['opvolgcampagne', 'vervolgcampagne'],
            ['statistieken', 'statistiek'],
            ['sjabloon', 'template', 'e-mailtemplate'],
            ['sjablonen', 'templates', 'e-mailtemplates'],
            ['sjabloonvariabelen', 'sjabloontokens', 'placeholders'],
            ['publiceren', 'online zetten', 'live zetten'],
            ['mededeling', 'aankondiging', 'nieuwsbericht'],
            ['mededelingen', 'aankondigingen', 'nieuwsberichten'],
            ['adviesaanvraag', 'contactaanvraag', 'informatieaanvraag'],
            ['adviesaanvragen', 'contactaanvragen', 'informatieaanvragen'],
            ['vertaalreview', 'vertaalcontrole'],
            ['mediaslot', 'afbeeldingsslot', 'fotoslot'],
            ['mediaslots', 'afbeeldingsslots', 'fotoslots'],
            ['kunstmatige intelligentie', 'artificiële intelligentie'],
        ],
    ];

    /**
     * The Meilisearch `synonyms` setting: every term maps to all the other terms of its group(s).
     *
     * @return array<string, list<string>>
     */
    public static function settings(): array
    {
        $map = [];
        foreach (self::GROUPS as $groups) {
            foreach ($groups as $group) {
                foreach ($group as $term) {
                    $map[$term] = array_values(array_unique([...($map[$term] ?? []), ...array_diff($group, [$term])]));
                }
            }
        }
        ksort($map);

        return $map;
    }
}

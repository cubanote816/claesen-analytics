<?php

return [
    'model_label' => 'Prospect',
    'plural_model_label' => 'Prospecten',
    'navigation_group' => 'Groei & Acquisitie',

    'tabs' => [
        'real_prospects' => 'Echte Prospecten',
        'testers' => 'Testers (Management)',
        'all' => 'Alle',
    ],

    'sections' => [
        'contact_history' => 'Contactgeschiedenis',
        'club_info' => 'Club Informatie',
        'marketing_targets' => 'Marketing Doelwitten',
        'sync_details' => 'Sync Details',
        'logs' => 'Logs / Events',
        'logs_desc' => 'Gedetailleerde weergave van de gebeurtenissen tijdens de uitvoering.',
        'mailing_details' => 'Mailing Details',
        'mail_details' => 'Mailing Details',
        'snapshot' => 'Snapshot',
        'snapshot_desc' => 'De exacte inhoud van de verzonden e-mail.',
        'campaign_summary' => 'Campagne Samenvatting',
        'recipients' => 'Ontvangers',
    ],

    'fields' => [
        'last_contacted_at' => 'Laatste contact',
        'contacted' => 'Gecontacteerd',
        'name' => 'Naam van de Club',
        'region' => 'Regio',
        'federation' => 'Federatie',
        'language' => 'Taal',
        'contact_person' => 'Secretaris / Contactpersoon',
        'channel' => 'Kanaal',
        'website' => 'Website',
        'vat_number' => 'BTW Nummer',
        'cafca_id' => 'CAFCA Relatie ID',
        'locations' => 'Locaties',
        'contact_type' => 'Type Contact',
        'contact_name' => 'Naam Contactpersoon',
        'email' => 'E-mail',
        'phone' => 'Telefoonnummer',
        'address' => 'Adres',
        'logo' => 'Logo',
        'has_email' => 'Heeft E-mailadres',
        'locations_count' => 'Locaties',
        'command' => 'Commando',
        'status' => 'Status',
        'started_by' => 'Gestart door',
        'logged_by' => 'Geregistreerd door',
        'items' => 'Items',
        'started_at' => 'Gestart op',
        'finished_at' => 'Klaar op',
        'total_items' => 'Totaal Items processed',
        'last_activity' => 'Laatste Activiteit',
        'prospect' => 'Prospect',
        'template' => 'Template / Campagne',
        'sent_at' => 'Verzonden op',
        'error_message' => 'Foutmelding',
        'subject' => 'Onderwerp',
        'body' => 'Inhoud',
        'type_sport' => 'Type Sport',
        'description' => 'Beschrijving / Doelstelling',
        'total_count' => 'Totaal',
        'success_count' => 'Succes',
        'failed_count' => 'Fout',
        'skipped_count' => 'Overgeslagen',
        'unsubscribed_at' => 'Inschrijvingsstatus',
        'is_tester' => 'Tester (Testomgeving)',
        'is_tester_helper' => 'Markeer als test prospect voor het management',
        'tester' => 'Tester',
    ],

    'options' => [
        'contact_directions' => [
            'inbound' => 'Inkomend (zij namen contact op)',
            'outbound' => 'Uitgaand (wij namen contact op)',
        ],
        'contact_methods' => [
            'phone' => 'Telefoon',
            'email' => 'E-mail',
            'in_person' => 'Persoonlijk',
            'website_form' => 'Websiteformulier',
            'other' => 'Andere',
        ],
        'contact_status' => [
            'contacted' => 'Gecontacteerd',
            'not_contacted' => 'Niet gecontacteerd',
            'never' => 'Nooit',
        ],
        'contact_types' => [
            'headquarters' => 'Hoofdkantoor',
            'stadium' => 'Stadion',
            'venue_name' => 'Locatie Naam',
            'club_house' => 'Clubhuis',
            'contact_person' => 'Contactpersoon',
            'other' => 'Andere',
        ],
        'languages' => [
            'nl' => 'Nederlands',
            'fr' => 'Frans',
            'en' => 'Engels',
            'de' => 'Duits',
        ],
        'status' => [
            'pending' => 'In wachtrij...',
            'running' => 'Bezig...',
            'completed' => 'Voltooid',
            'failed' => 'Mislukt',
            'sent' => 'Verzonden',
            'skipped' => 'Overgeslagen (Geen e-mail)',
            'active' => 'Actief',
            'unsubscribed' => 'Uitgeschreven',
            'all' => 'Alle',
        ],
        'sport_types' => [
            'football_club' => 'Voetbal',
            'athletics_club' => 'Atletiek',
            'tennis_padel_club' => 'Tennis & Padel',
            'hockey_club' => 'Hockey',
            'table_tennis_club' => 'Tafeltennis',
            'sports_infrastructure' => 'Sportinfrastructuur',
        ],
    ],

    'actions' => [
        'mark_contacted' => [
            'label' => 'Contact registreren',
            'form' => [
                'contacted_at' => 'Datum en tijd',
                'direction' => 'Richting',
                'method' => 'Methode',
                'note' => 'Notitie',
            ],
        ],
        'remove_contact' => [
            'label' => 'Contactregistratie verwijderen',
            'form' => [
                'entry' => 'Te verwijderen registratie',
            ],
            'confirm' => 'Alleen de geselecteerde registratie wordt verwijderd. De overige contactregistraties blijven ongewijzigd.',
        ],
        'execute_campaign' => [
            'label' => 'Start Mailing Campagne',
            'view_campaign' => 'Campagne bekijken',
            'form' => [
                'template' => 'Kies E-mail Sjabloon',
                'description' => 'Campagne Beschrijving',
                'description_placeholder' => 'Bijv: Opvolging beurs of Introductie nieuwe catalogus...',
            ],
        ],
        'sync_master' => [
            'label' => 'Sync Alles (Master)',
        ],
        'individual_sync' => [
            'label' => 'Individuele Sync',
            'rbfa' => 'Sync RBFA (Voetbal)',
            'lbfa' => 'Sync LBFA (Atletiek FR)',
            'val' => 'Sync VAL (Atletiek NL)',
            'hockey' => 'Sync Hockey (VHL/LFH)',
            'tpv' => 'Sync Tennis & Padel (TPV)',
            'aft' => 'Sync AFT (Tennis FR)',
        ],
        'apply_filters' => 'Filters Toepassen',
        'mark_failed' => [
            'label' => 'Als Mislukt Markeren',
        ],
        'mark_completed' => [
            'label' => 'Als Voltooid Markeren',
        ],
        'back_to_list' => 'Terug naar Lijst',
    ],

    'notifications' => [
        'contact_logged' => [
            'title' => 'Contact geregistreerd',
        ],
        'contact_removed' => [
            'title' => 'Contactregistratie verwijderd',
        ],
        'no_prospects_selected' => [
            'title' => 'Geen prospecten geselecteerd',
            'body' => 'Selecteer minstens één prospect om een mailing te starten.',
        ],
        'all_prospects_unsubscribed' => [
            'title' => 'Alle geselecteerde prospecten zijn uitgeschreven',
            'body' => 'Geen van de geselecteerde prospecten kan e-mails ontvangen. Verwijder ze eerst uit de onderdrukkingslijst.',
        ],
        'campaign_started' => [
            'title' => 'Verzending op de achtergrond',
            'body' => 'Er worden :count e-mails op de achtergrond verzonden. Je kunt gewoon doorwerken; we laten het weten als het klaar is.',
        ],
        'campaign_sent_to_review' => [
            'title' => 'Campagne Ter Beoordeling Verzonden',
            'body' => 'De campagne is aangemaakt en ter beoordeling verzonden. Een goedkeurder moet ze goedkeuren voordat ze wordt verzonden.',
        ],
        'campaign_template_invalid' => [
            'title' => 'Campagne Niet Aangemaakt',
            'body' => ':reason',
        ],
        'partial_skip' => [
            'title' => 'Campagne Gestart',
            'body' => 'Let op: :unsubscribed van de :total geselecteerde prospecten zijn uitgeschreven en worden overgeslagen.',
        ],
        'master_sync_started' => [
            'title' => 'Master Sync Gestart',
            'body' => 'Alle federaties worden nu sequentieel op de achtergrond gesynchroniseerd.',
        ],
        'sync_started' => [
            'title' => 'Synchronisatie Gestart',
            'body' => 'De taak :command wordt uitgevoerd in de achtergrond.',
        ],
        'manually_failed' => [
            'title' => 'Status bijgewerkt naar Mislukt',
        ],
        'manually_completed' => [
            'title' => 'Status bijgewerkt naar Voltooid',
        ],
        'sync_blocked_master' => [
            'title' => 'Master sync is actief',
            'body' => 'Wacht tot de master sync klaar is voordat je een individuele sync start.',
        ],
        'sync_already_running' => [
            'title' => 'Sync loopt al',
        ],
        'sync_blocked_any' => [
            'title' => 'Er lopen al syncs',
            'body' => 'Wacht tot alle actieve synchronisaties klaar zijn voordat je een master sync start.',
        ],
        'no_emails_found' => [
            'title' => 'Geen e-mailadressen gevonden',
            'body' => 'De geselecteerde prospecten hebben geen locaties met geregistreerde e-mailadressen.',
        ],
        'error_mailer' => 'Fout bij het verzenden van de campagne via de mailer service.',
    ],

    'contact_history' => [
        'empty' => 'Voor deze prospect is nog geen contact geregistreerd.',
    ],

    'sync_history' => [
        'model_label' => 'Synchronisatie',
        'plural_model_label' => 'Sincronisatie Beheer',
        'logs' => [
            'master_requested' => 'Master-synchronisatie aangevraagd via het paneel.',
            'manually_failed' => 'De synchronisatie is handmatig als MISLUKT gemarkeerd door een administrator.',
            'manually_completed' => 'De synchronisatie is handmatig als VOLTOOID gemarkeerd door een administrator.',
        ],
    ],

    'mail_log' => [
        'model_label' => 'Ontvanger Log',
        'plural_model_label' => 'Ontvangers',
    ],

    'mail_campaign' => [
        'model_label' => 'Mailing Campagne',
        'plural_model_label' => 'Mail History',
    ],

    'defaults' => [
        'region' => 'Vlaanderen',
    ],

    'unsubscribe' => [
        'link' => 'Uitschrijven',
        'text' => 'Wilt u deze e-mails niet meer ontvangen?',
        'success_title' => 'Uitgeschreven',
        'success_body' => 'U bent succesvol uitgeschreven uit onze mailinglijst.',
        'confirmation_button' => 'Bevestig Uitschrijving',
    ],
    // CLA-613 (OPP-023): de bellijst. Bewust een eigen blok en niet onder
    // 'Prospecten' -- deze bedrijven zijn geen abonnees en mogen nooit als
    // campagne-publiek behandeld worden.
    'works_lead' => [
        'navigation' => 'Werf-leads',
        'model_label' => 'Werf-lead',
        'plural_model_label' => 'Werf-leads',
        'no_identifier' => 'Geen identificatie gepubliceerd',
        'beta_tooltip' => 'In ontwikkeling (BETA). De gegevens en de promotiestap kunnen nog veranderen. :count bedrijven in de lijst.',
        'boundary_notice' => 'Deze bedrijven zijn geen campagne-abonnees en hebben zich niet ingeschreven. Het is een bellijst: aannemers, architecten en ingenieurs die net een opdracht hebben gewonnen. Promoot een lead naar een prospect voordat je contact opneemt.',
        'actions' => [
            'promote' => 'Promoveer naar prospect',
            'promote_heading' => 'Dit bedrijf als prospect opnemen?',
            'promote_confirmation' => 'Hiermee wordt de contactpersoon van de winnende partij — naam, e-mailadres en telefoonnummer — uit het aanbestedingsdossier in het CRM opgeslagen. Doe dit alleen als u van plan bent contact op te nemen. De herkomst (welke opdracht, wanneer gelezen, door wie) wordt vastgelegd.',
            'promote_confirm' => 'Ja, opnemen als prospect',
            'promoted' => 'Opgenomen als prospect',
            'promoted_from' => 'Contactgegevens gelezen uit opdracht :award.',
            'promote_failed' => 'Opnemen mislukt',
            'view_contract' => 'Bekijk opdracht',
            'close' => 'Sluiten',
            'view_on_ted' => 'Bekijk deze opdracht op TED',
            'view_on_ted_help' => 'De bron: de aankondiging zoals TED ze publiceert.',
            'language_help' => 'De e-mails naar dit bedrijf vertrekken in deze taal — de taal van de prospect, niet die van het systeem.',
        ],
        'sections' => [
            'company' => 'Bedrijf',
            'projects' => 'Gewonnen opdrachten',
            'boundary' => 'Scheiding van prospecten',
        ],
        'fields' => [
            'company_name' => 'Bedrijf',
            'company_identifier' => 'Identificatie',
            'country' => 'Land',
            'projects_count' => 'Opdrachten',
            'first_seen_at' => 'Eerst gezien',
            'last_seen_at' => 'Laatst gezien',
            'publication_number' => 'Publicatienummer',
            'title' => 'Opdracht',
            'buyer' => 'Aanbesteder',
            'value' => 'Waarde',
            'published_at' => 'Gepubliceerd',
            'cpv_codes' => 'CPV-codes',
            'observed_at' => 'Gelezen op',
        ],
    ],
];

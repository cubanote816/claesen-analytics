---
module: Mailing
title: Handleiding Mailing
navigation_label: Mailing
locale: nl
summary: Hoe je e-mailcampagnes aanmaakt, goedkeurt, verstuurt en opvolgt, en e-mailsjablonen beheert.
---
## Overzicht {#overview}

De module Mailing verstuurt e-mailcampagnes naar prospects. Je kiest een [e-mailsjabloon](#email-templates), bepaalt wie de mail krijgt ([doelgroep](#audience)), laat de campagne goedkeuren en verstuurt ze. Daarna volg je de resultaten op in de [statistieken](#metrics) en de [lijst met ontvangers](#recipient-pages).

Je vindt de module op twee plaatsen in het menu:

- Campagnes: [[nav:navigation.groups.mailing > mailing::resource.campaign.plural_model_label]]
- E-mailsjablonen: [[nav:mailing::resource.navigation_group > mailing::resource.plural_model_label]]

Beide items staan in een andere menugroep. Zo is het menu nu opgebouwd.

In het kort: [maak een sjabloon](#action-email-template-create), [maak een campagne](#action-campaign-create), [dien ze in](#action-campaign-submit), [keur ze goed](#action-campaign-approve) en [verstuur ze](#action-campaign-send_now). De volledige weg staat in [de levenscyclus van een campagne](#campaign-lifecycle).

## Wie mag wat {#access}

Iedereen die het adminpaneel kan gebruiken, kan de module Mailing openen, behalve gebruikers met de rol technician. Deze handleiding volgt dezelfde regel.

De rollen campaign manager en marketer geven enkel rechten in Mailing. Om het adminpaneel te openen heeft een gebruiker daarnaast een paneelrol nodig, zoals admin of viewer.

| Actie | Wie |
| --- | --- |
| Campagnes en resultaten bekijken | Iedereen met toegang |
| [[action:filament-actions::create.single.label?label=mailing::resource.campaign.model_label]] en [[action:mailing::resource.actions.submit_review]] | Admin, campaign manager, marketer |
| [[action:mailing::resource.actions.approve]] en [[action:mailing::resource.actions.send_now]] | Admin, campaign manager |
| [[action:mailing::resource.actions.cancel]] | Enkel admin |
| [[action:mailing::suppression.actions.suppress]] | Alleen admin |
| E-mailsjablonen beheren | Iedereen met toegang |

Een super admin mag alles. Een marketer kan een campagne nooit goedkeuren: een campagne van een marketer heeft altijd een campaign manager of admin nodig. Een knop waarvoor je geen rechten hebt, wordt gewoon niet getoond.

## De levenscyclus van een campagne {#campaign-lifecycle}

Een campagne doorloopt deze stappen:

1. [Maak de campagne aan](#action-campaign-create). Ze start als [[enum:Modules\Mailing\Enums\CampaignStatus::draft]].
2. [Dien ze in voor beoordeling](#action-campaign-submit). De status wordt [[enum:Modules\Mailing\Enums\CampaignStatus::review]].
3. Een campaign manager of admin [keurt ze goed](#action-campaign-approve). De status wordt [[enum:Modules\Mailing\Enums\CampaignStatus::approved]]. Wie mag goedkeuren, kan een concept ook rechtstreeks goedkeuren, zonder beoordelingsstap.
4. De campagne wordt verstuurd: ofwel met [Nu verzenden](#action-campaign-send_now), ofwel automatisch op het [ingeplande moment](#scheduling). Tijdens het versturen is de status [[enum:Modules\Mailing\Enums\CampaignStatus::sending]].
5. Als alle mails verwerkt zijn, wordt de campagne [[enum:Modules\Mailing\Enums\CampaignStatus::completed]]. Is er niets verstuurd en is minstens één mail mislukt, dan wordt ze [[enum:Modules\Mailing\Enums\CampaignStatus::failed]].

Een concept, een campagne in beoordeling en een goedgekeurde campagne kunnen nog [geannuleerd](#action-campaign-cancel) worden (enkel admin). Alle statussen staan in [Campagnestatussen](#statuses).

Goed om te weten:

- Een campagne heeft geen bewerkpagina. Controleer het formulier dus goed voor je het aanmaakt.
- Er is geen knop om een campagne terug naar concept te zetten.
- Je kan een campagne niet annuleren terwijl ze verstuurd wordt.
- Het versturen gebeurt op de achtergrond, zie [Achtergrondtaken](#background-jobs).

## Campagnestatussen {#statuses}

| Status | Betekenis |
| --- | --- |
| [[enum:Modules\Mailing\Enums\CampaignStatus::draft]] | Net aangemaakt. Kan ingediend, goedgekeurd of geannuleerd worden. |
| [[enum:Modules\Mailing\Enums\CampaignStatus::review]] | Wacht op goedkeuring. |
| [[enum:Modules\Mailing\Enums\CampaignStatus::approved]] | Klaar om te versturen, handmatig of op het ingeplande moment. |
| [[enum:Modules\Mailing\Enums\CampaignStatus::sending]] | De mails worden verstuurd. |
| [[enum:Modules\Mailing\Enums\CampaignStatus::completed]] | Afgerond. |
| [[enum:Modules\Mailing\Enums\CampaignStatus::failed]] | Afgerond zonder dat één mail verstuurd is, terwijl minstens één mail mislukte. |
| [[enum:Modules\Mailing\Enums\CampaignStatus::cancelled]] | Geannuleerd. Definitief. |

De campagnelijst ververst zichzelf om de 5 seconden, zodat je de status ziet veranderen zonder de pagina te herladen. Je kan de lijst filteren op [[label:mailing::resource.fields.status]].

## Een campagne aanmaken {#action-campaign-create}

Open [[nav:navigation.groups.mailing > mailing::resource.campaign.plural_model_label]] en klik op [[action:filament-actions::create.single.label?label=mailing::resource.campaign.model_label]]. Het formulier heeft deze secties:

**[[label:mailing::resource.sections.campaign_details]]**

- [[label:mailing::resource.fields.template]]: het e-mailsjabloon dat je gebruikt. De campagne neemt op dit moment een kopie van het onderwerp en de tekst. Latere wijzigingen aan de tekst van het sjabloon hebben geen invloed op deze campagne. De categorie en voorkeurscategorie van het sjabloon worden opnieuw gelezen wanneer de campagne [goedgekeurd](#action-campaign-approve) wordt.
- [[label:mailing::resource.fields.description]]: de naam van de campagne, zoals je ze in de lijst ziet.
- [[label:mailing::resource.fields.subject]]: ingevuld vanuit het sjabloon. Je kan het enkel voor deze campagne aanpassen.

**[[label:mailing::resource.sections.ab_test]]**: standaard ingeklapt, zie [A/B-test op onderwerp](#ab-test).

**[[label:mailing::resource.sections.audience]]**: zie [Doelgroep](#audience) en [Inplannen](#scheduling).

**[[label:mailing::resource.sections.followup]]**: standaard ingeklapt, zie [Opvolgcampagnes](#follow-up).

Na het opslaan staat de campagne als [[enum:Modules\Mailing\Enums\CampaignStatus::draft]] en kom je op de [detailpagina](#action-campaign-view). De volgende stap is [Indienen voor beoordeling](#action-campaign-submit) of, als je dat mag, [Goedkeuren](#action-campaign-approve).

## Doelgroep {#audience}

In [[label:mailing::resource.sections.audience]] kies je [[label:mailing::resource.fields.audience_type]]:

- [[enum:Modules\Mailing\Enums\AudienceType::all_subscribed]]: elke ingeschreven prospect. Prospects zonder e-mailadres worden bij het verzenden overgeslagen.
- [[enum:Modules\Mailing\Enums\AudienceType::segment]]: prospects die aan de regels voldoen die je opstelt. Kies bij [[label:mailing::resource.fields.segment_operator]] of alle regels of minstens één regel moet kloppen, en klik voor elke regel op [[action:mailing::resource.actions.add_rule]]. Een regel is één van:
  - [[label:mailing::resource.fields.rule_has_event]]: bijvoorbeeld prospects die in een bepaalde campagne geklikt hebben, eventueel binnen de laatste N dagen.
  - [[label:mailing::resource.fields.rule_has_no_event]]: het omgekeerde.
  - [[label:mailing::resource.fields.rule_prospect_field]]: taal, federatie of regio komt overeen met een waarde. Bij [[label:mailing::resource.fields.rule_operator_in]] kan je een lijst met komma's typen, bijvoorbeeld `RBFA,LBFA`. Spaties rond de items zijn toegestaan en lege items worden genegeerd.
- [[enum:Modules\Mailing\Enums\AudienceType::manual]]: je kiest zelf de contacten bij [[label:mailing::resource.fields.manual_prospects]]. Enkel ingeschreven contacten met een e-mailadres kunnen gekozen worden.

Klik op [[action:mailing::resource.actions.preview_audience]] om de doelgroep te controleren voor je de campagne aanmaakt. Zie [Voorbeeld van de doelgroep](#action-campaign-preview_audience).

Prospects die zich afgemeld hebben, die de voorkeurscategorie van het sjabloon uitgeschakeld hebben of waarvan het adres geblokkeerd is (bijvoorbeeld na een hard bounce), krijgen de mail nooit, ook al passen ze in de doelgroep. Afgemelde en geblokkeerde prospects worden al vóór het verzenden weggelaten, dus meestal staan ze niet in de [lijst met ontvangers](#recipient-pages). Contacten die tijdens het verzenden overgeslagen worden (bijvoorbeeld zonder e-mailadres) staan er wel, met de status [[label:prospects::resource.options.status.skipped]].

## [[action:mailing::resource.actions.preview_audience]] {#action-campaign-preview_audience}

In de sectie doelgroep van het aanmaakformulier. Er opent een venster met het aantal ontvangers en de eerste 100 daarvan (club, sport, federatie, regio, taal, contactpersoon en e-mailadressen). Zijn het er meer, dan zie je hoeveel er nog bijkomen.

Het venster herinnert je er ook aan dat bij het echte versturen nog een paar contacten kunnen wegvallen: afgemelde categorieën en geblokkeerde adressen. Met [[action:mailing::resource.actions.close]] ga je terug naar het formulier.

## Inplannen {#scheduling}

Vul [[label:mailing::resource.fields.scheduled_at]] in om de campagne automatisch op een gekozen moment te versturen. De tijd is in de tijdzone Europe/Brussels (het veld [[label:mailing::resource.fields.timezone]] ligt vast). De datum mag niet in het verleden liggen.

- Met een datum: zodra de campagne [goedgekeurd](#action-campaign-approve) is, wordt ze op dat moment verstuurd zonder verdere actie. De knop [[action:mailing::resource.actions.send_now]] is dan niet beschikbaar.
- Zonder datum: je verstuurt ze zelf met [Nu verzenden](#action-campaign-send_now).

De planner controleert elke minuut, zie [Achtergrondtaken](#background-jobs).

## A/B-test op onderwerp {#ab-test}

Met een A/B-test probeer je twee onderwerpen uit op een klein deel van de doelgroep en verstuur je het beste naar de rest. Open [[label:mailing::resource.sections.ab_test]] en vul [[label:mailing::resource.fields.ab_subject_b]] in. Het onderwerp van de campagne wordt variant A. Laat variant B leeg als je geen test wil.

- [[label:mailing::resource.fields.ab_split_percent]]: standaard 10, maximum 50. Bij 10 krijgt 10% variant A en 10% variant B. De overige 80% krijgt de winnaar.
- [[label:mailing::resource.fields.ab_winner_after_hours]]: standaard 4. Na deze tijd kiest het systeem de winnaar.

De winnaar is de variant met het hoogste klikpercentage (unieke klikken). Bij een gelijkstand wint A. Deze controle loopt elke 5 minuten, zie [Achtergrondtaken](#background-jobs).

## Opvolgcampagnes {#follow-up}

Een opvolgcampagne stuurt automatisch een tweede campagne naar een deel van de doelgroep van de eerste. Open [[label:mailing::resource.sections.followup]] in het formulier van de eerste campagne:

- [[label:mailing::resource.fields.followup_campaign]]: kies een campagne die al goedgekeurd is. Ze wordt verstuurd naar de doelgroep van deze campagne.
- [[label:mailing::resource.fields.followup_trigger]]: wie de opvolging krijgt: [[enum:Modules\Mailing\Enums\FollowUpTrigger::clicked]], [[enum:Modules\Mailing\Enums\FollowUpTrigger::not_clicked]], [[enum:Modules\Mailing\Enums\FollowUpTrigger::opened]] of [[enum:Modules\Mailing\Enums\FollowUpTrigger::not_opened]]. Openingen zijn een zwak signaal, kies dus liever voor klikken.
- [[label:mailing::resource.fields.followup_delay_hours]]: standaard 24. Bijvoorbeeld 72 is drie dagen nadat de eerste campagne afgerond is.

Een opvolgcampagne wordt door het systeem verstuurd, dus [Nu verzenden](#action-campaign-send_now) is daarvoor niet beschikbaar. De controle loopt elke 5 minuten, zie [Achtergrondtaken](#background-jobs).

## De campagnepagina {#action-campaign-view}

Klik op [[action:filament-actions::view.single.label]] bij een rij in de lijst om een campagne te openen. De pagina bevat:

- Actieknoppen bovenaan: [[action:mailing::resource.actions.submit_review]], [[action:mailing::resource.actions.approve]], [[action:mailing::resource.actions.send_now]] en [[action:mailing::resource.actions.cancel]]. Je ziet enkel de knoppen die passen bij de huidige status en je rol. Elke knop vraagt om bevestiging.
- [[label:mailing::resource.sections.campaign_summary]]: omschrijving, status, wie ze gestart heeft, type en grootte van de doelgroep, en de totalen ([[label:mailing::resource.fields.total_count]], [[label:mailing::resource.fields.success_count]], [[label:mailing::resource.fields.failed_count]]). [[label:mailing::resource.fields.audience_recipients]] wordt live berekend op basis van de doelgroepregels zoals ze nu zijn. [[label:mailing::resource.fields.total_count]] is het aantal ontvangers van de effectieve verzending. Die twee kunnen verschillen, bijvoorbeeld als mensen sinds de verzending zijn in- of uitgeschreven, of als de campagne nog niet verstuurd is (zoals 2.378 tegenover 4).
- [[label:mailing::resource.sections.approval]]: wie en wanneer goedgekeurd heeft. Zichtbaar zodra de campagne goedgekeurd is.
- [[label:mailing::resource.sections.snapshot]]: het onderwerp en de tekst zoals ze in deze campagne gebruikt worden, met [[action:mailing::resource.actions.view_full_content]].
- Onderaan de [statistieken](#metrics).
- De sectie [[label:prospects::resource.sections.recipients]] onderaan de campagnepagina, zie [Ontvangerspagina's](#recipient-pages).

Dezelfde knoppen voor indienen, goedkeuren, versturen en annuleren staan ook bij de rijen van de campagnelijst.

## [[action:mailing::resource.actions.submit_review]] {#action-campaign-submit}

Beschikbaar voor een campagne met status [[enum:Modules\Mailing\Enums\CampaignStatus::draft]] voor admins, campaign managers en marketers. Na bevestiging wordt de status [[enum:Modules\Mailing\Enums\CampaignStatus::review]] en zie je de melding "[[label:mailing::resource.notifications.submitted_review]]". Daarna [keurt](#action-campaign-approve) een campaign manager of admin ze goed.

## [[action:mailing::resource.actions.approve]] {#action-campaign-approve}

Beschikbaar voor campagnes met status [[enum:Modules\Mailing\Enums\CampaignStatus::draft]] of [[enum:Modules\Mailing\Enums\CampaignStatus::review]] voor admins en campaign managers. Wie mag goedkeuren, kan de beoordelingsstap overslaan. Na bevestiging wordt de status [[enum:Modules\Mailing\Enums\CampaignStatus::approved]] en worden goedkeurder en tijdstip bewaard in [[label:mailing::resource.sections.approval]].

Bij het goedkeuren wordt het sjabloon opnieuw gecontroleerd. De campagne heeft een sjabloon nodig, en een commercieel sjabloon heeft een geldige voorkeurscategorie nodig. Mislukt de controle, dan zie je "[[label:mailing::resource.notifications.approve_failed]]" met de reden, en blijft de campagne zoals ze was. Pas het sjabloon aan (zie [E-mailsjablonen](#email-templates)) en maak zo nodig een nieuwe campagne aan.

Na goedkeuring: [verstuur nu](#action-campaign-send_now) of wacht op het [ingeplande moment](#scheduling).

## [[action:mailing::resource.actions.send_now]] {#action-campaign-send_now}

Beschikbaar voor een campagne met status [[enum:Modules\Mailing\Enums\CampaignStatus::approved]] zonder ingeplande datum, voor admins en campaign managers. Opvolgcampagnes kunnen niet op deze manier verstuurd worden. De bevestiging zegt: "[[label:mailing::resource.actions.send_now_confirm]]"

Na bevestiging:

1. Een melding "[[label:mailing::resource.notifications.sent_now]]" blijft op het scherm staan. Je kan gewoon verder werken.
2. De status wordt [[enum:Modules\Mailing\Enums\CampaignStatus::sending]].
3. Wanneer de campagne klaar is, krijg je een melding met het aantal verstuurde, mislukte en overgeslagen mails, en een melding in het belletje met een knop [[action:mailing::resource.actions.view_campaign]]. Mislukt de campagne, dan krijg je op dezelfde manier een melding daarover.

Kan de campagne niet in de wachtrij gezet worden, dan zie je "[[label:mailing::resource.notifications.send_now_failed]]". De campagne blijft goedgekeurd en je kan het later opnieuw proberen. Heeft iemand anders ze al gestart, dan zie je "[[label:mailing::resource.notifications.send_now_unavailable]]".

## [[action:mailing::resource.actions.cancel]] {#action-campaign-cancel}

Enkel admin. Beschikbaar voor campagnes met status [[enum:Modules\Mailing\Enums\CampaignStatus::draft]], [[enum:Modules\Mailing\Enums\CampaignStatus::review]] of [[enum:Modules\Mailing\Enums\CampaignStatus::approved]]. De bevestiging waarschuwt: "[[label:mailing::resource.actions.cancel_confirm]]" De campagne wordt [[enum:Modules\Mailing\Enums\CampaignStatus::cancelled]]. Een campagne die al verstuurd wordt of afgerond is, kan je niet annuleren.

## [[action:mailing::resource.actions.view_full_content]] {#action-campaign-view_full_content}

In [[label:mailing::resource.sections.snapshot]] op de [campagnepagina](#action-campaign-view). Het opent het volledige onderwerp en de volledige tekst van de campagnekopie, in het venster "[[label:mailing::resource.actions.full_content_modal_title]]". Dit is de kopie van bij het aanmaken van de campagne, niet de huidige sjabloon, en ze wordt getoond voor de tokens per ontvanger worden ingevuld. Wil je de gepersonaliseerde kopie van één persoon zien, klik dan op [[action:filament-actions::view.single.label]] bij die ontvanger in de sectie [[label:prospects::resource.sections.recipients]]. Geen van beide weergaven is een bewijs van de mail die uiteindelijk geleverd is of van de automatische afmeldlink onderaan. Sluit het venster met [[action:mailing::resource.actions.close]].

## Statistieken {#metrics}

Onderaan de [campagnepagina](#action-campaign-view) zie je de resultaten:

- [[label:mailing::resource.metrics.sent]] en [[label:mailing::resource.metrics.delivered]]
- [[label:mailing::resource.metrics.opens]]: enkel indicatief. Apple Mail Privacy Protection en beveiligingsproxy's kunnen openingen opdrijven of verbergen.
- [[label:mailing::resource.metrics.clicks]]: het betrouwbaarste signaal van interesse. Daarnaast zie je twee percentages: CTR (doorklikratio) is unieke klikken gedeeld door het aantal verzonden mails, en CTOR (klik-naar-openratio) is unieke klikken gedeeld door unieke openingen. CTOR is enkel indicatief, omdat openingen kunnen opgedreven worden door Apple Mail Privacy Protection.
- [[label:mailing::resource.metrics.hard_bounces]] en [[label:mailing::resource.metrics.soft_bounces]]
- [[label:mailing::resource.metrics.complained]] en [[label:mailing::resource.metrics.unsubscribed]]

Er verschijnt een waarschuwing als de hard bounces boven 5% komen of de spamklachten boven 0,08%. Te veel bounces of klachten schaden de reputatie van ons verzenddomein. Stop en controleer je doelgroep als je dit ziet. Het systeem waarschuwt ook admins en campaign managers via het belletje, zie [Achtergrondtaken](#background-jobs).

## Ontvangerspagina's {#recipient-pages}

De sectie [[label:prospects::resource.sections.recipients]] op de [campagnepagina](#action-campaign-view) toont elke mail van de campagne: prospect, e-mailadres, status ([[label:prospects::resource.options.status.sent]], [[label:prospects::resource.options.status.failed]], [[label:prospects::resource.options.status.skipped]] of [[label:prospects::resource.options.status.unsubscribed]]), verzendmoment, of de mail geopend of aangeklikt is, en de laatste activiteit.

## [[action:filament-actions::view.single.label]] (ontvanger) {#action-campaign-messages-view}

Klik op [[action:filament-actions::view.single.label]] bij een rij van de sectie [[label:prospects::resource.sections.recipients]] om de details van die mail in een modaal venster te openen: prospect, adres, status, verzendmoment en een foutmelding als er iets misliep. Daaronder zie je de [[label:mailing::resource.sections.engagement]] (bijvoorbeeld [[enum:Modules\Mailing\Enums\MessageEventType::delivered]], [[enum:Modules\Mailing\Enums\MessageEventType::opened]] en [[enum:Modules\Mailing\Enums\MessageEventType::clicked]]) met tijdstip en aangeklikte link, en het onderwerp en de tekst die verstuurd zijn.

Let op: "[[label:mailing::resource.sections.engagement_note]]"

## E-mailsjablonen {#email-templates}

Een sjabloon is de herbruikbare inhoud van een e-mail: naam, categorie, onderwerp en tekst. Open [[nav:mailing::resource.navigation_group > mailing::resource.plural_model_label]]. De lijst toont [[label:mailing::resource.fields.name]], [[label:mailing::resource.fields.category]], [[label:mailing::resource.fields.version]], [[label:mailing::resource.fields.subject]] en [[label:mailing::resource.fields.updated_at]]. Je kan filteren op [[label:mailing::resource.fields.category]].

Een wijziging aan het onderwerp of de tekst van een sjabloon verandert bestaande campagnes niet: die houden hun eigen kopie. Een gewijzigde categorie of voorkeurscategorie geldt wel voor een bestaande campagne die nog niet goedgekeurd is, omdat de goedkeuring ze opnieuw leest.

## [[action:filament-actions::create.single.label?label=mailing::resource.model_label]] {#action-email-template-create}

Klik op [[action:filament-actions::create.single.label?label=mailing::resource.model_label]] in de lijst met sjablonen. Vul in:

- [[label:mailing::resource.sections.template_details]]: [[label:mailing::resource.fields.name]] (moet uniek zijn), [[label:mailing::resource.fields.category]] ([[enum:Modules\Mailing\Enums\TemplateCategory::commercial]] of [[enum:Modules\Mailing\Enums\TemplateCategory::transactional]]), [[label:mailing::resource.fields.preference_category]] en [[label:mailing::resource.fields.subject]].
- [[label:mailing::resource.sections.content]]: de tekst van de e-mail, in de teksteditor.

De [[label:mailing::resource.fields.preference_category]] is enkel verplicht voor commerciële sjablonen. Prospects die die categorie uitgeschakeld hebben, worden overgeslagen. Zie ook [Sjabloonvariabelen](#template-tokens).

## [[action:filament-actions::edit.single.label]] {#action-email-template-edit}

Klik op [[action:filament-actions::edit.single.label]] bij een rij in de lijst met sjablonen om een sjabloon te wijzigen. Bestaande campagnes veranderen niet, zie [E-mailsjablonen](#email-templates). Om het sjabloon te verwijderen, gebruik je [Verwijderen](#action-email-template-delete).

## [[action:filament-actions::delete.single.label]] {#action-email-template-delete}

Klik op de bewerkpagina van een sjabloon op [[action:filament-actions::delete.single.label]] en bevestig. Wil je er meerdere tegelijk verwijderen, gebruik dan [Geselecteerde verwijderen](#action-email-template-delete_bulk).

## [[action:filament-actions::delete.multiple.label]] {#action-email-template-delete_bulk}

Vink in de lijst met sjablonen één of meer rijen aan en kies [[action:filament-actions::delete.multiple.label]] in het menu voor bulkacties. Bevestig om ze te verwijderen.

## Sjabloonvariabelen {#template-tokens}

In de tekst en het onderwerp van een sjabloon kan je variabelen gebruiken die voor elke ontvanger vervangen worden:

| Variabele | Wordt vervangen door |
| --- | --- |
| `{{ name }}` | [[label:mailing::resource.system_vars.name_label]], bijvoorbeeld "[[label:mailing::resource.system_vars.name_example]]" |
| `{{ regio }}` | [[label:mailing::resource.system_vars.regio_label]], bijvoorbeeld "[[label:mailing::resource.system_vars.regio_example]]" |

De afmeldlink wordt automatisch onderaan elke e-mail toegevoegd. Je moet hem niet zelf toevoegen.

Naast het sjabloonformulier staat ook [[label:mailing::resource.fields.variables]]. Met [[action:mailing::resource.actions.add_variable]] noteer je extra variabelen. Dat zijn enkel notities voor je collega's. Er worden geen nieuwe variabelen mee gemaakt.

## Een campagne starten vanuit Prospects {#start-from-prospects}

Je kan een campagne ook rechtstreeks starten vanuit de prospectlijst: open [[nav:prospects::resource.navigation_group > prospects::resource.plural_model_label]], selecteer de prospects en kies [[action:prospects::resource.actions.execute_campaign.label]] in het menu voor bulkacties. Zodra er rijen geselecteerd zijn, verschijnt ook een zwevende knop [[action:prospects::resource.actions.execute_campaign.label]] op het scherm; die doet hetzelfde. Kies een sjabloon en geef de campagne een omschrijving.

- Admins en campaign managers: de campagne wordt meteen goedgekeurd en verstuurd. Je krijgt een melding en, als ze klaar is, een melding met een knop [[action:prospects::resource.actions.execute_campaign.view_campaign]].
- Marketers: er wordt een campagne met de geselecteerde prospects als handmatige doelgroep aangemaakt met status [[enum:Modules\Mailing\Enums\CampaignStatus::review]]. Een campaign manager of admin moet ze nog [goedkeuren](#action-campaign-approve).

Afgemelde prospects in je selectie worden overgeslagen en je krijgt daarover een melding. Zijn alle prospects afgemeld of heeft niemand een e-mailadres, dan wordt er geen campagne aangemaakt.

## Hot leads {#hot-leads}

[[nav:navigation.groups.growth_acquisition > mailing::hot_leads.navigation_label]] toont de prospecten die op onze campagnes reageerden en sindsdien niet gecontacteerd zijn, met de hoogste score eerst. Alleen admins zien deze pagina.

De score wordt elke dag om 06:00 berekend op basis van de openingen en klikken van alle contactpersonen van de prospect. Automatische gebeurtenissen tellen niet: openingen of klikken in de eerste minuut na het versturen, beveiligingsscanners van mailservers en klikken op meerdere links binnen enkele seconden. Een echte klik weegt veel zwaarder dan een opening, activiteit op meerdere dagen levert extra punten op, en punten vervagen met de tijd. De kolom met de redenen zegt waarom een prospect op de lijst staat, bijvoorbeeld "1 human click · 2 active days".

Prospecten die zich afgemeld hebben, geklaagd hebben, gebounced zijn of op de blokkeerlijst staan, verschijnen nooit. Een prospect verdwijnt van de lijst zodra er na zijn laatste activiteit een contact geregistreerd is, en komt terug als hij later opnieuw reageert.

### [[action:prospects::resource.actions.mark_contacted.label]] {#action-hot-leads-page-mark_contacted}

Registreer een telefoon, mail of bezoek rechtstreeks vanuit de lijst: datum en uur (niet in de toekomst), wie wie contacteerde, de manier en een optionele notitie. Het contact staat ook in de contactgeschiedenis van de prospect, en de prospect verdwijnt van de lijst.

### [[action:mailing::hot_leads.actions.ai_summary]] {#action-hot-leads-page-ai_summary}

Vraagt de AI waarom deze prospect een hot lead is, wat de volgende stap is en een ontwerp van opvolgmail. De samenvatting is in jouw taal, het ontwerp van de mail in de taal van de club. Het verschijnt boven de lijst, met een knop om de mail te kopiëren. Controleer het voor je het gebruikt: er wordt niets verstuurd en niets bewaard. De AI krijgt de clubnaam niet (die wordt achteraf ingevuld) en krijgt alleen de sport, regio, score en de redenen ervoor, hoeveel campagnemails de club kreeg en de datum van het laatste contact, nooit e-mailadressen, telefoonnummers, namen, notities of de tekst van de campagne. De actie is niet beschikbaar voor persoonlijke contacten uit het websiteformulier. Welke AI gebruikt wordt, stel je in op het scherm AI-providers.

## Blokkeerlijst {#suppression-list}

[[nav:navigation.groups.growth_acquisition > mailing::suppression.navigation_label]] toont elk adres dat nooit meer campagnemails krijgt, met de reden, de campagne waar het vandaan kwam, notities, en wanneer en door wie het toegevoegd is. Alleen admins zien deze pagina. Elke campagne controleert deze lijst vlak voor ze elke mail verstuurt, dus een geblokkeerd adres wordt overgeslagen, wat het publiek ook is. De publieksvoorvertoning telt per prospect, dus daar kan een adres nog verschijnen dat overgeslagen wordt.

### [[action:mailing::suppression.actions.suppress]] {#action-suppression-list-page-suppress}

Voeg een adres manueel toe, bijvoorbeeld als er een bouncemelding in de mailbox binnenkomt: het e-mailadres, de reden (hard bounce, spamklacht of manueel), optioneel de campagne waar het vandaan kwam en een notitie. Spaties en hoofdletters maken niet uit. Een hard bounce of spamklacht is definitief: je kunt die niet naar een lichtere reden veranderen, en adressen kunnen hier niet van de lijst gehaald worden.

## Achtergrondtaken {#background-jobs}

Een aantal dingen gebeurt automatisch, zonder dat je iets doet:

- Elke minuut: campagnes met een [ingepland moment](#scheduling) dat aangebroken is, worden verstuurd.
- Elke 5 minuten: de [A/B-winnaar](#ab-test) wordt gekozen en [opvolgcampagnes](#follow-up) worden gestart wanneer ze aan de beurt zijn.
- Elke 30 minuten: bounces worden verwerkt. Een hard bounce zet het adres op de blokkeerlijst, zodat het nooit meer mail krijgt. Een soft bounce doet dat na 3 keer.
- Elke 30 minuten: het systeem controleert de bounce- en klachtenpercentages. Zijn ze te hoog, dan krijgen admins, campaign managers en super admins een melding in het belletje.
- Elke dag om 06:00: de scores van de [hot leads](#hot-leads) worden opnieuw berekend.

Daardoor kan het enkele minuten duren voor resultaten op de [campagnepagina](#action-campaign-view) verschijnen.

## Veelgestelde vragen {#faq}

**Ik zie de knop Goedkeuren of Nu verzenden niet.**
De knop wordt enkel getoond bij de juiste status en rol. Zie [Wie mag wat](#access) en [de levenscyclus](#campaign-lifecycle). Een marketer kan niet goedkeuren, en [Nu verzenden](#action-campaign-send_now) is niet beschikbaar voor campagnes met een ingeplande datum of voor opvolgcampagnes.

**Ik heb een fout gemaakt in een campagne.**
Er is geen bewerkpagina. Zolang de campagne niet verstuurd wordt, kan een admin ze [annuleren](#action-campaign-cancel). Maak daarna een nieuwe aan.

**Ik heb een sjabloon aangepast, maar de campagne toont nog de oude tekst.**
De campagne houdt de kopie van bij het aanmaken. Zie [E-mailsjablonen](#email-templates).

**Waarom worden sommige ontvangers overgeslagen?**
Ze hebben zich afgemeld, de sjablooncategorie uitgeschakeld of hebben een geblokkeerd adres. Zie [Doelgroep](#audience).

**Krijgen ontvangers een link om hun voorkeuren te beheren?**
Nee. Elke e-mail heeft onderaan een afmeldlink. Die link meldt de ontvanger af voor alle e-mails.

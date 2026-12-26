---
module: Intelligence
title: Intelligentie en facturatiecontrole
navigation_label: Intelligentie
locale: nl
summary: Hoe de maandelijkse facturatiecontrole vindt wat nog gefactureerd of geïnd moet worden, hoe je haar meldingen behandelt, en hoe de kopie van de Cafca-gegevens en de BI-instellingen werken.
---
## Overzicht {#overview}

De module Intelligentie werkt met een kopie van de Cafca-gegevens, het administratiesysteem van het bedrijf. Ze wijzigt nooit iets in Cafca: je handelt zelf in Cafca en gebruikt deze schermen om te zien wat aandacht vraagt.

Je vindt de schermen bij [[label:navigation.groups.intelligence_hub]]:

- [[nav:navigation.groups.intelligence_hub > intelligence::billing.navigation_label]]: de maandelijkse facturatiecontrole.
- [[nav:navigation.groups.intelligence_hub > intelligence::mirror_sync.navigation_label]]: de kopie van de Cafca-gegevens.
- [[nav:navigation.groups.intelligence_hub > intelligence::bi_config.navigation_label]]: namen en drempelwaarden.
- [[nav:navigation.groups.intelligence_hub > navigation.ai_management > intelligence::ai_providers.navigation_label]] en [[nav:navigation.groups.intelligence_hub > navigation.ai_management > intelligence::ai_usage.navigation_label]]: de AI-providers die het platform gebruikt, en wat ze kosten.

Kort samengevat: elke maand zoekt de [facturatiecontrole](#billing-guardian) projecten die nog een factuur of een betaling nodig hebben, je [behandelt elke melding](#alert-workflow), en de maand [kan worden afgesloten](#month-close) als er niets belangrijks meer openstaat.

## Wie mag wat {#access}

| Scherm | Wie |
| --- | --- |
| [[label:intelligence::billing.navigation_label]] en de [projectdetails](#project-detail) | Super admin, admin |
| [[label:intelligence::mirror_sync.navigation_label]] | Super admin, admin, financieel manager |
| [[label:intelligence::bi_config.navigation_label]] | Super admin |
| [[label:intelligence::ai_providers.navigation_label]] | Super admin, admin |
| [[label:intelligence::ai_usage.navigation_label]] | Super admin |

Deze handleiding is voor iedereen die [[label:intelligence::billing.navigation_label]] kan openen. Secties over een scherm dat je niet kunt openen, staan er ter informatie.

## De facturatiecontrole {#billing-guardian}

De facturatiecontrole (de "Guardian") vergelijkt de kosten, facturen en betalingen in de Cafca-kopie en maakt een melding voor alles wat aandacht vraagt. Ze draait automatisch op de 2e van elke maand om 07:00, voor de vorige maand. Je kunt ze ook [zelf uitvoeren](#action-monthly-billing-control-page-run_guardian) voor een andere maand.

Ze verstuurt geen e-mails en geen meldingen: haar meldingen verschijnen op het scherm [[label:intelligence::billing.navigation_label]].

### Soorten meldingen {#alert-types}

| Melding | Wanneer | Ernst |
| --- | --- | --- |
| Ontbrekende factuur | Een project had kosten in de maand boven het minimum, maar geen factuur gedateerd in die maand (creditnota's tellen niet). Projecten zonder contractprijs én zonder gekoppelde offerte worden overgeslagen, tenzij de BI-instellingen ze meetellen. | Hoog |
| Vervallen vordering | Een onbetaalde factuur (geen creditnota) is over haar vervaldatum, met een openstaand saldo boven het minimum. | Kritiek na meer dan 60 dagen achterstand, anders hoog |
| Niet-gefactureerde kost | Een project heeft kosten in de maand die niet als gefactureerd gemarkeerd zijn, boven het minimum. | Hoog boven € 10.000, anders gemiddeld |
| Factuurkloof | Een actief project met kosten in de periode had een aantal dagen geen factuur, geteld vanaf de dag van de uitvoering (ook als het nooit gefactureerd werd). | Gemiddeld |
| Gesloten met saldo | Een project dat in Cafca gesloten is, heeft nog onbetaalde facturen (geen creditnota's) met een openstaand saldo boven het minimum. | Hoog |
| Creditnota | Er werd een creditnota gemaakt in de maand. Alleen ter informatie. | Laag |
| Blokkade maandafsluiting | Er staan nog kritieke of hoge meldingen open of in behandeling. De volgende uitvoering voor die maand sluit ze af als er geen meer zijn. | Kritiek |

De minimumbedragen, het aantal dagen voor een factuurkloof, en of projecten zonder contractprijs meetellen voor ontbrekende facturen, stel je in bij [[label:intelligence::bi_config.navigation_label]]; een wijziging geldt vanaf de volgende uitvoering. De grenzen van 60 dagen en € 10.000 liggen vast.

## Facturatiecontrole {#billing-control}

Kies bovenaan de maand. Het scherm toont of de maand kan worden afgesloten, vier tellers en vier secties:

- **Nog te factureren** — meldingen voor de gekozen maand: ontbrekende facturen, niet-gefactureerde kosten en factuurkloven.
- [[label:intelligence::billing.sections.overdue.title]] — meldingen over vervallen facturen uit elke maand, niet alleen de gekozen.
- [[label:intelligence::billing.sections.closed.title]] — meldingen uit elke maand, niet alleen de gekozen.
- **Creditnota's** — die van de gekozen maand, ter informatie.

Een afgewezen melding verdwijnt, met haar knoppen, uit de secties over vervallen facturen en afgesloten projecten. Klik op een rij om haar [details](#alert-details) te openen.

### De maand afsluiten {#month-close}

Bovenaan het scherm staat een advies of de maand in Cafca kan worden afgesloten: alleen als de maand voorbij is, er geen actieve blokkade van de maandafsluiting is, geen kritieke of hoge melding nog open of in behandeling staat, en geen bevestigde melding nog op haar actie in Cafca wacht. De maand zelf sluit je af in Cafca.

### Een melding behandelen {#alert-workflow}

Elke melding doorloopt deze stappen, met de knoppen op haar rij:

1. [[action:intelligence::billing.row_actions.review]] — iemand begint ze te bekijken. De melding wordt [[label:intelligence::billing.statuses.in_review]].
2. Vanuit [[label:intelligence::billing.statuses.in_review]]: [[action:intelligence::billing.row_actions.confirm]] — het probleem is echt; voer de actie uit in Cafca. Of [[action:intelligence::billing.row_actions.dismiss]] — vals alarm of al behandeld.
3. [[action:intelligence::billing.row_actions.resolve]] — na de actie in Cafca, of om een afgewezen melding af te sluiten. Een melding met status [[label:intelligence::billing.statuses.resolved]] telt niet meer mee voor de maandafsluiting.

[[action:intelligence::billing.row_actions.reopen]] zet een afgewezen melding terug op [[label:intelligence::billing.statuses.open]].

Als de controle opnieuw draait voor een maand, worden de meldingen die ze opnieuw vindt bijgewerkt: open meldingen en meldingen in behandeling met de nieuwste cijfers, bevestigde meldingen alleen met het openstaande bedrag. Afgewezen en opgeloste meldingen blijven zoals ze zijn.

### Details van een melding {#alert-details}

De details tonen het project en de klant, de factuur en haar betaalstatus (als de melding een factuur heeft), het bedrag, een aanbeveling, de cijfers uit Cafca waarop de melding gebaseerd is, wanneer ze aangemaakt, beoordeeld en opgelost werd, en haar notities. Van daaruit open je, als ze beschikbaar zijn, de [projectdetails](#project-detail) en de projectinzichten.

Het bedrag van een melding over een ontbrekende factuur is de gevonden kost, geen factuurbedrag: je beslist zelf in Cafca wat je factureert.

### [[action:intelligence::billing.actions.run_guardian]] {#action-monthly-billing-control-page-run_guardian}

Voert de facturatiecontrole uit voor de gekozen maand, na een bevestiging. Als ze klaar is, toont een bericht hoeveel meldingen er gevonden, aangemaakt, bijgewerkt en overgeslagen werden.

## Projectdetails {#project-detail}

Geopend vanuit de details van een melding en vanuit sommige werknemersstatistieken. Toont één project: zijn status, klant, contractprijs, wat gefactureerd werd, wat betaald is op facturen die in Cafca als betaald gemarkeerd zijn, het openstaande saldo, de totale en niet-gefactureerde kosten, zijn facturen, een kostenoverzicht per soort, en de geschiedenis van zijn facturatiemeldingen. Hier kan niets gewijzigd worden.

## De Cafca-kopie {#mirror-sync}

[[label:intelligence::mirror_sync.navigation_label]] toont wanneer de laatste bijwerking van de kopie van de Cafca-gegevens startte, de laatste uitvoeringen met hun duur, en de fout van de laatste mislukte uitvoering. De pagina werkt zichzelf bij.

De kopie wordt elke nacht om 04:00 bijgewerkt: projecten, klanten, leveringen, werknemers, uren, materialen, facturen, kosten en offertes. Na een geslaagde nachtelijke uitvoering worden de klanten en complexen van de module FieldOps ermee bijgewerkt. Elke uitvoering vernieuwt de uren en kosten van de laatste zes maanden, de facturen van de laatste zes maanden plus elke onbetaalde, en de actieve projecten.

### [[action:intelligence::mirror_sync.actions.refresh_now]] {#action-mirror-sync-status-page-refresh_now}

Start nu een bijwerking van de kopie, op de achtergrond, zoals de nachtelijke. Niet beschikbaar zolang zo'n bijwerking al loopt.

### [[action:intelligence::mirror_sync.actions.sync_employees]] {#action-mirror-sync-status-page-sync_employees}

Werkt alleen de werknemers bij. Je krijgt een melding als het klaar is.

### [[action:intelligence::mirror_sync.actions.sync_clients]] {#action-mirror-sync-status-page-sync_clients}

Werkt de klanten uit Cafca bij, daarna de FieldOps-klanten. Je krijgt een melding als het klaar is.

### [[action:intelligence::mirror_sync.actions.sync_complexes]] {#action-mirror-sync-status-page-sync_complexes}

Werkt de leveringen uit Cafca bij, daarna de FieldOps-complexen. Je krijgt een melding als het klaar is.

### [[action:intelligence::mirror_sync.actions.sync_all_manual]] {#action-mirror-sync-status-page-sync_all_manual}

Werkt werknemers, klanten en complexen bij, na elkaar. Er kan maar één van deze vier bijwerkingen tegelijk lopen.

## BI-instellingen {#bi-config}

[[label:intelligence::bi_config.navigation_label]] bevat:

- [[label:intelligence::bi_config.sections.project_types]] en [[label:intelligence::bi_config.sections.estimate_status]]: namen voor de codes van Cafca.
- [[label:intelligence::bi_config.sections.margins]]: doelmarges per offertevariant.
- [[label:intelligence::bi_config.sections.labor_sync]]: de uren van de dag waarop de uren uit Cafca gekopieerd mogen worden, zodat het kopiëren wie in Cafca werkt niet vertraagt. Buiten dat venster worden de uren overgeslagen en wordt de rest wel gekopieerd. Als alleen het begin of alleen het einde ingevuld is, geldt er geen beperking.
- [[label:intelligence::bi_config.sections.guardian]]: de drempelwaarden van de [facturatiecontrole](#alert-types).

### [[action:intelligence::bi_config.actions.save]] {#action-bi-config-page-save}

Bewaart de instellingen. De facturatiecontrole gebruikt haar drempelwaarden vanaf haar volgende uitvoering.

## AI-providers {#ai-providers}

[[label:intelligence::ai_providers.navigation_label]] kiest per AI-taak welke provider en welk model het platform gebruikt. Vandaag is er één taak: de samenvatting van hot leads. De API-sleutels blijven in de serverconfiguratie: deze pagina toont alleen of een sleutel ingesteld is, nooit de sleutel zelf. Elke taak toont welke provider en welk model in gebruik zijn en waar die keuze vandaan komt, of een fout als de huidige instelling niet geldig is.

Laat de provider leeg om de serverconfiguratie te gebruiken.

### [[action:intelligence::ai_providers.actions.save]] {#action-ai-providers-page-save}

Bewaart de keuze van elke taak: een provider met een model uit de toegestane lijst, of een lege provider, wat de keuze op dit scherm verwijdert.

Elke taak heeft ook [[action:intelligence::ai_providers.actions.test]]: dat vraagt de provider en het model op het scherm, bewaard of niet (of, met een lege provider, die van de serverconfiguratie), om een antwoord van één woord, en toont de antwoordtijd of de fout. Een test die de provider bereikte, staat als oproep bij [[label:intelligence::ai_usage.navigation_label]].

## AI-gebruik en kosten {#ai-usage}

[[label:intelligence::ai_usage.navigation_label]] (alleen super admins) toont per AI-provider de geschatte uitgaven deze maand en in totaal, het tegoed of maandbudget, wat nog beschikbaar is en wanneer tegoed vervalt. Daaronder: uitgaven per functie, een dagelijkse grafiek en de laatste oproepen. De totalen staan in euro; tegoed en budgetten tonen ook de munt waarin ze ingevoerd werden.

Geen enkele provider meldt zijn resterend saldo, dus het scherm berekent het uit het tegoed en de budgetten die je hier invoert en de oproepen die het mat. Een provider met tegoed is prepaid; een provider met alleen een budget dat al geldt, is postpaid.

Elke ochtend om 07:30 (Brusselse tijd) controleert het platform of een provider 80% of 100% van zijn budget of tegoed bereikte, of tegoed binnen 30 dagen vervalt, en of oproepen de voorbije dag mislukten door te weinig tegoed of omdat de toegangsgegevens ontbraken. Zo ja, krijgen de actieve super admins een melding en een e-mail. Dezelfde melding wordt niet herhaald voor dezelfde provider en periode.

### [[action:intelligence::ai_usage.actions.add_topup]] {#action-ai-usage-costs-page-add_topup}

Registreert gekocht tegoed: provider, bedrag, munt, aankoopdatum, optionele vervaldatum en notitie. Tegoed kan weer uit de lijst verwijderd worden.

### [[action:intelligence::ai_usage.actions.set_budget]] {#action-ai-usage-costs-page-set_budget}

Stelt het maandbudget van een provider in vanaf een datum. Een budget voor dezelfde provider en datum vervangt het vorige.

### [[action:intelligence::ai_usage.actions.add_rate]] {#action-ai-usage-costs-page-add_rate}

Voegt de koers euro-dollar toe vanaf een datum, met haar bron. Koersen blijven bewaard als geschiedenis en kunnen niet verwijderd worden.

### [[action:intelligence::ai_usage.actions.add_price]] {#action-ai-usage-costs-page-add_price}

Voegt de prijs van een model toe vanaf een datum, in dollar per miljoen tokens, met haar bron. Vink de optie aan om de oproepen zonder kost opnieuw te berekenen. Prijzen blijven bewaard als geschiedenis en kunnen niet verwijderd worden.

## Offerte-simulator {#offer-simulator}

Een prototype dat met AI een offerte raamt op basis van een projectbeschrijving, en vergelijkbare Cafca-projecten als referentie toont. Alleen beschikbaar voor super admins buiten de productieomgeving, en zonder menu-item.

### [[action:intelligence::offer_simulator.actions.simulate]] {#action-offer-simulator-simulate}

Raamt de offerte voor de beschrijving, categorie, postcode en moeilijkheidsgraad die je invulde. Heel korte en sommige niet-relevante beschrijvingen worden geweigerd.

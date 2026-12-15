---
module: Safety
title: Veiligheid
navigation_label: Veiligheid
locale: nl
summary: Hoe veiligheidschecklists worden opgezet, hoe werfinspecties en incidentmeldingen uit de Safety-app binnenkomen, en wat er met hun pdf-rapporten gebeurt.
---
## Overzicht {#overview}

De module Veiligheid bewaart de veiligheidscontroles op de werven. Projectmanagers vullen ze ter plaatse in met de Safety-app op hun telefoon; in het beheerpaneel worden de checklists voorbereid en de resultaten opgevolgd.

Je vindt de module bij [[nav:navigation.groups.safety_vca > safety::inspections.navigation]] en [[nav:navigation.groups.safety_vca > safety::checklists.navigation]].

Kort samengevat: [bereid een checklist voor](#action-checklist-create), projectmanagers gebruiken ze in de app, en elk resultaat verschijnt bij [[label:safety::inspections.navigation]], en zijn [pdf-rapport](#pdf-report) wordt op de achtergrond gemaakt.

## Wie mag wat {#access}

Elke gebruiker van het beheerpaneel kan deze schermen openen, behalve de rol technicus. Deze handleiding volgt dezelfde regel.

- De details van een inspectie, de pdf en de foto's kunnen alleen geopend worden door wie ze indiende en door een super admin.
- Alleen een super admin kan een inspectie [archiveren](#action-inspection-archive) en [herstellen](#action-inspection-restore).
- Projectmanagers gebruiken het beheerpaneel niet: zij werken in de Safety-app.

## De Safety-app {#safety-app}

De Safety-app is de telefoonapp voor projectmanagers. Daarin kiezen ze een project en een checklist, noteren ze wie aanwezig is en beantwoorden ze de vragen. Ze zien alleen hun eigen inspecties.

## Checklists {#checklists}

Een checklist is het sjabloon dat een projectmanager invult. Ze heeft een naam, een [[label:safety::checklists.fields.type]] — [[label:safety::checklists.types.inspection]] of [[label:safety::checklists.types.incident]] — en kan aan of uit gezet worden met [[label:safety::checklists.fields.is_active]]. De app biedt alleen actieve checklists aan.

Elke vraag heeft haar tekst in het Nederlands en de antwoorden die ze toelaat: [[label:safety::checklists.fields.allow_yes]], [[label:safety::checklists.fields.allow_no]] en [[label:safety::checklists.fields.allow_na]]. Minstens één antwoord moet toegestaan blijven. Sleep vragen om hun volgorde te wijzigen.

Zodra een checklist actief wordt, krijgen de projectmanagers en super admins een melding dat er een nieuwe checklist beschikbaar is.

### [[action:filament-actions::create.single.label?label=safety::checklists.model_label]] {#action-checklist-create}

Vul de naam en het type in, voeg daarna de vragen toe met [[action:safety::checklists.actions.add_question]] en kies voor elke vraag de toegestane antwoorden.

### [[action:filament-actions::edit.single.label]] {#action-checklist-edit}

Wijzig de naam, het type, de aan/uit-schakelaar of de vragen van een checklist.

### [[action:filament-panels::resources/pages/edit-record.form.actions.save.label]] {#action-checklist-save}

Bovenaan de bewerkpagina: bewaart je wijzigingen aan de checklist.

### [[action:filament-actions::delete.single.label]] {#action-checklist-delete}

Op de bewerkpagina: verwijdert de checklist. Een checklist die al door inspecties gebruikt wordt, kan niet verwijderd worden; wil je ze niet meer aanbieden, zet dan [[label:safety::checklists.fields.is_active]] uit.

### [[action:filament-actions::delete.multiple.label]] {#action-checklist-delete_bulk}

Selecteer checklists in de lijst en verwijder ze samen.

## Inspecties {#inspections}

[[label:safety::inspections.navigation]] toont elke inspectie en incidentmelding die uit de Safety-app verstuurd werd, de nieuwste eerst. Elke inspectie bewaart het project, de checklist, wie ze invulde, wie aanwezig was (of, bij een incident, wie betrokken was) en een antwoord per vraag: OK, NOK of N.V.T., met een optionele opmerking en foto.

De kolom [[label:safety::inspections.columns.project]] toont de projectnaam uit CAFCA met de projectcode eronder; als het project niet gekend is in CAFCA, wordt alleen de code getoond. Zoek op de naam of op de code.

Er is geen score. Een inspectie met minstens één NOK-antwoord heeft gebreken; filter erop om ze snel te vinden. De lijst toont ook korte statistieken over de laatste weken.

### De 30-dagenregel {#compliance}

Elk actief project hoort minstens om de 30 dagen een inspectie te krijgen. Een incidentmelding telt ook mee.

- Elke ochtend, als minstens één actief project de voorbije 30 dagen geen inspectie had, krijgen de super admins een melding met het aantal van die projecten.
- Elke maandag, als de herinnering ingesteld is, krijgen projectmanagers die de voorbije 30 dagen geen inspectie indienden een herinnering per e-mail. Accounts jonger dan zeven dagen worden overgeslagen.

### Het pdf-rapport {#pdf-report}

Nadat een inspectie ingediend is, wordt haar pdf-rapport op de achtergrond gemaakt, in het Nederlands, en één keer gemaild naar de ingestelde ontvangers. Het rapport en de e-mail tonen de projectnaam met de projectcode; het onderwerp van de e-mail behoudt de code.

### [[action:filament-actions::view.single.label]] {#action-inspection-view}

Opent de inspectie met al haar antwoorden, opmerkingen en foto's. Alleen voor wie ze indiende en voor super admins.

### [[action:safety::inspections.actions.download_pdf]] {#action-inspection-download_pdf}

Opent het pdf-rapport in een nieuw tabblad. Getoond zodra er een rapport gemaakt is.

### [[action:safety::inspections.actions.regenerate_pdf]] {#action-inspection-regenerate_pdf}

Maakt het pdf-rapport opnieuw, bijvoorbeeld na een probleem bij het aanmaken. Een rapport dat al als gemaild gemarkeerd is, wordt niet opnieuw gemaild. Niet getoond voor gearchiveerde inspecties.

### [[action:safety::inspections.actions.correct_date]] {#action-inspection-correct_date}

Alleen voor super admins. Corrigeert de datum van een inspectie die vroeger uitgevoerd werd dan ze ingediend werd, bijvoorbeeld op papier of zonder verbinding. De getoonde datum is normaal het moment waarop de app de inspectie verstuurde.

- De nieuwe datum mag nooit later zijn dan die indiening en hoogstens 3 maanden ervoor liggen.
- Een reden is verplicht. Wie de datum wijzigde, de oude en nieuwe datum en de reden blijven één jaar bewaard in het activiteitenlogboek.
- Er wordt een nieuw pdf-rapport gemaakt met de gecorrigeerde datum. Een rapport dat al gemaild werd, wordt niet opnieuw gemaild, en het vorige pdf-bestand blijft bewaard.
- De [30-dagenregel](#compliance) en haar herinneringen gebruiken de gecorrigeerde datum, dus een datum naar achteren verplaatsen kan een project als achterstallig laten verschijnen.

Niet getoond voor gearchiveerde inspecties.

### [[action:safety::inspections.actions.archive]] {#action-inspection-archive}

Alleen voor super admins. Archiveert een inspectie: haar antwoorden, foto's en pdf blijven bewaard, maar de pdf en de foto's kunnen niet meer geopend worden tot ze hersteld is. Gearchiveerde inspecties tellen nog mee voor de maandagse herinnering van de [30-dagenregel](#compliance).

### [[action:filament-actions::restore.single.label]] {#action-inspection-restore}

Alleen voor super admins. Herstelt een gearchiveerde inspectie, met haar pdf en foto's.

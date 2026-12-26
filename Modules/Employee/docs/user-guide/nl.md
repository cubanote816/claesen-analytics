---
module: Employee
title: Medewerkers
navigation_label: Medewerkers
locale: nl
summary: Hoe medewerkersgegevens uit het ERP komen, wat je hier kunt wijzigen, hoe je de uren van een medewerker leest en hoe de AI-prestatieanalyse werkt.
---
## Overzicht {#overview}

De medewerkersschermen tonen de mensen van het bedrijf zoals ze in het ERP (Cafca) staan: hun gegevens, hun gewerkte uren en, voor beheerders, een AI-analyse van hun prestaties. Je vindt ze onder [[nav:navigation.groups.workforce_performance > employees/resource.navigation_label]]. In dezelfde groep staan ook twee overzichten van gewerkte uren: het urendashboard en de uren per project.

## Wie mag wat {#access}

- Elke gebruiker van het beheerpaneel behalve de rol technieker opent deze schermen en deze handleiding.
- Iedereen die de lijst opent, kan [ze met het ERP synchroniseren](#action-employee-sync).
- Alleen beheerders en superbeheerders kunnen de contactgegevens van een medewerker wijzigen, het tabblad AI-prestaties openen en een AI-analyse starten.

## Waar de gegevens vandaan komen {#erp}

Medewerkers worden hier niet aangemaakt of verwijderd: ze komen uit het ERP. Elke nacht (om 02:00 en opnieuw om 04:00) wordt de medewerkerslijst met het ERP gesynchroniseerd, en je kunt ze ook [zelf synchroniseren](#action-employee-sync).

De synchronisatie neemt de naam, functie, e-mail, gsm-nummer, het adres, de datums en of de medewerker actief is over, voor elke medewerker die sinds de vorige keer in het ERP gewijzigd is. Hier kun je een e-mailadres, een gsm-nummer, notities en een profielfoto toevoegen; de naam en functie volgen altijd het ERP. Wordt een medewerker in het ERP om welke reden ook gewijzigd, dan vervangt de volgende synchronisatie het e-mailadres en gsm-nummer hier door de ERP-waarden, ook als enkel een ander veld wijzigde. Notities raakt de synchronisatie nooit aan.

## De medewerkerslijst {#employees}

### [[action:employees/resource.actions.sync.label]] {#action-employee-sync}

Haalt meteen, zonder eerst te vragen, de laatste wijzigingen uit het ERP op en meldt hoeveel medewerkers aangemaakt en bijgewerkt werden.

### [[action:filament-actions::view.single.label]] {#action-employee-view}

Opent de medewerker. De tabbladen bovenaan leiden naar de gegevens, het bewerkformulier, de AI-prestaties en de uren.

## Een medewerker {#employee}

### [[action:employees/resource.actions.view_hours.label]] {#action-employee-view_hours}

Opent de [uren](#hours) van deze medewerker.

### [[action:employees/resource.actions.analyze.label]] {#action-employee-analyze}

Alleen voor beheerders. Na je bevestiging analyseert de AI het recente werk van de medewerker en werkt ze het tabblad AI-prestaties bij. De pagina wacht tot de analyse klaar is; dat kan even duren.

### [[action:employees/resource.actions.edit.label]] {#action-employee-edit}

Opent het bewerkformulier.

## Een medewerker bewerken {#edit}

Alleen voor beheerders. Je kunt het e-mailadres, het gsm-nummer, de notities en de profielfoto wijzigen (zie [waar de gegevens vandaan komen](#erp)).

### [[action:employees/resource.actions.save.label]] {#action-employee-save}

Bewaart je wijzigingen.

### [[action:employees/resource.actions.cancel.label]] {#action-employee-cancel}

Verlaat het formulier zonder te bewaren.

### [[action:filament-actions::delete.single.label]] {#action-employee-delete}

Niet beschikbaar: medewerkers kun je hier niet verwijderen, omdat ze uit het ERP komen. Zet het ERP een medewerker op inactief, dan doet de synchronisatie dat hier ook.

## AI-prestaties {#ai-performance}

Alleen voor beheerders. Dit tabblad toont de laatste AI-analyse van de medewerker en wanneer ze gemaakt werd.

### [[action:employees/resource.actions.refresh_ai.label]] {#action-employee-refreshAi}

Na je bevestiging wordt het profiel meteen herberekend. Dat kan eenmaal per 24 uur; doe je het eerder, dan krijg je te zien dat de limiet bereikt is. Een resultaat dat de afgelopen 7 dagen berekend werd, kan hergebruikt worden.

### [[action:employees/resource.actions.download_pdf.label]] {#action-employee-downloadPdf}

Downloadt een pdf-rapport met de plaats van de medewerker in het team, het percentiel, het burn-outrisico en de uren per project van deze week en maand.

## Uren {#hours}

Het tabblad uren toont de gewerkte uren van de medewerker voor één maand, week per week, met de trend van het jaar. Met de twee knoppen bovenaan, die de naam tonen van de maand waar ze naartoe leiden, ga je naar een andere maand.

### Vorige maand {#action-employee-prev_month}

Toont de maand ervoor. De knop toont de naam van die maand.

### Volgende maand {#action-employee-next_month}

Toont de maand erna. De knop toont de naam van die maand.

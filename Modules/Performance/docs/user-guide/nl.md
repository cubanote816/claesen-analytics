---
module: Performance
title: Prestaties
navigation_label: Prestaties
locale: nl
summary: Hoe de projectlijst en de AI-projectinzichten werken, en welke analyses elke dag vanzelf lopen.
---
## Overzicht {#overview}

Prestaties geeft een financieel en operationeel beeld van de projecten in het ERP, met een AI-analyse per project: een samenvatting en een efficiëntiescore voor actieve projecten, en een strategische analyse (SWOT) voor afgeronde projecten. Je vindt het onder [[nav:navigation.groups.workforce_performance > performance::projects.navigation_label]].

Het item Projecten in het menu draagt het label **DEMO**. Gebruik de cijfers en analyses als richtlijn, niet als definitieve cijfers.

## Wie mag wat {#access}

Elke gebruiker van het beheerpaneel behalve de rol technieker opent deze schermen en deze handleiding.

## Wat vanzelf loopt {#schedule}

- Elke nacht om 02:00 worden de medewerkers en facturen met het ERP gesynchroniseerd, en wordt voor elk project een AI-analyse in de wachtrij gezet. Afgeronde projecten die al geanalyseerd zijn, en actieve projecten waarvan de gegevens niet veranderd zijn, worden overgeslagen.
- Elke ochtend om 09:00 worden de cijfers en de efficiëntiescore van de actieve projecten herberekend. Zolang een project geen positieve marge heeft, zegt zijn score weinig.

## Projecten {#projects}

[[label:performance::projects.navigation_label]] toont de projecten uit het ERP. De tabbladen bovenaan filteren alle projecten, de actieve (het tabblad dat standaard opent), projecten met uren deze maand en projecten met facturen die nog geïnd moeten worden. Klik op een project om het inzicht te openen.

## Projectinzichten {#project-insights}

Een projectinzicht toont de cijfers van het project, het team dat eraan werkte en de laatste AI-analyse. Een nieuwe analyse komt in de wachtrij en verschijnt zodra de wachtrij ze verwerkt heeft; laad het inzicht opnieuw om ze te zien.

### [[action:filament-actions::view.single.label]] {#action-project-insight-view}

Opent het inzicht van een project. Vanuit [[label:performance::projects.navigation_label]] doet een klik op een project hetzelfde.

### [[action:performance::project_insight.fields.reanalyze]] {#action-project-insight-reanalyze}

In de lijst met inzichten (die geen eigen menu-item heeft), voor afgeronde projecten: na je bevestiging wordt een nieuwe AI-analyse van het project in de wachtrij gezet. Heeft het project al zijn strategische analyse, dan verandert er niets.

### [[action:performance::project_insight.actions.ai_analysis.label]] {#action-project-insight-ai_analysis}

Bovenaan een projectinzicht, voor actieve en afgeronde projecten: na je bevestiging wordt een nieuwe AI-analyse in de wachtrij gezet. Bij een actief project worden de samenvatting en de efficiëntiescore vernieuwd als de projectgegevens veranderd zijn; bij een afgerond project wordt de strategische analyse één keer gemaakt en niet opnieuw.

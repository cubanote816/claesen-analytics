---
module: Opportunities
title: Handleiding Kansen
navigation_label: Kansen
locale: nl
summary: Hoe aanbestedingen van openbare portalen kansen worden, hoe ze worden gescoord, hoe je feedback geeft, Bid / No-Bid-beslissingen, uitkomsten en kostenramingen vastlegt, en hoe je de werf-opdrachten, de bedrijfsregels en de pagina Belgische markt leest.
---
## Overzicht {#overview}

De module Kansen zoekt openbare aanbestedingen die bij Claesen kunnen passen, evalueert ze en bewaart de beslissingen van het team erover. Een kans is één procedure voor een overheidsopdracht, bijvoorbeeld één aanbesteding van een Belgische, Nederlandse of Duitse aanbestedende dienst. Het systeem leest de aankondigingen op openbare portalen, scoort hoe goed elke aanbesteding past en rangschikt ze, zodat een mens kan beslissen wat er gebeurt. De lijst ordent, een mens beslist.

De schermen staan onder [[nav:navigation.groups.growth_acquisition > opportunities::resource.opportunities.navigation]], [[nav:navigation.groups.growth_acquisition > opportunities::resource.commercial_preferences.navigation]], [[nav:navigation.groups.growth_acquisition > opportunities::resource.works_award.navigation]] en [[nav:navigation.groups.growth_acquisition > opportunities::belgian_market.navigation_label]].

Kort samengevat:

1. Aankondigingen komen vanzelf binnen vanaf de [aanbestedingsportalen](#data-sources).
2. Elke aankondiging wordt [geëvalueerd](#evaluation) en krijgt een niveau en een fit-score.
3. Je opent een kans bij [[label:opportunities::resource.opportunities.navigation]], leest de aankondiging en de evaluatie, en [geeft feedback](#action-opportunity-recordRelevance), [legt een Bid / No-Bid-beslissing vast](#action-opportunity-recordPursuitDecision) en later [de uitkomst](#action-opportunity-recordCommercialOutcome).
4. De [wekelijkse digest](#weekly-digest) kan de beste openstaande kansen mailen; hij wordt nog niet verstuurd.

Alle schermen van deze module dragen een BETA-label. Beweeg erover om de uitleg te lezen: [[label:opportunities::resource.beta_tooltip]]

## Wie wat mag doen {#access}

Alleen super admins en admins kunnen de schermen van Kansen openen, en deze handleiding volgt dezelfde regel. Technici en andere rollen zien de module niet.

Niets in de module kan worden verwijderd. Beslissingen, feedback, uitkomsten en kostenramingen worden als historiek bewaard: een correctie is een nieuwe invoer en de oudere blijven zichtbaar.

## Waar de aanbestedingen vandaan komen {#data-sources}

Het systeem leest de openbare aankondigingen van deze portalen:

- **TED**, het Europese aanbestedingsportaal. Openstaande aanbestedingen worden elke dag om 06:00 automatisch ingelezen. TED-gunningen voor werken en ontwerp worden elke dag om 06:30 automatisch ingelezen, over de voorbije 30 dagen; ze voeden [[label:opportunities::resource.works_award.navigation]].
  Op basis van die gunningen worden elke dag om 07:15 automatisch werfleads aangemaakt.
- **BOSA** (publicprocurement.be), het Belgische publicatieportaal. Het voedt [[label:opportunities::belgian_market.navigation_label]]. Het is één keer manueel geladen, met de aankondigingen sinds 1 januari 2026; het wordt nog niet volgens een planning ingelezen.
- **TenderNed**, het Nederlandse portaal. Tot nu toe niet geladen.
- **Vergabemarktplatz NRW** (evergabe.nrw.de), het portaal van Noordrijn-Westfalen. Tot nu toe niet geladen.
- **Duitsland: federale aanbestedingen (BeschA, via Open Contracting)**: de aankoopgegevens van de Duitse federale aankoopdienst (Beschaffungsamt des BMI), gedownload als één bestand per jaar uit het Open Contracting Data Registry. Tot nu toe niet geladen.

Alle tijden zijn Brusselse tijd. Alleen TED wordt volgens een planning ingelezen. De andere bronnen worden manueel geladen door een technisch beheerder, waardoor hun gegevens ouder kunnen zijn of ontbreken. Mis je een aanbesteding, vraag dan aan een technisch beheerder wanneer die bron voor het laatst is geladen.

Een aanbesteding die opnieuw of gewijzigd wordt gepubliceerd, wordt een nieuwe aankondiging bij dezelfde kans. De schermen tonen altijd de laatste aankondiging.

## Hoe een kans wordt geëvalueerd {#evaluation}

Een evaluatie wordt per aankondiging gemaakt, en niemand moet er iets voor invullen. Nieuwe TED-aanbestedingen worden elke dag om 07:30 automatisch geëvalueerd, nadat ze zijn ingelezen. Aanbestedingen uit de andere bronnen worden geëvalueerd wanneer een technisch beheerder dat start, waardoor een nieuwe kans uit die bronnen een tijdje [[label:opportunities::resource.opportunities.no_evaluation]] kan tonen. Een aanbesteding waarvan de indieningstermijn al verstreken is, wordt niet geëvalueerd: ze blijft in de lijst en op [[label:opportunities::belgian_market.navigation_label]] staan, maar krijgt geen niveau of fit-score.

De tekst van de aanbesteding wordt door AI gelezen, en elk scherm en elke e-mail met een evaluatie zegt dat ook: [[label:opportunities::resource.opportunities.ai_disclosure]] Beschouw het als een eerste lezing om na te kijken, niet als een beslissing.

Een evaluatie kijkt naar drie dingen, telkens alleen wanneer de informatie bekend is:

- **Technische fit:** of Claesen kan leveren wat de aanbesteding vraagt.
- **Economische aantrekkelijkheid:** of de verwachte marge boven de minimummarge ligt. Hiervoor is een [kostenraming](#cost-assessments) nodig; zonder blijft de winstgevendheid onbekend en wordt ze nooit geraden.
- **Tijdelijke haalbaarheid:** of er voor de indieningstermijn nog genoeg tijd is om een offerte voor te bereiden. Een korte voorbereidingstijd wordt gesignaleerd.

Het resultaat staat in de velden [[label:opportunities::resource.opportunities.fields.tier]], [[label:opportunities::resource.opportunities.fields.fit_score]], [[label:opportunities::resource.opportunities.fields.evidence_coverage]] en [[label:opportunities::resource.opportunities.fields.profitability_status]]. De bewijsdekking zegt hoeveel van de evaluatie op bekende informatie steunt.

Het niveau zegt wat je met de kans moet doen:

| Niveau | Betekenis |
| --- | --- |
| `scored` | Geëvalueerd met voldoende bewijs en zonder openstaand risico. Heeft een fit-score. |
| `needs_review` | Een mens moet ernaar kijken: de bewijsdekking is te laag of minstens één risico of ontbrekend gegeven werd gesignaleerd. |
| `deprioritized` | Iemand markeerde de kans als `irrelevant` via [relevantiefeedback](#action-opportunity-recordRelevance). |
| `incomplete` | De AI kon de tekst van de aanbesteding niet lezen. Heeft geen fit-score. |
| `eliminated` | Uitgesloten: het land staat als uitgesloten in een [bedrijfsregel](#commercial-preferences), of de aanbesteding vereist een bekwaamheid die Claesen niet heeft. Heeft geen fit-score. |

De waarden van het niveau, de winstgevendheid en de AI-extractiestatus worden getoond zoals hierboven geschreven, niet vertaald.

Een No-Bid-beslissing en een Lost-uitkomst worden bij latere evaluaties als context getoond; ze veranderen de score niet.

## Kansen {#opportunities}

[[nav:navigation.groups.growth_acquisition > opportunities::resource.opportunities.navigation]] toont alle kansen, de beste eerst: de hoogste [[label:opportunities::resource.opportunities.fields.fit_score]] bovenaan, daarna de vroegste [[label:opportunities::resource.opportunities.fields.deadline]]. Kansen die nog niet zijn geëvalueerd of waarvan de termijn onbekend is, staan achteraan. Zoek op titel om er een te vinden.

De kolommen zijn [[label:opportunities::resource.opportunities.fields.title]], [[label:opportunities::resource.opportunities.fields.country]], [[label:opportunities::resource.opportunities.fields.deadline]], [[label:opportunities::resource.opportunities.fields.required_accreditation]], [[label:opportunities::resource.opportunities.fields.tier]], [[label:opportunities::resource.opportunities.fields.fit_score]] en [[label:opportunities::resource.opportunities.fields.profitability_status]].

Kansen kunnen hier niet worden aangemaakt, gewijzigd of verwijderd: ze komen van de portalen.

## Een kans {#opportunity-record}

Open een kans om twee onderdelen te zien.

**[[label:opportunities::resource.opportunities.notice_section]]**: de laatste aankondiging met [[label:opportunities::resource.opportunities.fields.title]], [[label:opportunities::resource.opportunities.fields.description]], [[label:opportunities::resource.opportunities.fields.buyer]], [[label:opportunities::resource.opportunities.fields.country]], [[label:opportunities::resource.opportunities.fields.cpv_codes]], [[label:opportunities::resource.opportunities.fields.deadline]], [[label:opportunities::resource.opportunities.fields.required_accreditation]] en [[label:opportunities::resource.opportunities.fields.value]]. De vereiste erkenning wordt per categorie en klasse getoond. Vermeldt de aankondiging er geen, of kon het systeem ze niet lezen, dan zie je: [[label:opportunities::resource.opportunities.no_accreditation]]

**[[label:opportunities::resource.opportunities.evaluation_section]]**: de AI-melding, het [[label:opportunities::resource.opportunities.fields.tier]], de [[label:opportunities::resource.opportunities.fields.fit_score]], de [[label:opportunities::resource.opportunities.fields.evidence_coverage]], de [[label:opportunities::resource.opportunities.fields.profitability_status]] en de [[label:opportunities::resource.opportunities.fields.ai_status]]. Dit onderdeel verschijnt pas zodra de kans is geëvalueerd.

Bovenaan de pagina staan de drie knoppen hieronder. Onder de onderdelen staan vier tabellen: [[label:opportunities::resource.opportunities.relations.feedback]], [[label:opportunities::resource.opportunities.relations.pursuit_decisions]], [[label:opportunities::resource.opportunities.relations.commercial_outcomes]] en [[label:opportunities::resource.opportunities.relations.cost_assessments]]. Zie [de historiektabellen](#history).

### [[action:opportunities::resource.opportunities.actions.record_relevance]] {#action-opportunity-recordRelevance}

Geef aan of deze kans relevant is voor Claesen. Kies de [[label:opportunities::resource.opportunities.actions.assessment]]: `relevant`, `irrelevant` of `not_sure`. Kies eventueel een [[label:opportunities::resource.opportunities.actions.reason_category]] (`service_fit`, `cost_margin`, `travel`, `temporal_capacity`, `deadline` of `other`) en voeg een [[label:opportunities::resource.opportunities.actions.reason]] toe.

Na het opslaan zie je de melding [[label:opportunities::resource.opportunities.actions.feedback_recorded]] en wordt de pagina herladen. De invoer verschijnt in de tabel [[label:opportunities::resource.opportunities.relations.feedback]] met je naam en het tijdstip.

`irrelevant` verplaatst de kans naar het niveau `deprioritized` de volgende keer dat ze wordt geëvalueerd. Feedback wordt nooit overschreven: zijn twee personen het oneens, dan worden beide invoeren getoond.

### [[action:opportunities::resource.opportunities.actions.record_pursuit_decision]] {#action-opportunity-recordPursuitDecision}

Leg vast of Claesen op deze aanbesteding ingaat. Kies de [[label:opportunities::resource.opportunities.actions.state]]: `bid`, `no_bid`, `pending` (nog niet beslist) of `unknown`. Voeg eventueel een [[label:opportunities::resource.opportunities.actions.rationale]] toe.

Na het opslaan zie je [[label:opportunities::resource.opportunities.actions.pursuit_decision_recorded]]. De invoer verschijnt in de tabel [[label:opportunities::resource.opportunities.relations.pursuit_decisions]]. Een beslissing `no_bid` haalt de kans uit de [wekelijkse digest](#weekly-digest). Een nieuwe beslissing wijzigt nooit de oudere beslissingen, de feedback of de uitkomst.

### [[action:opportunities::resource.opportunities.actions.record_commercial_outcome]] {#action-opportunity-recordCommercialOutcome}

Leg vast hoe de aanbesteding is afgelopen. Kies de [[label:opportunities::resource.opportunities.actions.state]]: `won`, `lost`, `not_yet_known` of `unknown`.

Een uitkomst `won` of `lost` vraagt bewijs:

- een [[label:opportunities::resource.opportunities.actions.outcome_at]], en
- minstens één van [[label:opportunities::resource.opportunities.actions.evidence_notice_id]] (kies een van de aankondigingen van deze kans), [[label:opportunities::resource.opportunities.actions.evidence_locator]] of [[label:opportunities::resource.opportunities.actions.evidence_sha256]].

Ontbreken ze, dan toont het formulier "A Won or Lost outcome requires an outcome date." of "A Won or Lost outcome requires at least one evidence field." (de meldingen staan in het Engels) en wordt niets opgeslagen. Voeg eventueel een [[label:opportunities::resource.opportunities.actions.rationale]] toe.

Na het opslaan zie je [[label:opportunities::resource.opportunities.actions.commercial_outcome_recorded]]. De invoer verschijnt in de tabel [[label:opportunities::resource.opportunities.relations.commercial_outcomes]]. Een uitkomst `won` of `lost` haalt de kans uit de [wekelijkse digest](#weekly-digest).

## De historiektabellen {#history}

Drie tabellen onder een kans tonen wat mensen hebben vastgelegd, de nieuwste eerst:

- [[label:opportunities::resource.opportunities.relations.feedback]]: [[label:opportunities::resource.opportunities.relations.assessment]], [[label:opportunities::resource.opportunities.relations.reason_category]], [[label:opportunities::resource.opportunities.relations.reason]], [[label:opportunities::resource.opportunities.relations.actor]] en [[label:opportunities::resource.opportunities.relations.when]].
- [[label:opportunities::resource.opportunities.relations.pursuit_decisions]]: [[label:opportunities::resource.opportunities.relations.state]], [[label:opportunities::resource.opportunities.relations.rationale]], [[label:opportunities::resource.opportunities.relations.actor]] en [[label:opportunities::resource.opportunities.relations.when]].
- [[label:opportunities::resource.opportunities.relations.commercial_outcomes]]: [[label:opportunities::resource.opportunities.relations.state]], [[label:opportunities::resource.opportunities.relations.outcome_at]], [[label:opportunities::resource.opportunities.relations.evidence]], [[label:opportunities::resource.opportunities.relations.rationale]], [[label:opportunities::resource.opportunities.relations.actor]] en [[label:opportunities::resource.opportunities.relations.when]].

Deze tabellen zijn alleen-lezen. De drie historieken zijn onafhankelijk van elkaar: een No-Bid-beslissing is geen Lost-uitkomst, en een uitkomst herschrijft nooit eerdere feedback of beslissingen.

## Kostenramingen {#cost-assessments}

De tabel [[label:opportunities::resource.opportunities.relations.cost_assessments]] toont de kostenramingen die voor een kans zijn vastgelegd, de nieuwste eerst: [[label:opportunities::resource.opportunities.relations.when]], [[label:opportunities::resource.opportunities.relations.cost_total]] (de som van de regels die van toepassing zijn, in EUR), [[label:opportunities::resource.opportunities.relations.rationale]] en [[label:opportunities::resource.opportunities.relations.actor]].

De evaluatie gebruikt de laatste raming om de verwachte marge te berekenen. Een kostenraming kan worden toegevoegd, maar nooit gewijzigd of verwijderd. Wil je bedragen corrigeren, leg dan een nieuwe raming vast; de oudere blijft als historiek zichtbaar.

### [[action:opportunities::resource.opportunities.relations.cost_create]] {#action-opportunity-cost-assessments-create}

Het formulier opent met de vier verplichte kostenregels al aanwezig: [[label:opportunities::resource.opportunities.relations.cost_category_execution]], [[label:opportunities::resource.opportunities.relations.cost_category_transport]], [[label:opportunities::resource.opportunities.relations.cost_category_lodging]] en [[label:opportunities::resource.opportunities.relations.cost_category_per_diem]]. Alle vier zijn verplicht: [[label:opportunities::resource.opportunities.relations.cost_lines_help]]

Voor elke regel in [[label:opportunities::resource.opportunities.relations.cost_lines]]:

1. Kies de [[label:opportunities::resource.opportunities.relations.cost_category]]. Je kan regels toevoegen voor [[label:opportunities::resource.opportunities.relations.cost_category_machinery]], [[label:opportunities::resource.opportunities.relations.cost_category_financing]] en [[label:opportunities::resource.opportunities.relations.cost_category_other]]. Een categorie kan één keer worden gebruikt.
2. Kies de [[label:opportunities::resource.opportunities.relations.cost_applicability]]: [[label:opportunities::resource.opportunities.relations.cost_applies]] of [[label:opportunities::resource.opportunities.relations.cost_not_applicable]].
3. Is de regel van toepassing, vul dan het [[label:opportunities::resource.opportunities.relations.cost_amount]] in (nul of meer). De [[label:opportunities::resource.opportunities.relations.cost_currency]] ligt vast op EUR.
4. Is de regel niet van toepassing, leg dan bij [[label:opportunities::resource.opportunities.relations.cost_note]] uit waarom (verplicht). [[label:opportunities::resource.opportunities.relations.cost_note_help]]

Voeg eventueel een [[label:opportunities::resource.opportunities.relations.rationale]] toe (maximaal 2000 tekens) en geef bij [[label:opportunities::resource.opportunities.relations.evidence]] aan waar de bedragen vandaan komen (maximaal 1024 tekens): [[label:opportunities::resource.opportunities.relations.evidence_help]]

De nieuwe raming wordt gebruikt de volgende keer dat de kans wordt geëvalueerd.

## Bedrijfsregels {#commercial-preferences}

[[nav:navigation.groups.growth_acquisition > opportunities::resource.commercial_preferences.navigation]] bevat de landen waarin Claesen bij voorkeur wel of niet wil werken. De evaluatie leest de actieve regels: een aankondiging uit een land dat een actieve regel uitsluit, krijgt het niveau `eliminated`.

De lijst toont [[label:opportunities::resource.commercial_preferences.fields.scope]], [[label:opportunities::resource.commercial_preferences.fields.source]] (of [[label:opportunities::resource.commercial_preferences.global]] wanneer de regel voor elk portaal geldt), [[label:opportunities::resource.commercial_preferences.fields.country]], [[label:opportunities::resource.commercial_preferences.fields.disposition]], [[label:opportunities::resource.commercial_preferences.fields.is_active]] ([[label:opportunities::resource.commercial_preferences.active]] of [[label:opportunities::resource.commercial_preferences.archived]]), [[label:opportunities::resource.commercial_preferences.fields.updated_by]] en [[label:opportunities::resource.commercial_preferences.fields.updated_at]].

Een regel wordt nooit verwijderd. Zet [[label:opportunities::resource.commercial_preferences.fields.is_active]] uit om ze te archiveren: [[label:opportunities::resource.commercial_preferences.fields.is_active_help]]

Een regel kan alleen worden toegepast op een aankondiging met een land als code van twee letters. Ontbreekt het land of staat het in een andere vorm, dan wordt de aankondiging niet op grond van het land geëlimineerd en legt de evaluatie vast dat deze controle niet kon worden uitgevoerd.

### [[action:filament-actions::create.single.label?label=opportunities::resource.commercial_preferences.model_label]] {#action-commercial-preference-create}

1. Kies het [[label:opportunities::resource.commercial_preferences.fields.scope]]: `global` (elk portaal) of `source` (één portaal). Kies bij `source` ook de [[label:opportunities::resource.commercial_preferences.fields.source]].
2. Vul de [[label:opportunities::resource.commercial_preferences.fields.country]] in. [[label:opportunities::resource.commercial_preferences.fields.country_help]]
3. Kies de [[label:opportunities::resource.commercial_preferences.fields.disposition]]: `preferred` of `excluded`.
4. Zet [[label:opportunities::resource.commercial_preferences.fields.is_active]] aan als de regel meteen moet gelden. Een nieuwe regel is standaard gearchiveerd.

Dezelfde verklaring kan niet twee keer worden ingevoerd, ook niet als de bestaande gearchiveerd is: het formulier verwijst je naar de bestaande regel, die je dan kan wijzigen.

### [[action:filament-actions::edit.single.label]] {#action-commercial-preference-edit}

Wijzig het bereik, de bron, het land, de voorkeur of de actief-schakelaar van een regel en sla op. Zo archiveer je een regel ook of zet je ze weer aan. De wijziging geldt de volgende keer dat een kans wordt geëvalueerd.

## Werf-opdrachten {#works-awards}

[[nav:navigation.groups.growth_acquisition > opportunities::resource.works_award.navigation]] toont gegunde opdrachten voor werken en ontwerp, zoals ze op TED zijn gepubliceerd. Het zijn geen aanbestedingen om op in te schrijven en ze worden nooit gescoord. Ze tonen wie net een project won dat verlichting nodig zal hebben, zodat de winnaar kan worden benaderd.

De lijst is alleen-lezen en toont de nieuwste eerst: [[label:opportunities::resource.works_award.fields.publication_number]] (kopieerbaar, en een link naar de aankondiging op TED), [[label:opportunities::resource.works_award.fields.title]], [[label:opportunities::resource.works_award.fields.buyer]], [[label:opportunities::resource.works_award.fields.country]], [[label:opportunities::resource.works_award.fields.winner]] ([[label:opportunities::resource.works_award.no_winner]] wanneer TED er geen vermeldt), [[label:opportunities::resource.works_award.fields.value]] en [[label:opportunities::resource.works_award.fields.published_at]]. De kolom [[label:opportunities::resource.works_award.fields.cpv_codes]] kan je aanzetten.

Filters:

- [[label:opportunities::resource.works_award.fields.country]]: alleen de landen die in de lijst voorkomen.
- [[label:opportunities::resource.works_award.filters.month]].
- [[label:opportunities::resource.works_award.fields.winner]]: [[label:opportunities::resource.works_award.filters.winner_published]] of [[label:opportunities::resource.works_award.filters.winner_missing]].
- [[label:opportunities::resource.works_award.filters.imported]]: [[label:opportunities::resource.works_award.filters.imported_yes]] of [[label:opportunities::resource.works_award.filters.imported_no]]. Zo zie je of de opdracht al een lead is in de module Prospects.

Open een opdracht om het onderdeel [[label:opportunities::resource.works_award.sections.award]] te zien met, naast het bovenstaande, de [[label:opportunities::resource.works_award.fields.winner_identifier]], de [[label:opportunities::resource.works_award.fields.description]] en [[label:opportunities::resource.works_award.fields.observed_at]], het moment waarop het systeem de aankondiging las.

## Belgische markt {#belgian-market}

[[nav:navigation.groups.growth_acquisition > opportunities::belgian_market.navigation_label]] is een alleen-lezen overzicht voor het management: [[label:opportunities::belgian_market.subtitle]]. Het is opgebouwd uit wat het systeem al bewaart, niet uit een live oproep naar BOSA of TED. Een lijn bovenaan toont wanneer BOSA en TED voor het laatst zijn geladen.

De pagina zegt het zelf duidelijk: [[label:opportunities::belgian_market.honesty]]

Ze heeft vier kerncijfers en vier blokken, allemaal voor het lopende jaar:

- **[[label:opportunities::belgian_market.kpi.wins?year=dit jaar]]**, met hoeveel daarvan enkel op BOSA staan, en het blok **[[label:opportunities::belgian_market.wins.heading?year=dit jaar]]**: de gunningen waarin Claesen winnaar is, met aanbesteder, opdracht en of de gunning ook op TED staat. Klik op een opdracht om de bijhorende kans te openen.
- **[[label:opportunities::belgian_market.kpi.not_on_ted]]**: hoeveel Belgische publicaties BOSA niet aan TED koppelt, en het blok **[[label:opportunities::belgian_market.visibility.heading]]**, opgesplitst in aanbestedingen en gunningen. [[label:opportunities::belgian_market.visibility.caveat]]
- **[[label:opportunities::belgian_market.kpi.open]]** en **[[label:opportunities::belgian_market.kpi.core]]**, en het blok **[[label:opportunities::belgian_market.open.heading]]**: de eerste tien openstaande Belgische aanbestedingen, geordend op fit en daarna op sluitingsdatum, met de vereiste erkenning en een waarschuwing bij een korte voorbereidingstijd.
- Het blok **[[label:opportunities::belgian_market.competitors.heading]]**: de bedrijven die dit jaar de meeste BOSA-gunningen met een CPV-code voor verlichting wonnen.

## De wekelijkse digest {#weekly-digest}

De wekelijkse digest is een e-mail met de titel "Weekly qualified pipeline" (in het Engels). Ze toont de kansen die een blik waard zijn, de beste eerst. Een kans staat erin wanneer:

- haar laatste evaluatie het niveau `scored` heeft,
- haar laatste aankondiging nog openstaat (niet geannuleerd of afgerond, en de indieningstermijn is niet verstreken), en
- niemand een uitkomst `won` of `lost` of een beslissing `no_bid` voor de kans heeft vastgelegd.

Elk item toont de titel, de omschrijving, de aanbestedende dienst, het land, de indieningstermijn, de waarde wanneer die bekend is, de fit-score, de bewijsdekking, de AI-extractiestatus en de risico's of ontbrekende gegevens. De mail vermeldt dat de evaluaties door AI zijn gegenereerd. Komt niets in aanmerking, dan staat dat erin.

Alleen ontvangers die actief en bevestigd zijn, ontvangen hem. Er is in het paneel geen scherm om de ontvangers te beheren of de digest te versturen; een technisch beheerder doet dat. De digest is niet ingepland en is tot nu toe niet verstuurd: er zijn nog geen ontvangers ingesteld, dus hij zou niemand bereiken. Vraag het aan een technisch beheerder als je hem wilt ontvangen.

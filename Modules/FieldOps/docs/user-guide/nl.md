---
module: FieldOps
title: LightAtlas
navigation_label: LightAtlas
locale: nl
summary: Hoe de installaties van elke klant worden bijgehouden, hoe meldingen en werkorders van melding tot validatie worden afgehandeld, en hoe de catalogi worden beheerd.
---
## Overzicht {#overview}

LightAtlas houdt de verlichtingsinstallaties bij die voor klanten worden onderhouden: van de complexen en terreinen tot elk armatuur en elektrische kast, met hun volledige onderhoudsgeschiedenis. Klanten zullen problemen melden via het klantenportaal (nog niet in gebruik); de backoffice maakt van problemen werkorders, en techniekers voeren ze uit en rapporteren terug.

Je vindt de module onder [[nav:navigation.groups.field_operations > fieldops::resource.complexes.navigation]] en de andere items van die groep.

Kort samengevat: een klant [meldt een probleem](#service-requests), jij [maakt een werkorder aan](#action-fo-maintenance-request-convert) en wijst een technieker toe, de technieker [rondt ze af](#action-my-work-orders-complete), en jij [valideert ze](#action-fo-maintenance-work-order-validateAndClose); het resultaat blijft in de [onderhoudsgeschiedenis](#maintenance-records).

## Wie mag wat {#access}

- Beheerders en superbeheerders gebruiken elk LightAtlas-scherm behalve de catalogi.
- Alleen een superbeheerder ziet de [catalogi](#catalogs).
- Techniekers zien alleen [[label:fieldops::resource.work_orders.my_work_orders.navigation]] en deze handleiding. Beheerders zien dat scherm niet, tenzij ze ook de rol technieker hebben. In de veldapp ziet een technieker alleen de installaties van de aan hem toegewezen klanten (plus de uitrusting van zijn eigen openstaande werkbonnen), leest hij hun meldingen en historiek zonder ze te wijzigen en ziet hij alleen zijn eigen werkbonnen. Een beheerder wijst de klanten toe in het gebruikersformulier: zie «Klanten toewijzen aan een technieker» in de handleiding Gebruikers en toegang.
- Projectmanagers gebruiken het beheerpaneel niet: zij werken in de veldapp. Ze zien de werkorders van de aan hen toegewezen klanten (van alle klanten als ze toegang tot alle klanten hebben) en hun eigen werkorders, en voor die klanten nemen ze meldingen aan en beantwoorden ze, plannen ze werkorders en sturen ze ingediend werk terug. Zie [werkorders in de veldapp](#project-manager-field-app).
- Klanten gebruiken het beheerpaneel niet: zodra het klantenportaal live is, melden en volgen ze daar hun meldingen.

## Hoe de installaties zijn opgebouwd {#hierarchy}

LightAtlas beschrijft elke installatie van boven naar beneden:

- een **complex** (bijvoorbeeld een sportpark) hoort bij één klant en heeft één of meer **terreinen**;
- een **mast** (of een dakconstructie) staat op één of meer terreinen van een complex;
- een mast draagt een onbeperkt aantal **rekken**;
- een rek houdt de **armaturen** vast, elk op een genummerde positie;
- **elektrische kasten** kun je koppelen aan een complex, een terrein of een mast.

[[label:fieldops::resource.clients.navigation]] en [[label:fieldops::resource.complexes.navigation]] zijn je startpunt; het menu bevat ook de meldingen, de werkorders, de onderhoudsplannen en, voor een superbeheerder, de catalogi, die hieronder worden beschreven. Terreinen, masten, rekken, armaturen en elektrische kasten staan niet in het menu: je bereikt ze door een complex te openen en de tabbladen te volgen, of door op een marker op de kaart te klikken; het kruimelpad bovenaan toont de weg die je volgde.

Verwijder je een complex, terrein, mast, rek of elektrische kast, dan gaat het naar de prullenbak: het is niet gewist en je kunt het herstellen. Een eerder verwijderd complex blijft in de lijst met complexen staan, maar de lijst heeft geen verwijderknop en geen filter op verwijderde items meer: om een complex uit LightAtlas te halen, zet je [[label:fieldops::resource.complexes.fields.is_sports_facility]] uit. In het beheerpaneel hebben armaturen geen verwijderknop: je [vervangt](#action-luminaire-replaceLuminaire) ze of [neemt ze uit dienst](#action-luminaire-removeLuminaire), zodat hun geschiedenis bewaard blijft. Een armatuur dat elders (bijvoorbeeld in de veldapp) is verwijderd, kun je herstellen.

## Klanten {#clients}

[[nav:navigation.groups.field_operations > fieldops::resource.clients.navigation]] toont de klanten met hun contactgegevens en het aantal complexen. Dit scherm is alleen-lezen: klanten worden elders bijgehouden. De pagina van een klant toont de contactgegevens en de complexen van de klant; klik op een complex om het te openen.

## Complexen {#complexes}

[[nav:navigation.groups.field_operations > fieldops::resource.complexes.navigation]] toont de complexen. Ze komen uit de andere systemen van het bedrijf, dus er is geen knop om er een aan te maken, en de klant en het adres kun je hier niet wijzigen. De pagina van een complex heeft een kaart en de tabbladen [[label:fieldops::resource.terrains.navigation]] en [[label:fieldops::resource.electrical_boards.navigation]].

De lijst toont één rij per complex: de [[label:fieldops::resource.complexes.fields.name]] met de klant eronder, de [[label:fieldops::resource.complexes.fields.city]], de [[label:fieldops::resource.complexes.fields.location]] ([[label:fieldops::resource.complexes.location_state.confirmed]]: een punt dat iemand plaatste of bevestigde; [[label:fieldops::resource.complexes.location_state.approximate]]: een punt uit het adres dat niemand bevestigde; [[label:fieldops::resource.complexes.location_state.to_locate]]: nog geen punt), de [[label:fieldops::resource.complexes.fields.equipment]] (terreinen, masten en elektrische kasten), de [[label:fieldops::resource.complexes.fields.open_requests]] en de schakelaar [[label:fieldops::resource.complexes.fields.is_sports_facility]]. Zoek op naam, klant of stad. De filters beperken de lijst op [[label:fieldops::resource.complexes.filters.client]], op [[label:fieldops::resource.complexes.filters.equipment.label]] (met of zonder) en op open meldingen ([[label:fieldops::resource.complexes.filters.open_requests.with]] of [[label:fieldops::resource.complexes.filters.open_requests.without]]). De lijst toont 25 complexen per pagina. Aan het einde van elke rij openen of bewerken pictogramknoppen het complex (wijs er een aan om de naam te zien). Op een telefoon is elk complex een kaart waarop de klant en de locatie zichtbaar blijven. Boven de lijst verdelen tabbladen de complexen en tonen ze hoeveel er in zitten: [[label:fieldops::resource.complexes.tabs.all]] (elk complex, ook de verborgen), [[label:fieldops::resource.complexes.tabs.to_review]] (complexen die de andere systemen van het bedrijf niet als sportcomplex kunnen bevestigen; zie hieronder), [[label:fieldops::resource.complexes.tabs.location_to_check]] (de complexen zonder coördinaten, of op het vervangpunt 50.503887, 4.469936, of zonder straat, of met een straat zonder huisnummer, zoals «z/n»; een complex dat iemand bevestigde valt daar niet alleen daarom buiten) en [[label:fieldops::resource.complexes.tabs.hidden]] (de complexen die LightAtlas niet toont). Een tabblad werkt samen met zoeken en filters: het beperkt dezelfde lijst. De aantallen op de tabbladen tellen alle complexen en veranderen niet met zoeken of filters.

Niet elk complex is een sportcomplex. De kolom [[label:fieldops::resource.complexes.fields.is_sports_facility]] van de lijst zegt welke complexen LightAtlas toont: een sportcomplex wordt getoond (zo begint alles), een complex dat [[label:fieldops::resource.complexes.status.hidden_in_lightatlas]] is, blijft weg uit de kaart en de lijst met complexen in LightAtlas. Bij het verbergen wordt niets verwijderd en als je het opnieuw toont, komt alles terug zoals het was. Klanten, werkorders en offline wijzigingen die al op de telefoon van een technieker staan, worden niet geraakt. Met de filter [[label:fieldops::resource.complexes.filters.sports_site.label]] zie je enkel sportcomplexen, enkel de verborgen complexen of alle (standaard). Alleen admins en super admins kunnen dit wijzigen.

Sommige complexen staan dubbel in de lijst, vaak bij een andere klant en op hetzelfde adres. Iemand kan er één als duplicaat van het andere markeren, het complex dat blijft: zie [[action:fieldops::resource.complexes.actions.mark_duplicate]]. Een duplicaat is verborgen op de LightAtlas-kaart (lijst en detail) en valt buiten het tabblad [[label:fieldops::resource.complexes.tabs.to_review]]; het blijft in deze lijst, in het klantenportaal en in de API-lijst, met een klein label [[label:fieldops::resource.complexes.duplicates.badge]] onder de naam. Er wordt niets verplaatst, samengevoegd of verwijderd en [[action:fieldops::resource.complexes.actions.unmark_duplicate]] brengt het complex terug precies zoals het was. De pagina van een duplicaat heeft een label dat naar het complex dat blijft verwijst en de pagina van het complex dat blijft somt zijn duplicaten op met links. Met de filter [[label:fieldops::resource.complexes.duplicates.filter.label]] zie je enkel de duplicaten, geen enkele of alle (standaard). Alleen admins en super admins kunnen markeren en de markering weghalen.

Het tabblad [[label:fieldops::resource.complexes.tabs.to_review]] toont de complexen waarvoor de andere systemen van het bedrijf aangeven dat het misschien geen sportcomplex is: de enige projecten die ze voor het complex of voor de klant bevatten, zijn geen sportprojecten. De kolom [[label:fieldops::resource.complexes.fields.review_reason]] zegt waarom. Er wordt niets vanzelf verborgen en de naam van een complex wordt nooit gebruikt: deze complexen blijven in LightAtlas getoond tot iemand beslist. Gebruik op een rij, of voor meerdere geselecteerde complexen, [[action:fieldops::resource.complexes.actions.confirm_sports]] (ze blijven getoond) of [[action:fieldops::resource.complexes.actions.confirm_not_sports]] (ze worden verborgen in LightAtlas, na dezelfde waarschuwing als bij verbergen). Dit zijn de enige twee acties in dit tabblad: de acties om te verbergen en te tonen van de andere tabbladen worden hier niet aangeboden, omdat [[action:fieldops::resource.complexes.actions.confirm_not_sports]] het complex al verbergt; de kolom [[label:fieldops::resource.complexes.fields.equipment]] blijft hier weg om [[label:fieldops::resource.complexes.fields.review_reason]] meer ruimte te geven. De beslissing wordt bewaard met wie en wanneer en het complex verlaat het tabblad. Een complex waarover iemand al met de hand besliste, komt nooit terug in het tabblad. Nieuwe complexen uit de andere systemen van het bedrijf beginnen als sportcomplex. Elke nacht wordt de aanwijzing opnieuw nagekeken voor alle complexen waarover niemand met de hand besliste, nieuwe en bestaande: een complex kan in het tabblad komen en verlaat het vanzelf als de aanwijzing niet meer geldt. Dit stelt alleen voor: er wordt niets vanzelf verborgen en een beslissing met de hand wordt nooit aangeraakt.

### [[action:filament-actions::view.single.label]] {#action-complex-view}

Opent het complex met de kaart en de tabbladen. Bovenaan de kaart staat een samenvatting van wat het complex bevat: [[label:fieldops::resource.complexes.summary.fields]], [[label:fieldops::resource.complexes.summary.poles]], [[label:fieldops::resource.complexes.summary.luminaires]], [[label:fieldops::resource.complexes.summary.electrical_boards]] en [[label:fieldops::resource.complexes.summary.open_requests]]. Het blok [[label:fieldops::resource.complexes.erp.heading]] toont de naam, de klant en het adres als gewone tekst: die worden in het ERP gewijzigd en de nachtelijke update brengt ze hier.

### [[action:filament-actions::edit.single.label]] {#action-complex-edit}

Wijzig de positie op de kaart, en de foto's en documenten. Er is geen zoomveld: wanneer je de pin plaatst of verplaatst, wordt de zoom van de kaart op dat moment mee bewaard, en bewaren zonder de pin te verplaatsen laat de opgeslagen zoom zoals ze was. De naam, de klant en het adres zijn niet bewerkbaar: het blok [[label:fieldops::resource.complexes.erp.heading]] toont ze als gewone tekst, ze worden in het ERP gewijzigd en de nachtelijke update brengt ze hier (een hier ingetypte naam zou worden overschreven), dus bewaren wijzigt ze nooit. Wanneer je de pin op de kaart verplaatst en bewaart, krijgt het complex de status [[label:fieldops::resource.complexes.status.location_confirmed]] (nachtelijke synchronisaties overschrijven bevestigde coördinaten nooit). Bewaren zonder de pin te verplaatsen laat de locatie zoals ze was; om de huidige positie ongewijzigd te bevestigen gebruik je [[action:fieldops::resource.complexes.actions.confirm_location]].

### [[action:fieldops::resource.complexes.actions.open_in_lightatlas]] {#action-complex-openInLightAtlas}

Op de complexpagina en op de bewerkpagina: opent het complex in de LightAtlas-app (`/map/sites/` gevolgd door het nummer van het complex) in een nieuw tabblad. De knop wordt niet getoond zolang het adres van de LightAtlas-app niet is ingesteld.

### [[action:fieldops::resource.complexes.actions.confirm_location]] {#action-complex-confirmLocation}

Op de complexpagina en op de bewerkpagina, alleen zolang het complex een positie heeft en nog niet de status [[label:fieldops::resource.complexes.status.location_confirmed]] heeft: bevestigt de bestaande positie zonder de pin te verplaatsen. Gebruik dit wanneer de benaderende positie al klopt. Een complex zonder positie (nog niet gegeocodeerd) biedt de actie niet aan: plaats de pin en bewaar.

### [[action:fieldops::resource.complexes.actions.hide]] / [[action:fieldops::resource.complexes.actions.show]] {#action-complex-toggleSportsSite}

Klik in de lijst (in elk tabblad behalve [[label:fieldops::resource.complexes.tabs.to_review]]) op het pictogram van [[label:fieldops::resource.complexes.fields.is_sports_facility]], of gebruik de knop op de pagina van het complex, om het in LightAtlas te verbergen of opnieuw te tonen. Het complex bewaart wie het besliste en wanneer. Heeft het complex dat je verbergt terreinen, masten, elektrische kasten, open meldingen of open werkorders, dan toont een venster eerst hoeveel van elk; bevestig om het te verbergen. Opnieuw tonen vraagt nooit om bevestiging. Verwijderde complexen kun je niet verbergen of tonen.

### [[action:fieldops::resource.complexes.actions.mark_duplicate]] {#action-complex-markDuplicate}

Op de pagina van een complex (en op de bewerkpagina): markeert het complex als duplicaat van een ander. Kies het [[label:fieldops::resource.complexes.duplicates.kept_label]]: de complexen op hetzelfde adres (dezelfde straat en postcode, zonder rekening te houden met hoofdletters, accenten en leestekens) staan bovenaan, elk met naam, klant en stad; typ om een ander complex te zoeken dat niet verwijderd en zelf geen duplicaat is. Een venster zegt eerst wat het duplicaat bevat (terreinen, masten, elektrische kasten, open meldingen, open werkorders), dat mee in LightAtlas verborgen wordt. Hebben beide complexen terreinen, masten of elektrische kasten, dan gebeurt er niets: je krijgt te horen dat je moet kiezen welk complex blijft en eerst de uitrusting van het andere moet verplaatsen of verwijderen; er wordt niets automatisch verplaatst of verwijderd. Het complex dat blijft mag zelf geen duplicaat zijn, een complex waartegen anderen gemarkeerd zijn kan geen duplicaat worden (haal die markeringen eerst weg) en een complex kan geen duplicaat van zichzelf zijn. Markeren wijzigt de sportbeslissing, de versie of de uitrusting niet en bewaart wie en wanneer.

### [[action:fieldops::resource.complexes.actions.unmark_duplicate]] {#action-complex-unmarkDuplicate}

Op de pagina van een duplicaat (en op de bewerkpagina), na bevestiging: haalt de duplicaatmarkering weg, met wie en wanneer. Het complex wordt in LightAtlas weer getoond zoals voorheen (tenzij het om een andere reden verborgen is) en kan opnieuw in [[label:fieldops::resource.complexes.tabs.to_review]] komen als het daar voorgesteld was.

### [[action:fieldops::resource.complexes.actions.hide]] {#action-complex-hideInLightAtlas_bulk}

Selecteer complexen in de lijst (in elk tabblad behalve [[label:fieldops::resource.complexes.tabs.to_review]]) en verberg ze samen. Het venster telt op wat de geselecteerde complexen bevatten (terreinen, masten, elektrische kasten, open meldingen, open werkorders). Complexen die al verborgen zijn en verwijderde complexen blijven zoals ze zijn.

### [[action:fieldops::resource.complexes.actions.confirm_sports]] {#action-complex-confirmSportsSite_bulk}

In het tabblad [[label:fieldops::resource.complexes.tabs.to_review]]: selecteer complexen en bevestig ze als sportcomplex. Ze blijven getoond in LightAtlas; de beslissing wordt bewaard (wie en wanneer) en ze verlaten het tabblad.

### [[action:fieldops::resource.complexes.actions.confirm_not_sports]] {#action-complex-confirmNotSportsSite_bulk}

In het tabblad [[label:fieldops::resource.complexes.tabs.to_review]]: selecteer complexen en bevestig dat het geen sportcomplexen zijn. Een venster telt eerst op wat ze bevatten (terreinen, masten, elektrische kasten, open meldingen, open werkorders); er wordt niets verwijderd. Ze worden verborgen in LightAtlas, de beslissing wordt bewaard (wie en wanneer) en ze verlaten het tabblad. Later opnieuw tonen brengt alles terug.

### [[action:fieldops::resource.complexes.actions.confirm_sports]] {#action-complex-confirmSportsSiteRow}

In het tabblad [[label:fieldops::resource.complexes.tabs.to_review]], op de rij van een complex (pictogramknop): bevestigt dat dit complex een sportcomplex is. Het blijft getoond in LightAtlas; de beslissing wordt bewaard (wie en wanneer) en het verlaat het tabblad.

### [[action:fieldops::resource.complexes.actions.confirm_not_sports]] {#action-complex-confirmNotSportsSiteRow}

In het tabblad [[label:fieldops::resource.complexes.tabs.to_review]], op de rij van een complex (pictogramknop): bevestigt dat dit complex geen sportcomplex is. Een venster toont eerst wat het bevat (terreinen, masten, elektrische kasten, open meldingen, open werkorders); er wordt niets verwijderd. Het wordt verborgen in LightAtlas, de beslissing wordt bewaard (wie en wanneer) en het verlaat het tabblad. Later opnieuw tonen brengt alles terug.

### [[action:fieldops::resource.complexes.actions.show]] {#action-complex-showInLightAtlas_bulk}

Selecteer complexen in de lijst en toon ze opnieuw in LightAtlas, ongewijzigd.

### [[action:filament-actions::restore.single.label]] {#action-complex-restore}

Haalt een verwijderd complex terug.

### [[action:filament-actions::restore.multiple.label]] {#action-complex-restore_bulk}

Haalt de geselecteerde verwijderde complexen terug.

### [[action:fieldops::resource.terrains.actions.create]] {#action-complex-terrains-createTerrain}

In het tabblad terreinen: opent een nieuw terrein met dit complex al ingevuld.

### [[action:filament-actions::edit.single.label]] {#action-complex-terrains-edit}

In het tabblad terreinen: wijzig de naam, het type en de positie van een terrein zonder het complex te verlaten.

### [[action:fieldops::resource.terrains.actions.archive]] {#action-complex-terrains-archive}

In het tabblad terreinen: archiveert een actief terrein zonder het te verwijderen of de geschiedenis te verliezen. Gearchiveerde terreinen zijn standaard verborgen totdat je het filter [[label:fieldops::resource.terrains.filters.archived]] aanpast.

### [[action:fieldops::resource.terrains.actions.restore_archive]] {#action-complex-terrains-restoreArchive}

In het tabblad terreinen: zet een gearchiveerd terrein weer op actief.

### [[action:filament-actions::delete.single.label]] {#action-complex-terrains-delete}

In het tabblad terreinen: verplaatst het terrein na je bevestiging naar de prullenbak.

### [[action:fieldops::resource.electrical_boards.actions.create]] {#action-complex-electrical-boards-createElectricalBoard}

In het tabblad elektrische kasten: maakt een nieuwe elektrische kast aan, gekoppeld aan dit complex.

### [[action:fieldops::resource.electrical_boards.actions.attach]] {#action-complex-electrical-boards-attach}

In het tabblad elektrische kasten: koppelt een bestaande kast aan dit complex. Zoek ze op de beschrijving van de locatie.

### [[action:filament-actions::detach.single.label]] {#action-complex-electrical-boards-detach}

In het tabblad elektrische kasten: verwijdert de koppeling. De kast zelf blijft bestaan.

## Terreinen {#terrains}

Een terrein hoort bij één complex. De pagina heeft een kaart en de tabbladen [[label:fieldops::resource.structures.navigation]] en [[label:fieldops::resource.electrical_boards.navigation]]. Terreinen die niet langer in gebruik zijn, kun je archiveren (met behoud van contourversies, gekoppelde masten en geschiedenis) in plaats van verwijderen; de lijst toont standaard alleen actieve terreinen en biedt het filter [[label:fieldops::resource.terrains.filters.archived]]. Een gearchiveerd terrein neemt geen nieuwe meldingen of werkorders meer aan: ze worden geweigerd, terwijl de bestaande ongewijzigd blijven. Zijn [onderhoudsplannen](#maintenance-plans) maken niets aan tot je het herstelt. Daarna maakt een plan dat een of meer cycli miste één werkorder met de datum van vandaag aan; een plan dat er geen miste, maakt zijn werkorder vooraf aan, met de toekomstige bezoekdatum.

### [[action:filament-actions::create.single.label?label=fieldops::resource.terrains.model_label]] {#action-terrain-create}

Vul de [[label:fieldops::resource.terrains.fields.name]] en het [[label:fieldops::resource.terrains.fields.complex]] in (al ingevuld als je vanuit een complex start), en eventueel het [[label:fieldops::resource.terrains.fields.terrain_type]], de positie op de kaart en media.

### [[action:filament-actions::view.single.label]] {#action-terrain-view}

Opent het terrein met de kaart en de tabbladen.

### [[action:filament-actions::edit.single.label]] {#action-terrain-edit}

Wijzig de gegevens van het terrein.

### [[action:fieldops::resource.terrains.actions.archive]] {#action-terrain-archive}

Archiveert een actief terrein na je bevestiging. Het verdwijnt uit de standaardlijsten, de terreintelling van het complex en het klantenportaal, terwijl masten, rekken en contourgeschiedenis bewaard blijven.

### [[action:fieldops::resource.terrains.actions.restore_archive]] {#action-terrain-restoreArchive}

Zet een gearchiveerd terrein na je bevestiging weer op actief. Een onderhoudsplan erop dat aan de beurt kwam terwijl het gearchiveerd was, maakt de eerstvolgende keer dat de plannen draaien één werkorder aan, die dan al over tijd is.

### [[action:filament-actions::delete.single.label]] {#action-terrain-delete}

Op de bewerkpagina: verplaatst het terrein na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-terrain-delete_bulk}

Verplaatst de geselecteerde terreinen naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-terrain-restore}

Haalt een verwijderd terrein terug.

### [[action:filament-actions::restore.multiple.label]] {#action-terrain-restore_bulk}

Haalt de geselecteerde verwijderde terreinen terug.

### [[action:fieldops::resource.structures.actions.create]] {#action-terrain-structures-createStructure}

In het tabblad masten: opent een nieuwe mast op dit terrein.

### [[action:filament-actions::detach.single.label]] {#action-terrain-structures-detach}

In het tabblad masten: verwijdert de koppeling tussen de mast en dit terrein. De mast zelf blijft bestaan, ook als dit zijn enige terrein was.

### [[action:fieldops::resource.electrical_boards.actions.create]] {#action-terrain-electrical-boards-createElectricalBoard}

In het tabblad elektrische kasten: maakt een nieuwe elektrische kast aan, gekoppeld aan dit terrein.

### [[action:fieldops::resource.electrical_boards.actions.attach]] {#action-terrain-electrical-boards-attach}

In het tabblad elektrische kasten: koppelt een bestaande kast aan dit terrein.

### [[action:filament-actions::detach.single.label]] {#action-terrain-electrical-boards-detach}

In het tabblad elektrische kasten: verwijdert de koppeling. De kast zelf blijft bestaan.

## Masten {#structures}

Een mast hoort bij één complex, krijgt automatisch een niet-bewerkbare [[label:fieldops::resource.structures.fields.code]] (`P1`, `P2`, `P3`…) die nooit opnieuw wordt gebruikt, en kan aan nul, één of meer terreinen van dat complex gekoppeld zijn; koppel je nog een terrein, dan worden alleen terreinen van dat complex aangeboden. De [[label:fieldops::resource.structures.fields.height]] wordt in meter ingevoerd en getoond (3–80 m). De pagina heeft de tabbladen [[label:fieldops::resource.terrains.navigation]], [[label:fieldops::resource.luminaire_frames.navigation]] en [[label:fieldops::resource.electrical_boards.navigation]].

### [[action:filament-actions::create.single.label?label=fieldops::resource.structures.model_label]] {#action-structure-create}

Kies het [[label:fieldops::resource.structures.fields.structure_type]] en de terreinen (al ingevuld als je vanuit een terrein start), daarna de hoogte, de toegangs- en beveiligingsgegevens, de positie op de kaart en media. Staat er een andere mast van hetzelfde complex binnen 10 meter van de gekozen positie (de standaardafstand), dan krijg je eerst een waarschuwing: open de bestaande mast, koppel je terreinen eraan, of maak de nieuwe toch aan.

### [[action:filament-actions::view.single.label]] {#action-structure-view}

Opent de mast met de kaart en de tabbladen.

### [[action:filament-actions::edit.single.label]] {#action-structure-edit}

Wijzig de gegevens van de mast.

### [[action:filament-actions::delete.single.label]] {#action-structure-delete}

Op de bewerkpagina: verplaatst de mast na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-structure-delete_bulk}

Verplaatst de geselecteerde masten naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-structure-restore}

Haalt een verwijderde mast terug.

### [[action:filament-actions::restore.multiple.label]] {#action-structure-restore_bulk}

Haalt de geselecteerde verwijderde masten terug.

### [[action:fieldops::resource.terrains.actions.attach]] {#action-structure-attachTerrain}

Bovenaan de pagina van de mast: koppelt nog een terrein van hetzelfde complex aan de mast.

### [[action:fieldops::resource.terrains.actions.attach]] {#action-structure-terrains-attach}

Hetzelfde, vanuit het tabblad terreinen. In dat tabblad kun je een terrein ook ontkoppelen, maar niet het laatste terrein van de mast.

### [[action:fieldops::resource.luminaire_frames.actions.create]] {#action-structure-luminaire-frames-createLuminaireFrame}

In het tabblad rekken: opent een nieuw rek op deze mast. Een mast kan zoveel rekken bevatten als nodig, geordend op [[label:fieldops::resource.luminaire_frames.fields.sort_order]].

### [[action:filament-actions::attach.single.label]] {#action-structure-luminaire-frames-attach}

In het tabblad rekken: koppelt een bestaand rek aan deze mast, zonder maximum per mast.

### [[action:filament-actions::detach.single.label]] {#action-structure-luminaire-frames-detach}

In het tabblad rekken: verwijdert de koppeling. Het rek zelf blijft bestaan.

### [[action:fieldops::resource.electrical_boards.actions.create]] {#action-structure-electrical-boards-createElectricalBoard}

In het tabblad elektrische kasten: maakt een nieuwe elektrische kast aan, gekoppeld aan deze mast.

### [[action:fieldops::resource.electrical_boards.actions.attach]] {#action-structure-electrical-boards-attach}

In het tabblad elektrische kasten: koppelt een bestaande kast aan deze mast.

### [[action:filament-actions::detach.single.label]] {#action-structure-electrical-boards-detach}

In het tabblad elektrische kasten: verwijdert de koppeling. De kast zelf blijft bestaan.

## Rekken {#luminaire-frames}

Een rek is de drager die de armaturen op een mast vasthoudt. De pagina toont het rek met de armaturen op hun posities en het tabblad [[label:fieldops::resource.luminaires.navigation]].

### [[action:filament-actions::create.single.label?label=fieldops::resource.luminaire_frames.model_label]] {#action-luminaire-frame-create}

Kies het [[label:fieldops::resource.luminaire_frames.fields.frame_type]] in de galerij, daarna het complex en de [[label:fieldops::resource.luminaire_frames.fields.structures]] (al ingevuld als je vanuit een mast start). Kies optioneel het [[label:fieldops::resource.luminaire_frames.fields.default_terrain]] (moet gekoppeld zijn aan minstens één mast van het rek) en de [[label:fieldops::resource.luminaire_frames.fields.sort_order]].

### [[action:filament-actions::view.single.label]] {#action-luminaire-frame-view}

Opent het rek met de armaturen.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-frame-edit}

Wijzig de gegevens van het rek, waaronder het [[label:fieldops::resource.luminaire_frames.fields.default_terrain]] en de [[label:fieldops::resource.luminaire_frames.fields.sort_order]]. Als je een mast loskoppelt die het gekozen terrein leverde, wordt het ongeldige terrein automatisch gewist.

### [[action:filament-actions::delete.single.label]] {#action-luminaire-frame-delete}

Op de bewerkpagina: verplaatst het rek na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-luminaire-frame-delete_bulk}

Verplaatst de geselecteerde rekken naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-luminaire-frame-restore}

Haalt een verwijderd rek terug.

### [[action:filament-actions::restore.multiple.label]] {#action-luminaire-frame-restore_bulk}

Haalt de geselecteerde verwijderde rekken terug.

### [[action:filament-actions::create.single.label?label=fieldops::resource.luminaires.model_label]] {#action-luminaire-frame-luminaires-create}

In het tabblad armaturen: voegt een armatuur toe aan dit rek. Kies het [[label:fieldops::resource.luminaires.fields.luminaire_type]] en een vrije [[label:fieldops::resource.luminaires.fields.frame_position]]; de subgroep volgt uit het type, en een serienummer wordt voor je aangemaakt als je het leeg laat.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-frame-luminaires-edit}

In het tabblad armaturen: wijzig de gegevens van een armatuur. Maak het serienummer leeg om een nieuw te krijgen.

### [[action:fieldops::resource.luminaires.actions.remove]] {#action-luminaire-frame-luminaires-removeLuminaire}

In het tabblad armaturen: hetzelfde als [een armatuur uit dienst nemen](#action-luminaire-removeLuminaire) vanaf de eigen pagina.

## Armaturen {#luminaires}

Een armatuur zit altijd op een positie van een rek, en op één positie zit één actueel armatuur. De pagina toont de gegevens, de foto's en de onderhoudsgeschiedenis.

### [[action:filament-actions::create.single.label?label=fieldops::resource.luminaires.model_label]] {#action-luminaire-create}

Kies het [[label:fieldops::resource.luminaires.fields.luminaire_type]] in de galerij, daarna het complex, het terrein, de mast en het rek, en de positie. Stel optioneel een [[label:fieldops::resource.luminaires.fields.terrain_override]] in als deze positie een ander terrein van de mast verlicht dan het [[label:fieldops::resource.luminaire_frames.fields.default_terrain]] van het rek (opgeslagen op de positie zodat het behouden blijft bij vervanging).

### [[action:filament-actions::view.single.label]] {#action-luminaire-view}

Opent het armatuur.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-edit}

Wijzig de gegevens van het armatuur, waaronder de [[label:fieldops::resource.luminaires.fields.terrain_override]]. Op deze pagina kun je het type en de subgroep niet wijzigen: voor een ander type [vervang](#action-luminaire-replaceLuminaire) je het armatuur.

### [[action:filament-actions::restore.single.label]] {#action-luminaire-restore}

Haalt een verwijderd armatuur terug.

### [[action:filament-actions::restore.multiple.label]] {#action-luminaire-restore_bulk}

Haalt de geselecteerde verwijderde armaturen terug.

### [[action:fieldops::resource.luminaires.actions.open_in_frame]] {#action-luminaire-openFrame}

Opent het rek van het armatuur, met dit armatuur gemarkeerd.

### [[action:fieldops::resource.luminaires.actions.schedule_maintenance]] {#action-luminaire-scheduleMaintenance}

Voor een actueel armatuur: opent een nieuwe [werkorder](#work-orders) ervoor. De klant wordt niet vanzelf op de hoogte gebracht; zodra de werkorder een datum in de toekomst heeft, kun je zelf de [bezoekmelding](#visit-notice) versturen.

### [[action:fieldops::resource.luminaires.actions.replace]] {#action-luminaire-replaceLuminaire}

Voor een actueel armatuur. Vul het nieuwe type en het (unieke) serienummer in, de onderhoudsdatum en de reden; de technieker, oorzaak, oplossing en notities zijn optioneel. In één stap wordt het oude armatuur uit dienst genomen, neemt het nieuwe dezelfde positie in, en koppelt een vervangingsregistratie beide in de onderhoudsgeschiedenis. Je komt op het nieuwe armatuur. Heeft iemand intussen die positie gewijzigd, dan wordt niets bewaard en vragen we je het opnieuw te proberen.

### [[action:fieldops::resource.luminaires.actions.remove]] {#action-luminaire-removeLuminaire}

Voor een actueel armatuur. Vul de onderhoudsdatum en de reden in (oorzaak en notities zijn optioneel). Het armatuur wordt uit dienst genomen, er komt een registratie in de onderhoudsgeschiedenis, en de positie op het rek blijft leeg. Je komt op het rek.

## Elektrische kasten {#electrical-boards}

Een elektrische kast maak je aan en koppel je vanuit het tabblad elektrische kasten van een complex, een terrein of een mast; één kast kan aan meerdere ervan gekoppeld zijn. De pagina toont waar de kast gebruikt wordt en de onderhoudsgeschiedenis.

### [[action:filament-actions::view.single.label]] {#action-electrical-board-view}

Opent de kast met de plaatsen waar ze gebruikt wordt.

### [[action:filament-actions::edit.single.label]] {#action-electrical-board-edit}

Wijzig de gegevens van de kast.

### [[action:filament-actions::delete.single.label]] {#action-electrical-board-delete}

Op de bewerkpagina: verplaatst de kast na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-electrical-board-delete_bulk}

Verplaatst de geselecteerde kasten naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-electrical-board-restore}

Haalt een verwijderde kast terug.

### [[action:filament-actions::restore.multiple.label]] {#action-electrical-board-restore_bulk}

Haalt de geselecteerde verwijderde kasten terug.

### [[action:fieldops::resource.electrical_boards.actions.schedule_maintenance]] {#action-electrical-board-scheduleMaintenance}

Opent een nieuwe [werkorder](#work-orders) voor deze kast. De klant wordt niet vanzelf op de hoogte gebracht; zodra de werkorder een datum in de toekomst heeft, kun je zelf de [bezoekmelding](#visit-notice) versturen.

## Meldingen {#service-requests}

Klanten melden een probleem met een armatuur, een elektrische kast, een mast of een terrein via het klantenportaal. Een gearchiveerd terrein kan niet worden gemeld. Het portaal is nog niet in gebruik; meldingen verschijnen hier pas zodra het live is. Elke melding krijgt de status [[label:fieldops::resource.maintenance_requests.status.received]], en alle actieve beheerders en superbeheerders krijgen een bericht per e-mail en in het paneel.

Je vindt ze onder [[nav:navigation.groups.field_operations > fieldops::resource.maintenance_requests.navigation_label]], de nieuwste eerst. De cijfers boven de lijst gaan over de laatste 30 dagen: ontvangen meldingen, de gemiddelde tijd tot een eerste reactie, tot een toegewezen werkorder, tot de oplossing en tot de bevestiging door de klant, en het aandeel heropende meldingen. [[label:fieldops::resource.maintenance_requests.widget.open_alerts]] telt alle openstaande waarschuwingen, hoe oud ze ook zijn.

De pagina van een melding toont de [[label:fieldops::resource.maintenance_requests.sections.context]] (klant, installatie, categorie, impact en beschrijving), het [[label:fieldops::resource.maintenance_requests.sections.public_conversation]] dat de klant ziet, jullie [[label:fieldops::resource.maintenance_requests.sections.internal_notes]] en de [[label:fieldops::resource.maintenance_requests.sections.attachments]].

De klant volgt de melding op in het portaal: hij kan berichten en bijlagen toevoegen, een melding met status [[label:fieldops::resource.maintenance_requests.status.resolved]] bevestigen (ze wordt dan [[label:fieldops::resource.maintenance_requests.status.closed]]) of ze heropenen (ze wordt dan [[label:fieldops::resource.maintenance_requests.status.reopened]] en verliest de koppeling met de oude werkorder).

### [[action:filament-actions::view.single.label]] {#action-fo-maintenance-request-view}

Opent de melding met het gesprek en de knoppen hieronder.

### [[action:fieldops::resource.maintenance_requests.actions.respond]] {#action-fo-maintenance-request-respond}

Antwoord de klant, laat een notitie na voor collega's of wijzig de status. De eerste keer dat je dit gebruikt (of de melding omzet), telt de melding als bevestigd door de backoffice; dat meet het cijfer van de eerste reactie.

- Een [[label:fieldops::resource.maintenance_requests.form.public_response]] komt in het publieke gesprek, en de klant krijgt een bericht.
- Een [[label:fieldops::resource.maintenance_requests.form.internal_note]] blijft in het paneel; niemand krijgt een bericht.
- Met de hand kun je een melding alleen van [[label:fieldops::resource.maintenance_requests.status.received]] naar [[label:fieldops::resource.maintenance_requests.status.in_review]], [[label:fieldops::resource.maintenance_requests.status.rejected]] of [[label:fieldops::resource.maintenance_requests.status.duplicate]] zetten, en van [[label:fieldops::resource.maintenance_requests.status.in_review]] of [[label:fieldops::resource.maintenance_requests.status.reopened]] naar [[label:fieldops::resource.maintenance_requests.status.rejected]] of [[label:fieldops::resource.maintenance_requests.status.duplicate]]. De andere statussen volgen de werkorder; elke andere wijziging wordt geweigerd.

### [[action:fieldops::resource.maintenance_requests.actions.convert]] {#action-fo-maintenance-request-convert}

Maakt na je bevestiging van de melding een werkorder op dezelfde installatie. Dat kan voor meldingen met status [[label:fieldops::resource.maintenance_requests.status.received]], [[label:fieldops::resource.maintenance_requests.status.in_review]] of [[label:fieldops::resource.maintenance_requests.status.reopened]]; voor andere statussen wordt het geweigerd.

De werkorder is een noodinterventie met hoge prioriteit als de klant een noodgeval meldde, anders correctief met gemiddelde prioriteit, en neemt de beschrijving van de klant over. De melding wordt [[label:fieldops::resource.maintenance_requests.status.planned]] en een systeembericht in het publieke gesprek laat de klant weten dat er een werkorder is. Je komt op de bewerkpagina van de werkorder om [een technieker en de datums toe te wijzen](#action-fo-maintenance-work-order-edit). De omzetting wordt geweigerd als het terrein van de melding intussen is gearchiveerd. De klant wordt niet vanzelf op de hoogte gebracht van het bezoek: heeft de werkorder een datum in de toekomst, dan kun je [de klant informeren](#action-fo-maintenance-work-order-notifyClient).

### [[action:fieldops::resource.maintenance_requests.actions.open_work_order]] {#action-fo-maintenance-request-openWorkOrder}

Zichtbaar zodra de melding een werkorder heeft: opent die werkorder.

### [[action:fieldops::resource.maintenance_requests.actions.cancel]] {#action-fo-maintenance-request-cancel}

Voor meldingen met status [[label:fieldops::resource.maintenance_requests.status.received]], [[label:fieldops::resource.maintenance_requests.status.in_review]] of [[label:fieldops::resource.maintenance_requests.status.reopened]]. Een [[label:fieldops::resource.maintenance_requests.form.cancellation_reason]] is verplicht: die komt in het publieke gesprek en de klant krijgt een bericht. De melding wordt [[label:fieldops::resource.maintenance_requests.status.cancelled]].

## Werkorders {#work-orders}

Een werkorder is een opdracht op één armatuur, elektrische kast, mast of terrein. Je vindt ze onder [[nav:navigation.groups.field_operations > fieldops::resource.work_orders.navigation]]. De lijst heeft geen knop om er een aan te maken: een werkorder start vanuit een melding ([[action:fieldops::resource.maintenance_requests.actions.convert]]) of vanuit de installatie ([onderhoud plannen op een armatuur](#action-luminaire-scheduleMaintenance) of [op een elektrische kast](#action-electrical-board-scheduleMaintenance)). Bij het aanmaken kun je de werkorder laten terugkeren; dan ontstaat er een [onderhoudsplan](#maintenance-plans). Werkorders op een mast of op een heel terrein maak je aan in de veldapp, niet in dit paneel; ze staan in deze lijst zoals de andere.

Een werkorder doorloopt deze statussen: [[label:fieldops::resource.work_orders.status.planned]] → [[label:fieldops::resource.work_orders.status.assigned]] → [[label:fieldops::resource.work_orders.status.in_progress]] → [[label:fieldops::resource.work_orders.status.awaiting_validation]] → [[label:fieldops::resource.work_orders.status.completed]], of [[label:fieldops::resource.work_orders.status.cancelled]]. De technieker start en dient ze in via [Mijn werkorders](#my-work-orders); de backoffice controleert het resultaat en sluit ze af. Komt de werkorder uit een klantmelding, dan volgt de melding mee: ze wordt [[label:fieldops::resource.maintenance_requests.status.in_progress]] zodra de technieker start.

### [[action:filament-actions::view.single.label]] {#action-fo-maintenance-work-order-view}

Opent de werkorder: de context, de planning, het verslag van de technieker en de tijdlijn van elke stap.

### [[action:filament-actions::edit.single.label]] {#action-fo-maintenance-work-order-edit}

Beschikbaar zolang de werkorder [[label:fieldops::resource.work_orders.status.planned]], [[label:fieldops::resource.work_orders.status.assigned]] of [[label:fieldops::resource.work_orders.status.awaiting_validation]] is.

- Zolang ze gepland of toegewezen is, bewerk je de planning: type, prioriteit, [[label:fieldops::resource.work_orders.fields.assignee]], [[label:fieldops::resource.work_orders.fields.scheduled_for]], [[label:fieldops::resource.work_orders.fields.due_at]], het probleem en de [[label:fieldops::resource.work_orders.fields.instructions]]. Met een technieker wordt ze [[label:fieldops::resource.work_orders.status.assigned]], zonder [[label:fieldops::resource.work_orders.status.planned]]. Wijs je een technieker toe of wissel je van technieker, dan krijgt de nieuwe technieker een bericht, en de vorige ook. De datum wijzigen brengt de klant niet op de hoogte; verstuur zelf een [bezoekmelding](#visit-notice) wanneer je dat wilt.
- Zolang ze op validatie wacht, ligt de planning vast en kun je het verslag van de technieker corrigeren (oorzaak, toegepaste oplossing, notities en taken) voor je ze afsluit.

### [[action:fieldops::resource.work_orders.actions.open_equipment]] {#action-fo-maintenance-work-order-openEquipment}

Opent het armatuur, de elektrische kast, de mast of het terrein van de werkorder.

### [[action:fieldops::resource.work_orders.actions.view_record]] {#action-fo-maintenance-work-order-viewMaintenanceRecord}

Zichtbaar zodra de werkorder is afgesloten: opent de [onderhoudsregistratie](#maintenance-records) die ze opleverde.

### [[action:fieldops::resource.work_orders.actions.notify_client]] {#action-fo-maintenance-work-order-notifyClient}

Stuurt de contactpersonen van de klant een [bezoekmelding](#visit-notice) met de datum van het bezoek. Je kunt er een eigen [[label:fieldops::resource.work_orders.fields.notice_message]] aan toevoegen. Beheerders gebruiken dit in dit paneel; projectmanagers van de klant gebruiken het in de veldapp. De actie is alleen zichtbaar zolang de werkorder [[label:fieldops::resource.work_orders.status.planned]], [[label:fieldops::resource.work_orders.status.assigned]] of [[label:fieldops::resource.work_orders.status.in_progress]] is en de datum in de toekomst ligt. Daarna verschijnt een bericht: hoeveel contactpersonen op de hoogte zijn gebracht, of waarom niemand kon worden bereikt.

### [[action:fieldops::resource.work_orders.actions.validate]] {#action-fo-maintenance-work-order-validateAndClose}

Voor een werkorder met status [[label:fieldops::resource.work_orders.status.awaiting_validation]]. Na je bevestiging wordt ze [[label:fieldops::resource.work_orders.status.completed]] en komt er een onderhoudsregistratie in de geschiedenis van de installatie. Wie de werkorder toewees, krijgt een bericht. Een gekoppelde klantmelding wordt [[label:fieldops::resource.maintenance_requests.status.resolved]]: de oplossing (of, zonder oplossing, de afrondingsnotities) wordt de klant als antwoord getoond, en de klant krijgt een bericht.

### [[action:fieldops::resource.work_orders.actions.return_for_correction]] {#action-fo-maintenance-work-order-returnForCorrection}

Voor een werkorder met status [[label:fieldops::resource.work_orders.status.awaiting_validation]] die nog niet in orde is. Geef een [[label:fieldops::resource.work_orders.fields.return_reason]]; de werkorder gaat terug naar [[label:fieldops::resource.work_orders.status.in_progress]] en de technieker krijgt een bericht met je reden.

### [[action:fieldops::resource.work_orders.actions.override]] {#action-fo-maintenance-work-order-overrideAndClose}

Alleen voor uitzonderingen: sluit een werkorder met status [[label:fieldops::resource.work_orders.status.planned]], [[label:fieldops::resource.work_orders.status.assigned]] of [[label:fieldops::resource.work_orders.status.in_progress]] af zonder op de technieker te wachten. Een [[label:fieldops::resource.work_orders.fields.override_reason]] is verplicht en blijft bewaard in de onderhoudsregistratie. Al de rest gebeurt zoals bij [[action:fieldops::resource.work_orders.actions.validate]], ook het oplossen van een gekoppelde melding.

### [[action:fieldops::resource.work_orders.actions.cancel]] {#action-fo-maintenance-work-order-cancel}

Voor elke werkorder die niet voltooid of al geannuleerd is. Het dialoogvenster vraagt twee teksten. De [[label:fieldops::resource.work_orders.fields.cancellation_reason]] is verplicht en alleen het kantoor ziet ze: ze blijft bij de werkorder en in de interne notities van de melding staan, en wie de werkorder toewees, krijgt een bericht. Het [[label:fieldops::resource.work_orders.fields.cancellation_client_message]] is optioneel en verschijnt alleen als de werkorder uit een klantmelding komt: de melding wordt [[label:fieldops::resource.maintenance_requests.status.rejected]], dit bericht is het antwoord dat de klant ziet en de klant krijgt het als bericht. Laat je het leeg, dan krijgt de klant een neutrale tekst in de eigen taal (de taal in het profiel: Nederlands, Engels, Frans of Duits; Engels voor elke andere), nooit de interne reden.

## Werkorders in de veldapp {#project-manager-field-app}

De veldapp (LightAtlas) werkt via de API met dezelfde werkorders als dit paneel. Wat iemand ziet, hangt af van de rol:

- Beheerders en superbeheerders zien alle werkorders.
- Projectmanagers zien de werkorders van de aan hen toegewezen klanten, of van alle klanten als ze toegang tot alle klanten hebben, plus de werkorders die aan hen zijn toegewezen. Een werkorder van een andere klant wordt niet getoond en de pagina ervan wordt geweigerd. Dezelfde regel geldt voor de lijsten, de rapporten en de CSV-export.
- Techniekers en elke andere rol (viewer, financieel manager, HR-manager) zien alleen de werkorders die aan hen zijn toegewezen.
- Klanten zien nooit werkorders.

Voor de werkorders van hun klanten kan een projectmanager:

- een melding aannemen, waardoor er een werkorder van wordt gemaakt, en ze beantwoorden;
- een werkorder aanmaken op een armatuur, een elektrische kast, een mast of een terrein van die klanten;
- een werkorder plannen die [[label:fieldops::resource.work_orders.status.planned]] of [[label:fieldops::resource.work_orders.status.assigned]] is: de technieker, de datum, de vervaldatum, de prioriteit, het type en de teksten wijzigen. Wat hij weglaat, blijft zoals het is, en een lege technieker doorsturen verwijdert de technieker. Alleen werknemers die actief zijn en een actieve gebruiker hebben, kunnen worden gekozen;
- werk dat [[label:fieldops::resource.work_orders.status.awaiting_validation]] is, terugsturen voor correctie, zoals met [[action:fieldops::resource.work_orders.actions.return_for_correction]], en het valideren of afsluiten;
- de klant op de hoogte brengen van het bezoek met [[action:fieldops::resource.work_orders.actions.notify_client]], zie de [bezoekmelding](#visit-notice).

Een projectmanager die alleen is toegewezen aan de werkorder van een andere klant, kan die zien en uitvoeren, maar niet plannen of terugsturen. Datums zijn Brusselse tijd.

## Bezoekmelding voor de klant {#visit-notice}

Het systeem brengt de klant nooit zelf op de hoogte van een bezoek: niet wanneer een werkorder wordt aangemaakt, uit een melding wordt omgezet of door een plan wordt gegenereerd, en ook niet wanneer de datum verandert. Een beheerder of een projectmanager verstuurt de melding met de hand, met [[action:fieldops::resource.work_orders.actions.notify_client]] op de werkorder, in dit paneel (beheerders) of in de veldapp (beheerders en projectmanagers van de klant), en kan er een eigen bericht aan toevoegen, tot 1000 tekens.

- Wie wordt ingelicht: de contactpersonen van de klant. Een contactpersoon is een gebruiker die aan de klant is gekoppeld met toegang om hem te bekijken, actief is en de rol klant heeft; aan de klant toegewezen techniekers zijn geen contactpersonen. Ze krijgen een melding en een e-mail, in hun eigen taal, volgens hun meldingsvoorkeuren. Een klant zonder actieve contactpersoon kan niet worden ingelicht en er wordt niets verstuurd.
- Wat de melding toont: de locatie, de installatie, de datum en jouw bericht, als je er een schreef. Ze toont nooit de technieker, de instructies of de probleembeschrijving.
- De eerste melding kondigt het bezoek aan als gepland. Is de datum sinds de laatste melding veranderd, dan zegt de volgende dat het bezoek is verplaatst en toont ze de vorige en de nieuwe datum. Verstuur je ze opnieuw voor dezelfde datum, dan wordt de melding van gepland herhaald, als herinnering.
- Alleen een werkorder die gepland, toegewezen of lopend is en een datum in de toekomst heeft, kan worden aangekondigd. Een bezoek waarvan de datum al voorbij is, en een werkorder die op validatie wacht, voltooid of geannuleerd is, niet.
- Elke melding blijft bewaard in de tijdlijn van de werkorder (wie ze verstuurde en wanneer), en de veldapp toont de laatste melding op de werkorder.

## Onderhoudsregistraties {#maintenance-records}

Een onderhoudsregistratie is de blijvende geschiedenis van wat er aan een installatie gebeurde: een werkorder afsluiten, een armatuur vervangen of verwijderen voegt er telkens een toe. Registraties kun je niet met de hand aanmaken, wijzigen of verwijderen. Ze staan niet in het menu; je bereikt ze vanuit een werkorder, een armatuur of een elektrische kast.

### [[action:filament-actions::view.single.label]] {#action-fo-maintenance-record-view}

Opent de registratie: het probleem, de oorzaak, de oplossing, de notities en, bij een vervanging, het oude en het nieuwe armatuur.

### [[action:fieldops::resource.luminaires.actions.back_to_luminaire]] {#action-fo-maintenance-record-openLuminaire}

Op een registratie van een armatuur: opent dat armatuur.

### [[action:fieldops::resource.luminaires.actions.back_to_luminaire]] {#action-fo-maintenance-record-backToLuminaire}

Heb je de lijst met registraties vanuit een armatuur geopend, dan brengt deze knop je ernaar terug.

## Onderhoudsplannen {#maintenance-plans}

Een onderhoudsplan herhaalt een werkorder volgens een schema. Een plan ontstaat wanneer je bij het aanmaken van een werkorder een herhaling kiest. Je vindt ze onder [[nav:navigation.groups.field_operations > fieldops::resource.maintenance_plans.navigation]]; er is geen knop om er een aan te maken. Komt een plan aan de beurt, dan wordt de volgende werkorder tot 14 dagen voor het bezoek voor je aangemaakt (instelbaar, en nooit meer dan één cyclus vooruit: bij een wekelijks plan hoogstens 7 dagen ervoor), zodat je hem kunt plannen en de klant vooraf kunt verwittigen. Heeft een plan meerdere cycli gemist, dan krijg je één werkorder met de datum van vandaag en gaat het plan verder met de volgende cyclus. Een plan op een gearchiveerd terrein wordt overgeslagen tot het terrein is hersteld.

### [[action:filament-actions::edit.single.label]] {#action-fo-maintenance-plan-edit}

Wijzig de technieker, de [[label:fieldops::resource.maintenance_plans.fields.next_due_at]], hoe vaak het plan terugkeert en de instructies, of zet het plan uit met [[label:fieldops::resource.maintenance_plans.fields.active]].

## Mijn werkorders {#my-work-orders}

[[nav:navigation.groups.field_operations > fieldops::resource.work_orders.my_work_orders.navigation]] is het scherm van de technieker; alleen gebruikers met de rol technieker zien het. Het toont je eigen werkorders die gepland, toegewezen of bezig zijn, gesorteerd op vervaldatum.

### [[action:fieldops::resource.work_orders.my_work_orders.start]] {#action-my-work-orders-start}

Voor een geplande of toegewezen werkorder, na je bevestiging: ze wordt [[label:fieldops::resource.work_orders.status.in_progress]], en een gekoppelde klantmelding ook. Je kunt alleen je eigen werkorders starten.

### [[action:fieldops::resource.work_orders.my_work_orders.complete]] {#action-my-work-orders-complete}

Voor een werkorder die bezig is. Drie stappen:

1. **[[label:fieldops::resource.work_orders.sections.tasks_performed]]** — vink aan wat je deed; de lijst hangt af van het type: armatuur of elektrische kast.
2. **[[label:fieldops::resource.work_orders.sections.review]]** — de oorzaak, de toegepaste oplossing (verplicht), notities en wanneer je klaar was (niet vóór je start).
3. **[[label:fieldops::resource.work_orders.my_work_orders.photos_step]]** — ze komen bij de foto's van de installatie, niet bij de werkorder.

De werkorder wordt [[label:fieldops::resource.work_orders.status.awaiting_validation]] en wie ze toewees, krijgt een bericht, zodat de backoffice ze kan [valideren](#action-fo-maintenance-work-order-validateAndClose) of [terugsturen](#action-fo-maintenance-work-order-returnForCorrection).

## Catalogi {#catalogs}

De catalogi zijn de lijsten waaruit de rest van LightAtlas kiest: de typen terrein, mast, rek en armatuur, de onderhoudstypen, en de toegangs-, beveiligings- en elektrische kasttypen. Alleen een superbeheerder ziet ze; ze zitten achter één item, [[nav:navigation.groups.field_operations > fieldops::resource.catalogs.navigation]]; open het om de catalogi eronder te zien.

Ze werken allemaal op dezelfde manier: voeg een item toe met de knop bovenaan de lijst, wijzig het met de bewerkknop op de rij, en verwijder het vanaf de bewerkpagina of door rijen te selecteren. Verwijderen verplaatst de meeste items naar de prullenbak, waar ze zichtbaar blijven in de lijst en je ze kunt herstellen. Armatuurtypen en armatuursubgroepen zijn de uitzondering: die worden definitief verwijderd, en alleen als niets ze nog gebruikt.

## [[label:fieldops::resource.catalogs.terrain_types]] {#catalog-terrain-types}

De soorten terrein (voetbal, tennis, …). Elk heeft een [[label:fieldops::resource.catalogs.fields.type]], een [[label:fieldops::resource.catalogs.fields.pin_color]], de marker die ervoor op de kaarten verschijnt, en optioneel [[label:fieldops::resource.catalogs.fields.default_length_m]] en [[label:fieldops::resource.catalogs.fields.default_width_m]] als standaardafmetingen voor rechthoekige sportvelden.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.terrain_types]] {#action-terrain-type-create}

Voegt een nieuw item toe.

### [[action:filament-actions::edit.single.label]] {#action-terrain-type-edit}

Wijzig het item.

### [[action:filament-actions::delete.single.label]] {#action-terrain-type-delete}

Op de bewerkpagina: verplaatst het item na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-terrain-type-delete_bulk}

Verplaatst de geselecteerde items naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-terrain-type-restore}

Haalt een verwijderd item terug.

### [[action:filament-actions::restore.multiple.label]] {#action-terrain-type-restore_bulk}

Haalt de geselecteerde verwijderde items terug.

## [[label:fieldops::resource.catalogs.structure_types]] {#catalog-structure-types}

De soorten mast. Elk heeft een [[label:fieldops::resource.catalogs.fields.name]], een [[label:fieldops::resource.catalogs.fields.pin_color]] en de marker op de kaarten (conische mast, vakwerkmast, kantelmast of dakconstructie).

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.structure_types]] {#action-structure-type-create}

Voegt een nieuw item toe.

### [[action:filament-actions::edit.single.label]] {#action-structure-type-edit}

Wijzig het item.

### [[action:filament-actions::delete.single.label]] {#action-structure-type-delete}

Op de bewerkpagina: verplaatst het item na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-structure-type-delete_bulk}

Verplaatst de geselecteerde items naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-structure-type-restore}

Haalt een verwijderd item terug.

### [[action:filament-actions::restore.multiple.label]] {#action-structure-type-restore_bulk}

Haalt de geselecteerde verwijderde items terug.

## [[label:fieldops::resource.catalogs.maintenance_types]] {#catalog-maintenance-types}

De types die een werkorder kan hebben. Naast de [[label:fieldops::resource.catalogs.fields.name]] hebben de ingebouwde types een [[label:fieldops::resource.catalogs.fields.code]] (preventief, correctief, nood, vervanging); laat die leeg voor een eigen type.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.maintenance_types]] {#action-fo-maintenance-type-create}

Voegt een nieuw item toe.

### [[action:filament-actions::edit.single.label]] {#action-fo-maintenance-type-edit}

Wijzig het item.

### [[action:filament-actions::delete.single.label]] {#action-fo-maintenance-type-delete}

Op de bewerkpagina: verplaatst het item na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-fo-maintenance-type-delete_bulk}

Verplaatst de geselecteerde items naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-fo-maintenance-type-restore}

Haalt een verwijderd item terug.

### [[action:filament-actions::restore.multiple.label]] {#action-fo-maintenance-type-restore_bulk}

Haalt de geselecteerde verwijderde items terug.

## [[label:fieldops::resource.catalogs.frame_types]] {#catalog-frame-types}

De rekmodellen, elk met een [[label:fieldops::resource.catalogs.fields.name]] en een [[label:fieldops::resource.catalogs.fields.image]] die je oplaadt of tekent. De lijst toont hoeveel rekken elk model gebruiken.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.frame_types]] {#action-luminaire-frame-type-create}

Voegt een nieuw item toe.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-frame-type-edit}

Wijzig het item.

### [[action:filament-actions::delete.single.label]] {#action-luminaire-frame-type-delete}

Op de bewerkpagina: verplaatst het item na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-luminaire-frame-type-delete_bulk}

Verplaatst de geselecteerde items naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-luminaire-frame-type-restore}

Haalt een verwijderd item terug.

### [[action:filament-actions::restore.multiple.label]] {#action-luminaire-frame-type-restore_bulk}

Haalt de geselecteerde verwijderde items terug.

### [[action:fieldops::resource.catalogs.mark_verified]] {#action-luminaire-frame-type-markVerified}

Voor een item met [[label:fieldops::resource.catalogs.unverified]]: zie [AI-suggesties verifiëren](#ai-verification).

## [[label:fieldops::resource.catalogs.luminaire_subgroups]] {#catalog-luminaire-subgroups}

De groepen waartoe armatuurtypen horen, per [[label:fieldops::resource.catalogs.fields.group_name]] en [[label:fieldops::resource.catalogs.fields.brand]].

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.luminaire_subgroups]] {#action-luminaire-subgroup-create}

Voegt een nieuw item toe.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-subgroup-edit}

Wijzig het item.

### [[action:filament-actions::delete.single.label]] {#action-luminaire-subgroup-delete}

Op de bewerkpagina: verwijdert het item na je bevestiging definitief. Zolang armaturen of typen het nog gebruiken, weigert de databank dat en krijg je een foutmelding; controleer dus eerst dat niets het gebruikt.

### [[action:filament-actions::delete.multiple.label]] {#action-luminaire-subgroup-delete_bulk}

Verwijdert de geselecteerde items definitief; items die nog in gebruik zijn, worden overgeslagen en je krijgt te zien hoeveel.

### [[action:fieldops::resource.catalogs.mark_verified]] {#action-luminaire-subgroup-markVerified}

Voor een item met [[label:fieldops::resource.catalogs.unverified]]: zie [AI-suggesties verifiëren](#ai-verification).

## [[label:fieldops::resource.catalogs.luminaire_types]] {#catalog-luminaire-types}

De armatuurmodellen: [[label:fieldops::resource.catalogs.fields.name]], [[label:fieldops::resource.catalogs.fields.product_family]], [[label:fieldops::resource.catalogs.fields.model_reference]], [[label:fieldops::resource.catalogs.fields.subgroup]], een foto en het typische gebruik. De lijst toont hoeveel armaturen elk model gebruiken.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.luminaire_types]] {#action-luminaire-type-create}

Voegt een nieuw item toe.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-type-edit}

Wijzig het item.

### [[action:filament-actions::delete.single.label]] {#action-luminaire-type-delete}

Op de bewerkpagina: verwijdert het item na je bevestiging definitief. Zolang armaturen of typen het nog gebruiken, weigert de databank dat en krijg je een foutmelding; controleer dus eerst dat niets het gebruikt.

### [[action:filament-actions::delete.multiple.label]] {#action-luminaire-type-delete_bulk}

Verwijdert de geselecteerde items definitief; items die nog in gebruik zijn, worden overgeslagen en je krijgt te zien hoeveel.

### [[action:fieldops::resource.catalogs.mark_verified]] {#action-luminaire-type-markVerified}

Voor een item met [[label:fieldops::resource.catalogs.unverified]]: zie [AI-suggesties verifiëren](#ai-verification).

## [[label:fieldops::resource.catalogs.access_types]] {#catalog-access-types}

Hoe een mast bereikbaar is. Alleen een [[label:fieldops::resource.catalogs.fields.name]]: typ die in je eigen taal, kort na het bewaren wordt ze automatisch naar de andere talen vertaald.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.access_types]] {#action-access-type-create}

Voegt een nieuw item toe.

### [[action:filament-actions::edit.single.label]] {#action-access-type-edit}

Wijzig het item.

### [[action:filament-actions::delete.single.label]] {#action-access-type-delete}

Op de bewerkpagina: verplaatst het item na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-access-type-delete_bulk}

Verplaatst de geselecteerde items naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-access-type-restore}

Haalt een verwijderd item terug.

### [[action:filament-actions::restore.multiple.label]] {#action-access-type-restore_bulk}

Haalt de geselecteerde verwijderde items terug.

## [[label:fieldops::resource.catalogs.safety_types]] {#catalog-safety-types}

De beveiligingen die een mast kan hebben. Alleen een [[label:fieldops::resource.catalogs.fields.name]], die kort na het bewaren automatisch naar de andere talen wordt vertaald.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.safety_types]] {#action-safety-type-create}

Voegt een nieuw item toe.

### [[action:filament-actions::edit.single.label]] {#action-safety-type-edit}

Wijzig het item.

### [[action:filament-actions::delete.single.label]] {#action-safety-type-delete}

Op de bewerkpagina: verplaatst het item na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-safety-type-delete_bulk}

Verplaatst de geselecteerde items naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-safety-type-restore}

Haalt een verwijderd item terug.

### [[action:filament-actions::restore.multiple.label]] {#action-safety-type-restore_bulk}

Haalt de geselecteerde verwijderde items terug.

## [[label:fieldops::resource.catalogs.electrical_board_types]] {#catalog-electrical-board-types}

De soorten elektrische kast. Alleen een [[label:fieldops::resource.catalogs.fields.name]], die kort na het bewaren automatisch naar de andere talen wordt vertaald.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.electrical_board_types]] {#action-electrical-board-type-create}

Voegt een nieuw item toe.

### [[action:filament-actions::edit.single.label]] {#action-electrical-board-type-edit}

Wijzig het item.

### [[action:filament-actions::delete.single.label]] {#action-electrical-board-type-delete}

Op de bewerkpagina: verplaatst het item na je bevestiging naar de prullenbak.

### [[action:filament-actions::delete.multiple.label]] {#action-electrical-board-type-delete_bulk}

Verplaatst de geselecteerde items naar de prullenbak.

### [[action:filament-actions::restore.single.label]] {#action-electrical-board-type-restore}

Haalt een verwijderd item terug.

### [[action:filament-actions::restore.multiple.label]] {#action-electrical-board-type-restore_bulk}

Haalt de geselecteerde verwijderde items terug.

## AI-suggesties verifiëren {#ai-verification}

Identificeert iemand in de veldapp een armatuur met de AI-fotoherkenning en stelt die een model voor dat nog niet in de catalogus staat, dan kan die persoon het ter plaatse toevoegen. Daardoor ontstaat een armatuurtype (en, voor een nieuw merk, een armatuursubgroep met de naam LED) gemarkeerd als [[label:fieldops::resource.catalogs.source_ai_suggestion]]. Rektypen die de AI aanmaakte, staan als [[label:fieldops::resource.catalogs.source_ai_generated]]. Alleen gebruikers die de AI-hulpmiddelen mogen gebruiken, kunnen dit.

Die items zijn meteen bruikbaar. Tot een superbeheerder ze controleert, toont de kolom [[label:fieldops::resource.catalogs.fields.verified_by]] in het oranje [[label:fieldops::resource.catalogs.unverified]], in [[label:fieldops::resource.catalogs.luminaire_types]], [[label:fieldops::resource.catalogs.luminaire_subgroups]] en [[label:fieldops::resource.catalogs.frame_types]].

Zo controleer je er een: open het met [[action:filament-actions::edit.single.label]] en verbeter de naam of de gegevens als dat nodig is, en gebruik daarna [[action:fieldops::resource.catalogs.mark_verified]] op de rij. Ze legt vast dat je het item hebt gecontroleerd en haalt de oranje markering [[label:fieldops::resource.catalogs.unverified]] weg; verder verandert er niets. Een armatuurtype en zijn subgroep verifieer je elk apart. Een dubbel van een bestaand model kun je pas verwijderen als geen enkel armatuur het nog gebruikt.

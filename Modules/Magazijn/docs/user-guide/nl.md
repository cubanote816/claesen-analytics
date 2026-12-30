---
module: Magazijn
title: Magazijnvoorraad
navigation_label: Magazijn
locale: nl
summary: Hoe het kantoor van Electro Bertels de getelde magazijnvoorraad volgt — de lijst en de geschiedenis van tellingen, het archief van eerdere jaren, de producten die nog niet in CAFCA staan, de Excel-export, een telling corrigeren, wanneer een product voor het laatst geteld werd (hier of in CAFCA) en de laatste beweging, locaties vanuit de app en de status van de CAFCA-synchronisatie.
filament: app/Filament/Bertels/Magazijn
---
## Overzicht {#overview}

De magazijniers tellen de voorraad met de app, door barcodes te scannen. In het onderdeel [[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]] van het Bertels-paneel volgt het kantoor die tellingen: je ziet wat er geteld is, door wie en wanneer, je downloadt de Excel, je corrigeert een telling en je controleert of de kopie van de producten uit CAFCA up-to-date is.

De producten komen uit CAFCA (alleen lezen) en worden elk uur tussen 6:00 en 18:00 gekopieerd (de laatste kopie van de dag start om 18:00). Wat je hier doet, wijzigt CAFCA niet, behalve met de ene actie [[action:magazijn.actions.send_to_cafca]] die onder “Tellingen naar CAFCA sturen” hieronder staat; die staat standaard uit en vraagt een eigen recht. De kopie wijzigt nooit een telling.

## Wie kan het gebruiken {#access}

Actieve gebruikers van Electro Bertels en elke actieve super-admin, van welke organisatie ook. Andere gebruikers van Claesen zien dit onderdeel niet. Dit is dezelfde regel als in de magazijn-app. Wie toegang heeft, kan alles op deze schermen doen, behalve naar CAFCA sturen: daarvoor is het recht `magazijn.write_cafca` nodig (beheerders hebben het; het kan aan elke gebruiker of rol gegeven worden, standaard niet aan magazijniers).

## De voorraadlijst {#stock-list}

[[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]] toont de actieve producten met [[label:magazijn.fields.barcode]], [[label:magazijn.fields.reference]], [[label:magazijn.fields.name]], [[label:magazijn.fields.location]], [[label:magazijn.fields.quantity]], [[label:magazijn.fields.counted_by]], [[label:magazijn.fields.last_counted]] en [[label:magazijn.fields.last_movement]]. Een product dat nooit geteld is, toont [[label:magazijn.stock.not_counted]]. Producten die in CAFCA niet meer actief zijn, staan niet in de lijst.

De drie tabbladen boven de tabel verdelen de lijst: [[label:magazijn.table.all]] (standaard), [[label:magazijn.filters.counted]] en [[label:magazijn.filters.pending]]. Zoeken (“[[label:magazijn.table.search]]”) kan op barcode, referentie, omschrijving en locatie. Naast het zoekveld staan de filters [[label:magazijn.fields.warehouse]], [[label:magazijn.filters.counted_since]] en [[label:magazijn.filters.app_location]]; ze zijn altijd zichtbaar en werken meteen. Een ingesteld filter is gemarkeerd en [[label:magazijn.table.clear_filters]] verschijnt zolang een filter of zoekopdracht actief is.

**Laatst geteld.** [[label:magazijn.fields.last_counted]] toont het recentste van twee dingen: onze eigen laatste telling (app, paneel of gast) en de laatste inventaris in CAFCA zelf (iemand paste de hoeveelheid in CAFCA aan of telde daar). Naast de datum zegt een badge waar het vandaan komt — [[label:magazijn.origin.app]] of [[label:magazijn.origin.cafca]] — en met de muis erboven zie je wie: de naam van de gebruiker (“Gast (LOGIN)” bij een gast) of de CAFCA-login. Een product dat alleen in onze eigen database bestaat, telt vanuit de app; een product dat nergens ooit geteld is, toont een streepje. Een inventarisregel die Magazijn zelf naar CAFCA schreef toen je een telling verstuurde (zie verderop) is **geen** CAFCA-telling: het is de app-telling, zodat niets dubbel verschijnt. Alleen inventarissen van CAFCA tellen hier mee, geen andere bewegingen.

**Laatste beweging.** [[label:magazijn.fields.last_movement]] is de datum van de laatste regel in de CAFCA-voorraadgeschiedenis van het artikel, van welk type ook (inkomend, uitgaand, inventaris, ...). Ze wordt tijdens de uurlijkse kopie gelezen; zie [[label:magazijn.sync.navigation_label]] hieronder.

**Geteld sinds.** De tabbladen [[label:magazijn.filters.counted]] en [[label:magazijn.filters.pending]] gebruiken de gecombineerde laatste telling: een product dat alleen in CAFCA geteld is, is geteld. Het filter [[label:magazijn.filters.counted_since]] (een datum) houdt de producten waarvan de laatste telling op of na die dag valt; samen met de tabbladen betekent [[label:magazijn.filters.counted]] geteld sinds die dag en [[label:magazijn.filters.pending]] niet geteld sinds die dag. De app heeft dezelfde datum.

**Sorteren.** Elke gegevenskolom sorteert in beide richtingen: klik één keer op de kop voor oplopend, nog eens voor aflopend en een derde keer voor de standaardvolgorde (op [[label:magazijn.fields.reference]]). De gesorteerde kolom is wit met een pijl en onderaan staat “Gesorteerd op …”. Lege waarden (een product zonder barcode of locatie, of dat nooit werd geteld) staan altijd achteraan, in beide richtingen; een getelde 0 is een waarde en sorteert als 0. Locaties sorteren natuurlijk: 2, 3, 5, 10, niet 10, 2, 3. Op een smal scherm schuift de tabel zijwaarts binnen haar kaart en blijft de actiekolom rechts vastgepind. De rijacties zijn pictogrammen (houd de muis erboven voor de naam): [[action:magazijn.actions.correct_count]], [[action:magazijn.actions.send_to_cafca]], [[action:magazijn.actions.assign_location]] en [[action:magazijn.actions.remove_location]].

## Eén product en zijn geschiedenis {#product-detail}

Open een product om alle gegevens te zien, ook de andere locaties, de huidige telling en, onder [[label:magazijn.history.heading]], elke telling ooit: de [[label:magazijn.history.previous]] en de [[label:magazijn.history.new]] hoeveelheid, de [[label:magazijn.history.user]] en [[label:magazijn.history.when]]. De geschiedenis kan niet worden gewijzigd of verwijderd. Ook de producten zelf kunnen hier niet worden aangemaakt, gewijzigd of verwijderd.

### [[action:magazijn.actions.export]] {#action-stock-export}

Downloadt hetzelfde Excel-bestand als de app. Het blad `Inventaris <jaar>` heeft een titel, de exportdatum en het aantal artikelen, en daarna één lijn per artikel met Magazijn, Positie, Artikelnummer, Barcode, Omschrijving, EP (prijs), Aantal (getelde hoeveelheid), Totaal (EP × Aantal), Eenheid, Geteld door en Geteld op. De lijnen zijn per magazijn gegroepeerd en op positie gesorteerd, met een subtotaal per magazijn en een eindtotaal onderaan; producten zonder magazijn staan laatst. De kopregel blijft zichtbaar en heeft filters. Niet-getelde producten (alleen bij de export van alle producten) en producten zonder prijs laten Aantal of Totaal leeg. De prijs is de kostprijs uit CAFCA en staat alleen in dit bestand. Het blad `Tellingen` toont elke telling en correctie, de nieuwste eerst, met de vorige en nieuwe hoeveelheid, het verschil en wie ze deed. Kies bij [[label:magazijn.export.scope]] tussen [[label:magazijn.export.counted]] en [[label:magazijn.export.all]]. Het bestand heet `bertels-voorraad-` gevolgd door de datum en het uur.

### [[action:magazijn.actions.correct_count]] {#action-stock-correct_count}

Gebruik dit als een telling fout is. Geef het nieuwe [[label:magazijn.fields.quantity]] in (0 tot 999999, tot 3 decimalen) en sla op. De correctie wordt als nieuwe telling op jouw naam bewaard; eerdere tellingen blijven in de geschiedenis.

Heeft iemand hetzelfde product geteld nadat je het venster opende, dan wordt niets opgeslagen en verschijnt een waarschuwing. Sluit het venster, bekijk de nieuwe telling en corrigeer ze opnieuw als dat nog nodig is. De knop staat op elke rij van de lijst en op de pagina van het product.

## Een foto groot bekijken {#photo-large}

Klik op een foto om hem groot te zien. De foto opent in een venster boven de pagina en past op het scherm; de link [[label:magazijn.photo.open_new_tab]] eronder opent de afbeelding in een nieuw browsertabblad, bijvoorbeeld om in te zoomen. Druk op Escape, klik op het kruisje of klik buiten de foto om het venster te sluiten: je bent terug op dezelfde pagina, er is niets gewijzigd.

Dat kan op vier plaatsen:

- de miniatuur in de lijst van [[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]] (klikken op de foto opent het product niet);
- de miniatuur in de lijst van [[nav:navigation.groups.magazijn > magazijn.suggestions.navigation_label]];
- de miniatuur in de lijst van [[nav:navigation.groups.magazijn > magazijn.candidates.navigation_label]], en elke foto van een nieuw product wanneer je het opent: elke foto opent zijn eigen afbeelding;
- de productpagina van [[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]], die de laatste foto van het product toont als er een is.

Een rij zonder foto toont het lege vak en er opent niets.

## Locaties toegewezen vanuit de app {#app-location}

Sommige producten hebben geen positie in CAFCA (CAFCA kent enkel het magazijn, of niets). Als het magazijn dat beslist, krijgt zo'n product een locatie vanuit de app: een magazijn uit de CAFCA-lijst en een vrije tekst als positie (tot 100 tekens). Wie deze schermen en de app mag gebruiken, kan ze toewijzen, wijzigen en verwijderen. Ze is altijd gemarkeerd als toegewezen vanuit de app: in de lijst is de positie een oranje badge (houd de muis erboven om te zien wie ze wanneer toewees), de detailpagina toont ze op dezelfde manier en de Excel-export geeft de cellen Magazijn en Positie een lichtoranje achtergrond met een legenda. Een product met een positie in CAFCA krijgt nooit een locatie vanuit de app; CAFCA wint altijd.

Gebruik het filter [[label:magazijn.filters.app_location]] (kies [[label:magazijn.table.yes]]) om de producten met een locatie vanuit de app te tonen; [[label:magazijn.table.no]] toont de andere. Zoeken vindt ook de positie die vanuit de app is toegewezen.

Op de pagina van een product toont de tabel [[label:magazijn.location_history.heading]] elke toewijzing, wijziging en verwijdering: wanneer, wat er gebeurde, het magazijn en de positie ervoor en erna, en wie het deed. De geschiedenis kan niet worden gewijzigd of verwijderd.

### [[action:magazijn.actions.assign_location]] {#action-stock-assign_location}

Beschikbaar op de rijen van de lijst en op de pagina van elk product zonder positie in CAFCA. Kies het [[label:magazijn.fields.warehouse]] (enkel de CAFCA-magazijnen worden aangeboden), vul de [[label:magazijn.fields.position]] in en sla op. Heeft het product al een locatie vanuit de app, dan heet de knop [[action:magazijn.actions.change_location]] en opent het venster met de huidige waarden; dezelfde waarden opslaan wijzigt niets. Er wordt niets naar CAFCA geschreven.

### [[action:magazijn.actions.remove_location]] {#action-stock-remove_location}

Verwijdert de vanuit de app toegewezen locatie, na een bevestiging. Het product toont opnieuw wat CAFCA kent en de verwijdering blijft in de geschiedenis. De knop verschijnt enkel bij producten met een locatie vanuit de app.

## Van de app naar CAFCA {#app-location-workflow}

1. Zet in de lijst het filter [[label:magazijn.filters.app_location]] op [[label:magazijn.table.yes]]: dat zijn de locaties die het magazijn toewees en die CAFCA nog niet kent.
2. Voer elke positie in CAFCA in.
3. Druk op [[action:magazijn.actions.sync_now]] op de pagina [[nav:navigation.groups.magazijn > magazijn.sync.navigation_label]] (of wacht op de volgende uurlijkse kopie).

Vindt de kopie een positie in CAFCA voor een product met een locatie vanuit de app, dan vervangt de CAFCA-positie die: de app-locatie wordt gewist en de geschiedenis krijgt de regel [[label:magazijn.location_history.actions.cafca_override]] zonder gebruiker. Zolang CAFCA geen positie heeft, blijft de locatie vanuit de app onaangeroerd door de kopie.

## Tellingen naar CAFCA sturen {#send-to-cafca}

Het magazijn telt in de app en het kantoor beslist wanneer een telling naar CAFCA gaat. Versturen schrijft wat de eigen voorraadtelling van CAFCA schrijft, ondertekend met **uw** CAFCA-login: één regel in de CAFCA-voorraadhistoriek (een voorraadtelling met de getelde hoeveelheid) en de nieuwe hoeveelheid op de locatie van het product. Verder raakt niets in CAFCA aan, en een bestaande locatie wordt nooit gewijzigd of verwijderd.

De actie verschijnt alleen als twee dingen waar zijn: schrijven naar CAFCA staat aan (een IT-instelling, standaard uit) en u hebt het recht `magazijn.write_cafca`. Uw CAFCA-login (bijvoorbeeld HG) is de login die bij Gebruikers aan uw account gekoppeld is ("CAFCA-gebruiker"); zonder gekoppelde, actieve CAFCA-login kunt u niet verzenden. Zonder login wordt niets verstuurd en zegt het scherm dat.

Wat er per product verstuurd wordt:

- **Hoeveelheid.** Het product heeft precies één locatie in CAFCA: de hoeveelheid daar wordt de getelde hoeveelheid. Producten met meerdere locaties worden niet verstuurd.
- **Locatie.** Alleen voor een product dat helemaal geen locatie in CAFCA heeft en een locatie uit de app kreeg: de locatie wordt in CAFCA aangemaakt (magazijn en een positie van hoogstens 2 tekens) met de getelde hoeveelheid. Locaties die al in CAFCA staan, worden nooit gewijzigd.

Voor er iets geschreven wordt, toont het venster per product de hoeveelheid die nu in CAFCA staat en de hoeveelheid die geschreven wordt. Er wordt niets verstuurd als:

- de hoeveelheid in CAFCA niet meer die is die Magazijn het laatst kopieerde (iemand wijzigde ze): het resultaat zegt [[label:magazijn.cafca.status.changed]];
- CAFCA na de telling een beweging voor het product boekte: het resultaat zegt [[label:magazijn.cafca.status.moved]]. Tel opnieuw, of gebruik de schakelaar in het venster om toch te versturen; een geforceerde verzending wordt als geforceerd vastgelegd;
- de telling al verstuurd is.

Na een geslaagde verzending wordt het product opnieuw uit CAFCA gelezen, zodat de lijst de toestand van CAFCA toont, en verdwijnt de locatie uit de app omdat CAFCA ze nu heeft.

Op de pagina van een product toont de tabel [[label:magazijn.cafca.history.heading]] elke poging: wanneer, status, wat, de hoeveelheden, de CAFCA-login, of het geforceerd was, het CAFCA-historieknummer en het resultaat. Ze kan niet gewijzigd of verwijderd worden. Om een verzending ongedaan te maken, maakt u in de CAFCA-client een nieuwe voorraadtelling met de vorige hoeveelheid; een per vergissing aangemaakte locatie verwijdert u in de CAFCA-client.

### [[action:magazijn.actions.send_to_cafca]] {#action-stock-send_to_cafca}

Bij elk geteld product (rij en productpagina). Open ze, controleer de hoeveelheden en druk op [[label:magazijn.actions.send_to_cafca_submit]]. Het venster heeft een schakelaar om toch te versturen als CAFCA na de telling gewijzigd is; laat ze uit bij twijfel.

### [[action:magazijn.actions.send_to_cafca]] (selectie) {#action-stock-send_to_cafca_bulk}

Selecteer meerdere producten in de lijst en gebruik de actie in de werkbalk: tot 200 producten per keer, elk apart gecontroleerd en geschreven. Op het einde zegt een samenvatting hoeveel er verstuurd werden, gewijzigd waren in CAFCA, geen CAFCA-login hadden of mislukten, met de reden per product dat niet verstuurd werd. Een product dat mislukt, stopt de andere niet.

## Gastmodus {#guest-mode}

Met de gastmodus kan iemand uit het magazijn de app gebruiken **zonder aan te melden**: op het aanmeldscherm kiest die persoon de gastknop, kiest een CAFCA-gebruiker en zegt “Ik ben gast van …”. Alles wat daarna gebeurt wordt opgeslagen op naam van die CAFCA-gebruiker, en elke telling gaat meteen naar CAFCA, ondertekend met het login van die gebruiker. Standaard staat de gastmodus uit; IT zet hem aan of uit met `MAGAZIJN_GUEST_ENABLED`.

**Verantwoordelijkheid.** Niets bewijst wie de gast echt is: er is geen pincode en geen code, en iedereen op het magazijnnetwerk kan elke CAFCA-gebruiker kiezen. De CAFCA-gebruiker bij “Ik ben gast van …” is degene die in CAFCA voor die voorraadwijziging verschijnt. Zet de gastmodus alleen aan als het magazijn dat aanvaardt, en kies enkel jezelf.

Wat een gast kan: producten opzoeken, tellen (de telling wordt bewaard en meteen naar CAFCA gestuurd, met dezelfde controles als [[action:magazijn.actions.send_to_cafca]]: is CAFCA gewijzigd, heeft het product meerdere locaties of staat schrijven naar CAFCA uit, dan blijft de telling bewaard en toont de app waarom) en locaties toewijzen (locaties blijven in dit systeem; CAFCA krijgt ze nooit). Een gast komt nooit in dit paneel.

Wie wat deed blijft zichtbaar: bij elke gastactie worden de gekozen CAFCA-gebruiker, het IP-adres en het toestel bewaard. De geschiedenis van tellingen, locaties en CAFCA-verzendingen toont “Gast (LOGIN)” waar normaal een gebruiker staat. Zet je de gastmodus uit, of wordt de gekozen CAFCA-gebruiker in CAFCA gedeactiveerd, dan eindigen lopende gastsessies bij het volgende verzoek.

## Archief {#archive}

[[nav:navigation.groups.magazijn > magazijn.archive.navigation_label]] bevat de gearchiveerde bladen van de `Inventaris.xlsx` van het kantoor (bijvoorbeeld het hele jaar 2025), één regel per rij van het blad. Het is alleen-lezen: niemand kan hier een regel toevoegen, wijzigen of verwijderen, en gearchiveerde regels veranderen nooit een telling. De regels worden één keer door IT geladen met een import; de import opnieuw uitvoeren dupliceert nooit een regel.

Elke regel toont het [[label:magazijn.archive.fields.year]], de [[label:magazijn.archive.fields.sheet_row]], het [[label:magazijn.archive.fields.block]] ([[label:magazijn.archive.blocks.cafca]] of [[label:magazijn.archive.blocks.outside]]), het [[label:magazijn.fields.warehouse]], de [[label:magazijn.archive.fields.position]], de [[label:magazijn.fields.reference]], de [[label:magazijn.fields.name]], de [[label:magazijn.archive.fields.unit_price]], het [[label:magazijn.fields.quantity]] en het [[label:magazijn.archive.fields.total]] (eenheidsprijs × aantal, als waarde). De kolom [[label:magazijn.archive.fields.matched]] toont [[label:magazijn.table.yes]] (groen, met een vinkje) wanneer de referentie (vergeleken zonder hoofd- of kleine letters en zonder spaties eromheen) een product van het magazijn is en anders [[label:magazijn.table.no]]. [[label:magazijn.archive.blocks.cafca]] staat in het groen en [[label:magazijn.archive.blocks.outside]] in neutraal grijs: het is geen waarschuwing. Artikelen van het blok [[label:magazijn.archive.blocks.outside]] staan niet in CAFCA en kunnen in dit onderdeel niet worden geteld.

Zoeken kan op magazijn, positie, referentie en omschrijving. De filters staan zichtbaar naast het zoekveld: [[label:magazijn.archive.fields.year]], [[label:magazijn.archive.fields.block]], [[label:magazijn.fields.warehouse]] en [[label:magazijn.archive.fields.matched]] ([[label:magazijn.table.yes]] of [[label:magazijn.table.no]]). Elke kolom sorteert in beide richtingen, met de lege waarden achteraan; de standaardvolgorde is de rij van het blad. Er zijn geen tabbladen, geen selectie en geen rijacties. Iedereen die de magazijnschermen mag gebruiken, kan het archief openen.

### [[action:magazijn.archive.actions.export]] {#action-archive-export}

Downloadt één gearchiveerd jaar als Excel-bestand. Kies het [[label:magazijn.archive.fields.year]]; alleen gearchiveerde jaren worden aangeboden. Het blad `Inventaris <jaar> (archief)` heeft de titel "Electro Bertels · Inventaris <jaar> (archief)", de exportdatum en het aantal regels, en daarna de regels gegroepeerd per magazijn met een subtotaal per groep. De artikelen van het blok [[label:magazijn.archive.blocks.outside]] vormen aan het einde een eigen groep "Buiten CAFCA". Het bestand eindigt met TOTAAL (alle groepen) en het totaal van CAFCA zonder de groep "Buiten CAFCA". De totalen zijn waarden, geen formules. Het bestand heet `bertels-inventaris-archief-` gevolgd door het jaar.

## Nieuwe producten {#candidates}

Sommige artikelen staan nog niet in CAFCA. Het magazijn meldt ze via de app in plaats van ze te verliezen, en het kantoor maakt ze later met de hand aan in CAFCA. [[nav:navigation.groups.magazijn > magazijn.candidates.navigation_label]] is die lijst. Niets hier schrijft naar CAFCA: de lijst bestaat alleen in Magazijn, en een product dat u als aangemaakt in CAFCA markeert, komt binnen via de gewone kopie.

Iedereen die de magazijnschermen mag gebruiken, kan ze openen. Kandidaten kunnen hier niet met de hand worden aangemaakt, gewijzigd of verwijderd: ze komen uit de app of uit de eerste inlading, en het kantoor sluit ze alleen af.

## Zo wordt een product gemeld {#candidates-app}

Vindt een scan of zoekopdracht in de app niets, dan kan de magazijnier het product melden: de gescande barcode (vooraf ingevuld), de omschrijving (verplicht), het merk, de leveranciersreferentie, de eenheid, de locatie (magazijn en positie), het getelde aantal en eventueel tot vijf foto's. De kandidaat wordt bewaard onder de persoon die hem meldde. Zolang hij wacht, kan hij zoals elk product opnieuw geteld worden; elke telling blijft in de geschiedenis.

Vóór het opslaan vraagt de app of het een van de gelijkaardige artikelen is (zie “Is het een van deze?” hieronder). Kiest de persoon een bestaand artikel, dan wordt dat artikel geteld en ontstaat er geen kandidaat.

Een druk op “Product melden” doet altijd iets zichtbaars: ofwel wordt het product bewaard, ofwel opent een venster “Lijkt op een bestaand product” met de artikelen en nieuwe producten die erop lijken. In dat venster kiest de persoon er een, kiest “Toch nieuw product melden” om het toch te melden, of “Annuleren” om terug te gaan naar het formulier. De knop is vergrendeld zolang de melding verstuurd wordt, dus twee keer tikken bewaart het product één keer. Na het bewaren bevestigt de app het (“Product gemeld”) en opent het product met zijn laatste telling en een leeg veld voor een nieuwe telling; wie binnen 10 minuten hetzelfde aantal opnieuw bewaart, moet dat eerst bevestigen.

**Herhaalde meldingen.** Meldt dezelfde persoon binnen 10 minuten opnieuw een product met dezelfde barcode, dezelfde leveranciersreferentie of dezelfde omschrijving (hoofdletters en spaties tellen niet), en wacht de eerste melding nog of is ze als aangemaakt in CAFCA gemarkeerd, dan ontstaat er niets nieuws: de app opent het product dat die persoon al meldde. Alleen “Toch nieuw product melden” maakt bewust een tweede. Meldingen van andere personen worden zo nooit tegengehouden; zij zien het bestaande product bij de suggesties.

## Invullen met AI {#candidates-ai}

Zet het kantoor dit aan, dan toont de magazijn-app op het scherm waar een nieuw product wordt gemeld een knop “Invullen met AI”. De persoon neemt één tot drie foto's van de doos of het etiket; de app probeert eerst zelf de barcode te lezen en stuurt de foto's daarna naar een AI-aanbieder, die de omschrijving (in het Nederlands, in de stijl van de CAFCA-omschrijvingen en van hetzelfde merk als het merk herkend wordt), het merk, de leveranciersreferentie, de eenheid en de barcode voorstelt. De app vult alleen de velden die nog leeg zijn, nooit wat de persoon zelf typte, en markeert de ingevulde velden als door AI ingevuld.

- **De persoon blijft verantwoordelijk.** Het resultaat is een voorstel: lees het na en verbeter het vóór het opslaan. Een veld dat de AI niet kan lezen blijft leeg; de AI krijgt de opdracht nooit te raden.
- **De foto's worden naar de AI-aanbieder gestuurd** (nu Anthropic, instelbaar) om gelezen te worden en worden door deze stap niet bewaard. Bij het opslaan van het product voegt de app dezelfde foto's toe aan het nieuwe product, zoals elke andere foto.
- **Controles op het antwoord.** Een barcode wordt alleen aanvaard met een juist controlecijfer; het merk wordt geschreven zoals het merk in CAFCA als het overeenkomt; de eenheid is er een die CAFCA gebruikt.
- **Schakelaar en grenzen.** De knop verschijnt alleen als de AI-assistent aanstaat (`MAGAZIJN_AI_ENABLED`, standaard uit) en een aanbieder klaarstaat. Het gebruik is beperkt tot 10 keer per minuut per gebruiker; mislukt het, staat het uit of is de gsm offline, dan blijft het formulier zoals het was en kan het product met de hand gemeld worden. Gasten van de app kunnen het ook gebruiken.
- **Kosten.** Elk gebruik wordt gelogd in de schermen voor AI-gebruik en -kosten van de module Intelligence, onder de module Magazijn en de functie productfoto lezen. Aanbieder en model kies je daar (scherm AI-aanbieders) of in de configuratie; in de magazijn-app hoeft niets te veranderen om te wisselen.

## Is het een van deze? {#candidates-matching}

De app en het scherm zoeken naar bestaande artikelen (de CAFCA-kopie, live zoeken inbegrepen) en naar andere kandidaten die op het gemelde product lijken, de wachtende en de kandidaten die al als aangemaakt in CAFCA gemarkeerd zijn maar nog niet teruggekopieerd:

- **Sterk:** dezelfde EAN (een UPC-A van 12 cijfers en dezelfde code als EAN van 13 cijfers tellen als één), dezelfde referentie als hoofdletters, spaties, streepjes en punten genegeerd worden, of dezelfde leveranciersreferentie.
- **Zwak:** een gelijkaardige naam. Getallen en maten wegen zwaarder dan woorden, dus “4x16” is niet “4x10”.
- **Zelfde familie:** dezelfde naam met een ander referentievoorvoegsel en een eigen EAN (bijvoorbeeld Niko 100- en 101-) is enkel een hint, nooit een dubbel.

Elke suggestie toont hoe zeker ze is (een percentage) en waarom. De suggesties worden bewaard wanneer een product wordt gemeld of ingeladen en kunnen worden vernieuwd met [[action:magazijn.candidates.actions.refresh_suggestions]] nadat de volgende CAFCA-kopie nieuwe artikelen bracht.

## De lijst {#candidates-list}

[[nav:navigation.groups.magazijn > magazijn.candidates.navigation_label]] toont de [[label:magazijn.candidates.fields.photo]], de [[label:magazijn.fields.barcode]], de [[label:magazijn.fields.name]], het laatste [[label:magazijn.fields.quantity]], de [[label:magazijn.fields.location]], wie het meldde ([[label:magazijn.candidates.fields.reported_by]]), wanneer ([[label:magazijn.candidates.fields.reported_at]]), de [[label:magazijn.candidates.fields.status]] en de beste [[label:magazijn.candidates.fields.suggestion]] met zekerheid. De statussen zijn [[label:magazijn.candidates.statuses.pending]], [[label:magazijn.candidates.statuses.existing]], [[label:magazijn.candidates.statuses.created_in_cafca]], [[label:magazijn.candidates.statuses.rejected]] en [[label:magazijn.candidates.statuses.duplicate]].

De tabbladen boven de tabel zijn de statussen — [[label:magazijn.candidates.statuses.pending]] (standaard), [[label:magazijn.candidates.statuses.existing]], [[label:magazijn.candidates.statuses.created_in_cafca]], [[label:magazijn.candidates.statuses.rejected]], [[label:magazijn.candidates.statuses.duplicate]] — en [[label:magazijn.table.all]]. Naast het zoekveld, altijd zichtbaar, staan de filters [[label:magazijn.candidates.fields.source]] ([[label:magazijn.candidates.sources.app]], [[label:magazijn.candidates.sources.inventaris_2025]] of [[label:magazijn.candidates.sources.inventaris_2026]]) en [[label:magazijn.candidates.fields.suggestion]] (of een kandidaat op een artikel lijkt). Er is geen “groeperen”: sorteer op [[label:magazijn.candidates.fields.suggestion]] om kandidaten die op elkaar lijken naast elkaar te zien. Elke kolom sorteert in beide richtingen en lege waarden staan altijd achteraan: op [[label:magazijn.fields.quantity]] (de laatste telling; een getelde 0 komt vóór “niet geteld”), op [[label:magazijn.fields.location]] (natuurlijk: 2, 5, 10), op wie het meldde (personen op naam, gasten erna), op [[label:magazijn.candidates.fields.status]] (wachtend, bestaand, aangemaakt, afgewezen, dubbel) en op foto of geen foto. De lijst begint met de nieuwste meldingen. De rijacties zijn pictogrammen in de kolom [[label:magazijn.candidates.fields.resolve]]: [[action:magazijn.candidates.actions.mark_existing]], [[action:magazijn.candidates.actions.mark_created_in_cafca]], [[action:magazijn.candidates.actions.mark_duplicate]] en [[action:magazijn.candidates.actions.reject]]. Zoeken kijkt in de barcode, de omschrijving en de locatie. Open een kandidaat voor al zijn gegevens, elke suggestie met haar reden, zijn foto's en de tabel [[label:magazijn.candidates.counts.heading]].

### [[action:magazijn.candidates.actions.mark_existing]] {#action-candidate-mark_existing}

Gebruik dit wanneer de kandidaat een artikel blijkt te zijn dat CAFCA al heeft. Zoek het artikel (de beste suggestie is vooraf ingevuld) en bevestig. De kandidaat krijgt de status [[label:magazijn.candidates.statuses.existing]] en bewaart de koppeling, uw naam en het tijdstip. Zijn laatste telling wordt de telling van het artikel, vastgelegd onder uw naam zoals een correctie. Was het artikel al geteld, dan wordt die telling niet overschreven: u krijgt een waarschuwing en de telling van de kandidaat blijft in zijn eigen geschiedenis. Er wordt niets naar CAFCA geschreven. Alleen wachtende kandidaten kunnen worden gekoppeld.

### [[action:magazijn.candidates.actions.mark_created_in_cafca]] {#action-candidate-mark_created_in_cafca}

Gebruik dit nadat u het product met de hand in CAFCA hebt aangemaakt. De kandidaat krijgt de status [[label:magazijn.candidates.statuses.created_in_cafca]]; het artikel zelf komt met de volgende kopie uit CAFCA in Magazijn, waar het geteld kan worden. De tellingen van de kandidaat blijven in zijn geschiedenis.

### [[action:magazijn.candidates.actions.reject]] {#action-candidate-reject}

Gebruik dit wanneer het product niet in CAFCA aangemaakt mag worden (een vergissing, een dubbel dat u zelf vond). Geef de [[label:magazijn.candidates.fields.reason]] in (maximaal 500 tekens); de kandidaat krijgt de status [[label:magazijn.candidates.statuses.rejected]] en de reden blijft erbij bewaard.

### [[action:magazijn.candidates.actions.mark_duplicate]] {#action-candidate-mark_duplicate}

Gebruik dit wanneer hetzelfde nieuwe product twee keer gemeld werd, bijvoorbeeld na een dubbele tik in de app. Open de kopie en kies het [[label:magazijn.candidates.fields.original]]: een andere kandidaat die [[label:magazijn.candidates.statuses.pending]] of [[label:magazijn.candidates.statuses.created_in_cafca]] is, te vinden op omschrijving, barcode of leveranciersreferentie. De kopie krijgt de status [[label:magazijn.candidates.statuses.duplicate]], uw naam, het tijdstip en een koppeling naar het origineel ([[label:magazijn.candidates.fields.duplicate_of]]). Wacht het origineel nog en heeft het geen geldige telling, dan wordt de laatste geldige telling van de kopie onder uw naam aan het origineel toegevoegd; heeft het origineel al een telling, dan verhuist er niets en krijgt u een waarschuwing. De kopie houdt haar eigen tellingen en foto's. Alleen wachtende kandidaten kunnen gemarkeerd worden, en nooit als dubbel van zichzelf.

### [[action:magazijn.candidates.actions.void_count]] {#action-candidate-candidate-counts-void_count}

Gebruik dit in de tabel [[label:magazijn.candidates.counts.heading]] van een wachtende kandidaat, op een telling die per vergissing bewaard werd, bijvoorbeeld dezelfde telling twee keer. Geef de [[label:magazijn.candidates.fields.reason]] in (maximaal 500 tekens). De telling wordt niet verwijderd: ze blijft in de geschiedenis, doorgestreept en gemarkeerd als [[label:magazijn.candidates.counts.voided]], met wie ze ongeldig maakte, wanneer en waarom. Een ongeldige telling geldt niet meer als laatste telling: de lijst, de Excel-export, [[action:magazijn.candidates.actions.mark_existing]] en [[action:magazijn.candidates.actions.mark_duplicate]] gebruiken de laatste telling die niet ongeldig is. Een ongeldige telling kan niet opnieuw ongeldig gemaakt worden, en de tellingen van een gesloten kandidaat ook niet.

### [[action:magazijn.candidates.actions.export]] (selectie) {#action-candidate-export_bulk}

Selecteer de kandidaten die u in CAFCA gaat aanmaken en gebruik de actie in de werkbalk. Het Excelblad `Nieuwe producten` heeft de velden in de volgorde waarin CAFCA ze vraagt: Referentie / lev.ref., Omschrijving, Merk, Eenheid, EAN, Magazijn, Positie, Aantal en Gemeld door, gegroepeerd per magazijn en geordend op positie. Teksten blijven tekst (een EAN behoudt zijn voorloopnul). Het bestand heet `bertels-nieuwe-producten-` gevolgd door datum en uur.

### [[action:magazijn.candidates.actions.refresh_suggestions]] {#action-candidate-refresh_suggestions}

Zoekt opnieuw naar bestaande artikelen die op elke wachtende kandidaat lijken. Voer dit uit nadat de CAFCA-kopie nieuwe artikelen bracht, bijvoorbeeld nadat u producten in CAFCA aanmaakte. Het leest alleen.

## Ontbrekende gegevens (Aanvullingen) {#suggestions}

Na een telling ziet het magazijn vaak dat een product geen barcode, geen merk of geen positie in CAFCA heeft. In plaats van de telling te blokkeren kan de app die gegevens achteraf vragen, en de antwoorden komen hier terecht: [[nav:navigation.groups.magazijn > magazijn.suggestions.navigation_label]] toont wat het magazijn vond, zodat het kantoor het met de hand in CAFCA kan invoeren. Niets hier schrijft naar CAFCA en niets wijzigt het product: heeft CAFCA zelf de waarde na de volgende kopie, dan toont het product die.

Iedereen die de magazijnschermen mag gebruiken, kan het openen. Aanvullingen kunnen hier niet met de hand worden aangemaakt, gewijzigd of verwijderd; het kantoor sluit ze alleen af.

## Hoe de app ze verzamelt {#suggestions-app}

Na het tellen van een product zonder barcode, zonder merk of zonder positie toont de app een kaart die nooit blokkeert: de persoon kan ze overslaan en gaat verder met het volgende product. De kaart biedt drie manieren om het ontbrekende in te vullen: “Barcode scannen” (de app leest de barcode op de telefoon), “Zelf invullen” (de persoon typt de barcode of het merk) en “Foto maken” (één foto van het product; als de AI-assistent aanstaat, leest de AI het merk, en de barcode als de telefoon die niet kon lezen). De AI is optioneel: zonder AI wordt de foto toch bewaard en vult de persoon de rest in. De persoon controleert het voorstel en bewaart het. Een positie voegt u toe met het bestaande locatieformulier (zie “Locaties toegewezen vanuit de app”).

- **Barcode.** Alleen een EAN-8, UPC-A of EAN-13 met een juist controlecijfer wordt aanvaard. Een barcode die al bij een ander product van de CAFCA-kopie hoort, wordt geweigerd en de app zegt welk product hem heeft.
- **Merk.** Het wordt geschreven zoals het merk dat al in de kopie staat (hoofdletters en spaties maken niet uit); een onbekend merk blijft zoals getypt.
- **Per product en veld wacht één aanvulling.** Een nieuwere barcode of een nieuw merk vervangt de wachtende; een aanvulling die het kantoor al afhandelde, wordt nooit meer gewijzigd, een latere wordt een nieuwe rij.
- **Een wachtend voorstel staat op het product.** Een barcode of merk dat op het kantoor wacht, staat in de app op het product als “voorstel”, zodat niemand er opnieuw naar vraagt. “Voorstel wijzigen” corrigeert het: de verbeterde waarde vervangt de wachtende.
- **De foto is de foto van het product.** Hij staat in de lijst hieronder en als miniatuur in [[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]].
- **Gasten** kunnen ook aanvullen; de aanvulling zegt dan “Gast (LOGIN)”, zoals hun tellingen.

## Vooruit typen en bekende merken in de app {#app-autocomplete}

De app helpt tijdens het typen, met gegevens uit de kopie van de CAFCA-producten in Magazijn. Er wordt niets aan CAFCA gevraagd, dus het is snel en werkt ook als CAFCA niet antwoordt.

- **Naam, referentie of ID.** Tijdens het typen in “Naam, referentie of ID” (vanaf twee tekens, of één cijfer voor een ID) toont de app tot 8 producten onder het veld: de referentie en de naam, met de barcode in grijs. Een product komt overeen op het begin van zijn CAFCA-id, een deel van zijn referentie, het begin van zijn barcode, of als elk getypt woord in zijn naam staat. Exacte treffers staan bovenaan, daarna die welke beginnen met wat getypt is. Als je een zone telt, staan de producten van die zone direct na een exacte treffer, vóór de producten van andere zones; elke groep behoudt dezelfde volgorde. Op een product tikken opent het meteen. “Zoeken” zoekt live in CAFCA, zoals voorheen.
- **Barcode met de hand getypt.** Dezelfde lijst verschijnt tijdens het typen van een barcode (vanaf twee cijfers); het begin van een barcode komt overeen, en een UPC-A komt overeen met zijn EAN-13-equivalent. Op een product tikken opent het; “Zoeken” blijft de exacte opzoeking.
- **Bekende merken.** In het veld “Merk” (bij het aanvullen van ontbrekende gegevens en bij het melden van een product) biedt de app de merken aan die producten in de kopie al hebben, de meest gebruikte eerst. Een merk dat niet in de lijst staat, kan nog steeds getypt worden; het wordt geschreven zoals het bekende als alleen hoofdletters of spaties verschillen.
- Alleen actieve producten worden aangeboden. Kan de lijst niet geladen worden (geen verbinding, een fout), dan werkt het veld gewoon zonder suggesties en wordt geen fout getoond.

## De lijst met aanvullingen {#suggestions-list}

[[nav:navigation.groups.magazijn > magazijn.suggestions.navigation_label]] toont de [[label:magazijn.suggestions.fields.photo]] van het product, de [[label:magazijn.suggestions.fields.reference]] en [[label:magazijn.fields.name]], het [[label:magazijn.suggestions.fields.field]] (barcode of merk), wat CAFCA nu heeft ([[label:magazijn.suggestions.fields.cafca_value]]), de [[label:magazijn.suggestions.fields.value]], de [[label:magazijn.suggestions.fields.source]] ([[label:magazijn.suggestions.sources.scan]], [[label:magazijn.suggestions.sources.ai]] of [[label:magazijn.suggestions.sources.manual]]), wie het voorstelde, wanneer en de [[label:magazijn.suggestions.fields.status]].

De tabbladen boven de tabel zijn de statussen — [[label:magazijn.suggestions.statuses.pending]] (standaard), [[label:magazijn.suggestions.statuses.entered]], [[label:magazijn.suggestions.statuses.rejected]] en [[label:magazijn.suggestions.statuses.filled_by_sync]] — en [[label:magazijn.table.all]]. [[label:magazijn.suggestions.statuses.filled_by_sync]] zet het systeem zelf: brengt de kopie uit CAFCA een barcode of merk voor het product, dan sluit de wachtende aanvulling voor dat veld vanzelf, wat de waarde ook was. Naast het zoekveld staan de filters [[label:magazijn.suggestions.fields.field]] en [[label:magazijn.suggestions.fields.source]]. Elke kolom sorteert in beide richtingen en lege waarden komen altijd laatst; de lijst begint met de nieuwste aanvullingen. De rijacties zijn pictogrammen in de kolom [[label:magazijn.suggestions.fields.resolve]]: [[action:magazijn.suggestions.actions.mark_entered]] en [[action:magazijn.suggestions.actions.reject]]. Zoeken kijkt in de referentie, de omschrijving en de voorgestelde waarde.

### [[action:magazijn.suggestions.actions.mark_entered]] {#action-product-suggestion-mark_entered}

Gebruik het nadat u de barcode of het merk met de hand in CAFCA typte en bevestig. De aanvulling krijgt de status [[label:magazijn.suggestions.statuses.entered]] met uw naam en het tijdstip. Er wordt niets naar CAFCA geschreven; het product toont de waarde na de volgende kopie. Alleen wachtende aanvullingen kunnen worden afgehandeld.

### [[action:magazijn.suggestions.actions.reject]] {#action-product-suggestion-reject}

Gebruik het wanneer de waarde niet mag worden gebruikt (een foute barcode, een ander artikel). Geef de [[label:magazijn.suggestions.fields.reason]] op (maximaal 500 tekens); de aanvulling krijgt de status [[label:magazijn.suggestions.statuses.rejected]] en de reden blijft eronder staan.

## Eerste inlading van de producten buiten CAFCA {#candidates-initial-load}

De artikelen van het `Inventaris.xlsx` van het kantoor die CAFCA niet kent (bladen 2025 en 2026) worden eenmalig door IT als kandidaten ingeladen met bron [[label:magazijn.candidates.sources.inventaris_2025]] of [[label:magazijn.candidates.sources.inventaris_2026]]: één per artikel, met de locatie uit 2025 wanneer die er is en een telling met het aantal van 2026 (of dat van 2025, zo vermeld). De inlading opnieuw uitvoeren dupliceert nooit een kandidaat.

## Met meerdere mensen tellen: zones {#zones}

De inventaris wordt door meerdere mensen op verschillende momenten gedaan, en niemand mag tellen wat een ander al geteld heeft. Een **zone** is een plaats in het magazijn, herkend aan haar naam. Er zijn twee soorten: de **CAFCA-zones** (de magazijnen die CAFCA kent, dezelfde lijst die de app aanbiedt bij “Locaties toegewezen vanuit de app”) en de **eigen zones** van het kantoor, voor plaatsen die wel in het magazijn bestaan maar niet in CAFCA. Een product hoort bij de zone die zijn getoonde magazijn is: dat van CAFCA, of het magazijn van zijn vanuit de app toegewezen locatie. Over zones wordt nooit iets naar CAFCA geschreven.

Een eigen zone kan, zolang ze actief is, ook gekozen worden als magazijn van een vanuit de app toegewezen locatie. Haar naam is uniek (hoofdletters tellen niet) en kan nooit de naam van een CAFCA-magazijn zijn.

## “Ik tel hier”: wie werkt in een zone {#zones-claims}

In de app kiest wie in een zone gaat werken die zone (“Ik tel hier”). Dat markeert die persoon als **aanwezig** in de zone: anderen zien “Jan werkt hier · laatst actief 10:42” voor ze kiezen. Het is alleen informatie, nooit een reservatie of een slot:

- Meerdere mensen kunnen tegelijk in één zone werken; niets wordt ooit geweigerd en niemand moet iets “overnemen”.
- Een aanwezigheid blijft zichtbaar zolang de laatste activiteit hoogstens 15 minuten geleden is — de zone opnieuw markeren of elke telling die de persoon op een product van de zone bewaart is activiteit — en eindigt eerder als de persoon de zone loslaat (“Zone loslaten”), wat alleen de eigen aanwezigheid verwijdert. De tijd staat in `MAGAZIJN_ZONE_PRESENCE_MINUTES` (standaard 15).
- “Bekijken” leest alleen een zone en markeert niemand als aanwezig.
- De persoon is de aangemelde gebruiker; bij een gast is het de CAFCA-gebruiker die de gast koos, zodat twee gasten twee verschillende personen zijn.
- Zolang een zone gekozen is, toont de app alleen haar producten (de nog niet getelde eerst).

## “Al geteld” en “Mijn tellingen” {#zones-warning}

Opent iemand een product dat sinds de datum van “Geteld sinds” (vandaag als er geen datum is) al door een ander geteld is, dan toont de app een kaart die nooit blokkeert: “Al geteld door NAAM, wanneer: aantal”, met “Volgende” en “Opnieuw tellen”. Dezelfde kaart, met dezelfde regel, verschijnt voor een telling die in CAFCA zelf gebeurde.

Het tabblad Account van de app toont “Mijn tellingen vandaag”: de tellingen van de aangemelde persoon (bij een gast: van de gekozen CAFCA-gebruiker), nieuwste eerst.

## De zonespagina {#zones-page}

[[nav:navigation.groups.magazijn > magazijn.zones.navigation_label]] toont de voortgang van ALLE zones: de [[label:magazijn.zones.fields.name]] (met de omschrijving van een eigen zone), het [[label:magazijn.zones.fields.type]] ([[label:magazijn.zones.types.cafca]] of [[label:magazijn.zones.types.own]]), de status, het aantal [[label:magazijn.zones.fields.total]] (actieve producten), hoeveel er [[label:magazijn.zones.fields.counted]] zijn en het percentage, wie nu in de zone werkt ([[label:magazijn.zones.fields.present]]: de namen met “laatst actief HH:MM”, meerdere mogelijk; sorteert op de meest recente activiteit) en wanneer en door wie ze laatst geteld werd. “Laatst geteld” en “Laatst geteld door” volgen dezelfde [[label:magazijn.filters.counted_since]]-datum: met een datum tellen alleen tellingen op of na die dag (“—” als er sindsdien geen is), zonder datum tonen ze de laatste telling ooit. Het filter [[label:magazijn.filters.counted_since]] is dezelfde datum als in de voorraadlijst: daarmee betekent “geteld” geteld op of na die dag. Het filter [[label:magazijn.zones.fields.type]] en de zoekbalk vernauwen de lijst. **Klik op een zonerij** om de voorraadlijst te openen, gefilterd op die zone ([[label:magazijn.filters.zone]]) en met dezelfde dag van [[label:magazijn.filters.counted_since]]: daar zie je wat geteld is en wat nog ontbreekt (de tabbladen [[label:magazijn.filters.counted]] en [[label:magazijn.filters.pending]]); de actieve zone staat als verwijderbaar filter. De icoonknoppen van een rij (bewerken, verwijderen) openen haar niet. Elke kolom sorteert in beide richtingen en lege waarden komen altijd laatst. Inactieve eigen zones staan ook in de lijst, zodat ze opnieuw aangezet kunnen worden; de app biedt ze niet aan.

### [[action:magazijn.inventory_since.action]] {#action-zones-page-inventory_since}

Stelt de ene centrale datum [[label:magazijn.inventory_since.label]] in: de dag waarop de inventaris begon. Het is de beginwaarde van [[label:magazijn.filters.counted_since]] in de voorraadlijst en op deze pagina (je kunt ze daar nog wijzigen of leegmaken, het is enkel de standaard) en de app gebruikt ze ook als iemand op het toestel geen datum koos. Laat het leeg en bewaar om ze te wissen: alles start dan zonder datum, zoals vroeger. Onder de titel van de pagina zie je de datum, wie ze instelde en wanneer. Zonder datum betekent “geteld” op eender welk moment ooit geteld (ook de CAFCA-inventaris van januari), daarom kunnen de percentages bij een verse start hoog lijken.

### [[action:magazijn.zones.actions.create]] {#action-zones-page-create_zone}

Voegt een eigen zone toe: [[label:magazijn.zones.fields.name]] (verplicht, uniek, nooit de naam van een CAFCA-magazijn), een optionele [[label:magazijn.zones.fields.description]] en [[label:magazijn.zones.fields.active]]. Een naam die al bestaat of van CAFCA is, wordt met een melding geweigerd.

### [[action:magazijn.zones.actions.edit]] {#action-zones-page-edit_zone}

Wijzigt de naam, omschrijving of actief-vlag van een eigen zone (CAFCA-zones kunnen niet bewerkt worden: ze komen van CAFCA). Een hernoemde zone behoudt de personen die erin aanwezig zijn. Producten die vanuit de app in de zone werden gezet, behouden de oude naam als magazijn: hernoem dus met zorg.

### [[action:magazijn.zones.actions.delete]] {#action-zones-page-delete_zone}

Verwijdert na bevestiging een eigen zone en de aanwezigheden erin. Producten die vanuit de app in de zone werden gezet, behouden de naam als magazijn. Zet [[label:magazijn.zones.fields.active]] liever uit als de zone terug kan komen.

## CAFCA-synchronisatie {#cafca-sync}

[[nav:navigation.groups.magazijn > magazijn.sync.navigation_label]] begint met een overzicht van drie vakken — [[label:magazijn.sync.summary.last_sync]] (wanneer de laatst afgeronde uitvoering eindigde en hoe ze verliep), [[label:magazijn.sync.summary.products_read]] (in de laatste uitvoering die zonder fouten eindigde) en [[label:magazijn.sync.summary.next_sync]] (het volgende uur waarop de kopie echt loopt: elk uur van 6:00 tot 18:00, dus na 18:00 staat er morgen om 6:00) — en daaronder de tabel met de laatste 20 uitvoeringen van de kopie: de status ([[label:magazijn.sync.status.running]], [[label:magazijn.sync.status.ok]], [[label:magazijn.sync.status.partial]] of [[label:magazijn.sync.status.failed]]), wanneer ze startte en klaar was, hoeveel producten ze las en deactiveerde, en de fout als ze mislukte. Onder de gelezen producten staat +3 of −3: het verschil met de vorige uitvoering die zonder fouten eindigde (mislukte uitvoeringen ertussen tellen niet mee). Elke kolom sorteert in beide richtingen (lege waarden komen laatst) en het filter [[label:magazijn.sync.columns.status]] beperkt de lijst; er worden nooit meer dan de laatste 20 uitvoeringen getoond. Bij een uitvoering met status [[label:magazijn.sync.status.partial]] las ze verdacht weinig producten en deactiveerde ze er daarom geen.

Dezelfde uitvoering leest ook de CAFCA-voorraadgeschiedenis — alleen lezen, stap voor stap: ze vraagt per uitvoering nooit meer dan een vast aantal regels en gaat verder waar de vorige stopte, zodat de eerste uitvoeringen na de invoering alleen het oudste deel van de geschiedenis dekken (voor de huidige elf miljoen regels ongeveer twee dagen uurlijkse uitvoeringen). Tot ze is bijgewerkt kunnen [[label:magazijn.fields.last_counted]] en [[label:magazijn.fields.last_movement]] nog leeg zijn voor producten waarvan de geschiedenis nog niet gelezen is. Hierbij wordt nooit iets naar CAFCA geschreven.

### [[action:magazijn.actions.sync_now]] {#action-cafca-sync-page-sync_now}

Zet meteen een kopie van de producten in de wachtrij, in plaats van op het volgende uur te wachten. De knop is uitgeschakeld zolang een synchronisatie loopt; de pagina meldt wanneer ze bezig is. Laad de pagina na een minuut opnieuw om het resultaat in de lijst te zien.

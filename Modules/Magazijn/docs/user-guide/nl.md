---
module: Magazijn
title: Magazijnvoorraad
navigation_label: Magazijn
locale: nl
summary: Hoe het kantoor van Electro Bertels de getelde magazijnvoorraad volgt — de lijst en de geschiedenis van tellingen, de Excel-export, een telling corrigeren en de status van de CAFCA-synchronisatie.
filament: app/Filament/Bertels/Magazijn
---
## Overzicht {#overview}

De magazijniers tellen de voorraad met de app, door barcodes te scannen. In het onderdeel [[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]] van het Bertels-paneel volgt het kantoor die tellingen: je ziet wat er geteld is, door wie en wanneer, je downloadt de Excel, je corrigeert een telling en je controleert of de kopie van de producten uit CAFCA up-to-date is.

De producten komen uit CAFCA (alleen lezen) en worden elk uur tussen 6:00 en 19:00 gekopieerd. Wat je hier doet, wijzigt CAFCA niet, en de kopie wijzigt nooit een telling.

## Wie kan het gebruiken {#access}

Actieve gebruikers van Electro Bertels en super-admins die bij geen enkele organisatie horen. Super-admins van Claesen zien dit onderdeel niet, ook al kunnen ze het Bertels-paneel openen. Dit is dezelfde regel als in de magazijn-app. Wie toegang heeft, kan alles op deze schermen doen; er zijn geen aparte rechten om te corrigeren.

## De voorraadlijst {#stock-list}

[[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]] toont de actieve producten met [[label:magazijn.fields.barcode]], [[label:magazijn.fields.reference]], [[label:magazijn.fields.name]], [[label:magazijn.fields.location]], [[label:magazijn.fields.quantity]], [[label:magazijn.fields.counted_by]] en [[label:magazijn.fields.counted_at]]. Een product dat nooit geteld is, toont [[label:magazijn.stock.not_counted]]. Producten die in CAFCA niet meer actief zijn, staan niet in de lijst.

Zoeken kan op barcode, referentie, omschrijving en locatie. Filter op [[label:magazijn.filters.status]] ([[label:magazijn.filters.counted]] of [[label:magazijn.filters.pending]]) of op [[label:magazijn.fields.warehouse]].

## Eén product en zijn geschiedenis {#product-detail}

Open een product om alle gegevens te zien, ook de andere locaties, de huidige telling en, onder [[label:magazijn.history.heading]], elke telling ooit: de [[label:magazijn.history.previous]] en de [[label:magazijn.history.new]] hoeveelheid, de [[label:magazijn.history.user]] en [[label:magazijn.history.when]]. De geschiedenis kan niet worden gewijzigd of verwijderd. Ook de producten zelf kunnen hier niet worden aangemaakt, gewijzigd of verwijderd.

### [[action:magazijn.actions.export]] {#action-stock-export}

Downloadt hetzelfde Excel-bestand als de app. Het blad `Inventaris <jaar>` heeft een titel, de exportdatum en het aantal artikelen, en daarna één lijn per artikel met Magazijn, Positie, Artikelnummer, Barcode, Omschrijving, EP (prijs), Aantal (getelde hoeveelheid), Totaal (EP × Aantal), Eenheid, Geteld door en Geteld op. De lijnen zijn per magazijn gegroepeerd en op positie gesorteerd, met een subtotaal per magazijn en een eindtotaal onderaan; producten zonder magazijn staan laatst. De kopregel blijft zichtbaar en heeft filters. Niet-getelde producten (alleen bij de export van alle producten) en producten zonder prijs laten Aantal of Totaal leeg. De prijs is de kostprijs uit CAFCA en staat alleen in dit bestand. Het blad `Tellingen` toont elke telling en correctie, de nieuwste eerst, met de vorige en nieuwe hoeveelheid, het verschil en wie ze deed. Kies bij [[label:magazijn.export.scope]] tussen [[label:magazijn.export.counted]] en [[label:magazijn.export.all]]. Het bestand heet `bertels-voorraad-` gevolgd door de datum en het uur.

### [[action:magazijn.actions.correct_count]] {#action-stock-correct_count}

Gebruik dit als een telling fout is. Geef het nieuwe [[label:magazijn.fields.quantity]] in (0 tot 999999, tot 3 decimalen) en sla op. De correctie wordt als nieuwe telling op jouw naam bewaard; eerdere tellingen blijven in de geschiedenis.

Heeft iemand hetzelfde product geteld nadat je het venster opende, dan wordt niets opgeslagen en verschijnt een waarschuwing. Sluit het venster, bekijk de nieuwe telling en corrigeer ze opnieuw als dat nog nodig is. De knop staat op elke rij van de lijst en op de pagina van het product.

## CAFCA-synchronisatie {#cafca-sync}

[[nav:navigation.groups.magazijn > magazijn.sync.navigation_label]] toont de laatste 20 uitvoeringen van de kopie: de status ([[label:magazijn.sync.status.running]], [[label:magazijn.sync.status.ok]], [[label:magazijn.sync.status.partial]] of [[label:magazijn.sync.status.failed]]), wanneer ze startte en klaar was, hoeveel producten ze las en deactiveerde, en de fout als ze mislukte. Bij een uitvoering met status [[label:magazijn.sync.status.partial]] las ze verdacht weinig producten en deactiveerde ze er daarom geen.

### [[action:magazijn.actions.sync_now]] {#action-cafca-sync-page-sync_now}

Zet meteen een kopie van de producten in de wachtrij, in plaats van op het volgende uur te wachten. De knop is uitgeschakeld zolang een synchronisatie loopt; de pagina meldt wanneer ze bezig is. Laad de pagina na een minuut opnieuw om het resultaat in de lijst te zien.

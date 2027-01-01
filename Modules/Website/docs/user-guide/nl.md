---
module: Website
title: Website
navigation_label: Website
locale: nl
summary: Hoe je de publieke website bewerkt, nakijkt en publiceert — instellingen, projecten, media, mededelingen, pagina- en vertaalreview — en hoe je adviesaanvragen behandelt.
filament: app/Filament/Clusters/Website
---
## Overzicht {#overview}

Met de Website-schermen beheer je de publieke website: de instellingen, de projectgalerij, afbeeldingen, mededelingen, welke pagina's zoekmachines mogen tonen, welke vertalingen online gaan, en de adviesaanvragen die via de site binnenkomen.

Elk beheerpaneel beheert zijn eigen website. Het Claesen-paneel beheert de site van Claesen Verlichting, het Electro Bertels-paneel de site van Electro Bertels. Je ziet of wijzigt nooit de site van het andere bedrijf.

Waar je de schermen vindt:

- **Claesen-paneel:** de menugroep [[nav:navigation.groups.content_website]], met vier onderdelen: [[label:website.nav_groups.publishing]], [[label:website.nav_groups.content]], [[label:website.nav_groups.site_settings]] en [[label:website.nav_groups.inbox]]. Daaronder linkt [[nav:navigation.groups.content_website > navigation.apps.label]] naar de andere Claesen-apps: Safety Hub en de nieuwe Claesen-website (nog een demo); elke link opent in een nieuw tabblad.
- **Electro Bertels-paneel:** dezelfde menugroep [[nav:navigation.groups.content_website]], met dezelfde vier onderdelen: [[label:website.nav_groups.publishing]], [[label:website.nav_groups.content]], [[label:website.nav_groups.site_settings]] en [[label:website.nav_groups.inbox]]. Het menu kun je met de pijl naast het logo tot iconen inklappen; elke pagina toont dan haar eigen icoon en een tooltip, en een oranje stip markeert pagina's met iets openstaands. De inhoudspagina's (Home, About…) horen niet bij de site-editor van Electro Bertels en staan er niet in.

Kort samengevat: wijzig een [instelling](#site-settings) of een [project](#projects), sla op en [publiceer](#publishing). Bezoekers zien een wijziging pas nadat ze gepubliceerd is.

## Wie mag wat {#access}

In het Claesen-paneel kan elke gebruiker van het paneel de Website-schermen openen, behalve de rol technicus. In het Electro Bertels-paneel kunnen de leden van Electro Bertels dat. Deze handleiding volgt dezelfde regel.

Twee acties vragen daarbovenop een extra recht: [[action:website.consultation_requests.actions.export]] en [[action:website.consultation_requests.actions.erase]]. Een knop die je niet mag gebruiken, wordt niet getoond.

## Publiceren {#publishing}

De website is een aparte kopie die vanuit het platform opnieuw wordt opgebouwd. Iets hier wijzigen verandert de website nog niet:

1. **Opslaan.** Je wijziging wordt als concept bewaard. Bezoekers zien ze nog niet.
2. **Publiceren.** Je vraagt om de website opnieuw op te bouwen met de opgeslagen wijzigingen:
   - [[action:website.publication.actions.publish_section]] op een instellingenpagina publiceert alleen de instellingen van die pagina. Als ze niets zouden veranderen op de site, krijg je een melding dat er niets te publiceren is.
   - [[action:website.publication.actions.publish_now]] bouwt de hele site opnieuw op. De huidige versie blijft online tot de nieuwe klaar is.
3. **Controleren.** Een publicatie is een aanvraag: het opbouwen duurt even. Volg ze bij [[label:website.publication_history.label]], dat elke aanvraag toont, wie ze deed en of de website ze aanvaardde of ze mislukte.

Als publiceren op de server uitgeschakeld is, tonen beide knoppen een waarschuwing en wordt er niets verstuurd.

De schermen tonen hoeveel opgeslagen wijzigingen nog niet gepubliceerd zijn.

## Site-instellingen {#site-settings}

Zes pagina's bevatten de algemene informatie van de site: [[label:website.settings_sections.general.label]], [[label:website.settings_sections.contact.label]], [[label:website.settings_sections.address.label]], [[label:website.settings_sections.hours.label]], [[label:website.settings_sections.social.label]] en [[label:website.settings_sections.privacy.label]].

Ze werken allemaal op dezelfde manier. Zodra je een veld wijzigt, verschijnt onderaan een balk met [[action:website.settings_bar.discard]] en [[action:website.settings_bar.save_draft]]. Opslaan bewaart alleen de velden van die pagina, als concept. Publiceer daarna de pagina of de hele site, zoals beschreven in [Publiceren](#publishing).

### [[label:website.settings_sections.general.label]]: opslaan {#action-general-settings-page-save}

[[action:website.settings_bar.save_draft]] in de balk onderaan bewaart de algemene instellingen als concept. [[action:website.settings_bar.discard]] zet de laatst opgeslagen waarden terug.

### [[label:website.settings_sections.general.label]]: [[action:website.publication.actions.publish_section]] {#action-general-settings-page-publish_section}

Publiceert de opgeslagen algemene instellingen. Een bevestiging toont hoeveel wijzigingen er wachten.

### [[label:website.settings_sections.general.label]]: [[action:website.publication.actions.publish_now]] {#action-general-settings-page-publish_now}

Bouwt de hele site opnieuw op. Zie [Publiceren](#publishing).

### [[label:website.settings_sections.contact.label]]: opslaan {#action-contact-settings-page-save}

[[action:website.settings_bar.save_draft]] bewaart de contactinstellingen als concept; [[action:website.settings_bar.discard]] zet de laatst opgeslagen waarden terug.

### [[label:website.settings_sections.contact.label]]: [[action:website.publication.actions.publish_section]] {#action-contact-settings-page-publish_section}

Publiceert de opgeslagen contactinstellingen.

### [[label:website.settings_sections.contact.label]]: [[action:website.publication.actions.publish_now]] {#action-contact-settings-page-publish_now}

Bouwt de hele site opnieuw op.

### [[label:website.settings_sections.address.label]]: opslaan {#action-address-settings-page-save}

[[action:website.settings_bar.save_draft]] bewaart de adres- en kaartinstellingen als concept; [[action:website.settings_bar.discard]] zet de laatst opgeslagen waarden terug.

### [[label:website.settings_sections.address.label]]: [[action:website.publication.actions.publish_section]] {#action-address-settings-page-publish_section}

Publiceert de opgeslagen adres- en kaartinstellingen.

### [[label:website.settings_sections.address.label]]: [[action:website.publication.actions.publish_now]] {#action-address-settings-page-publish_now}

Bouwt de hele site opnieuw op.

### [[label:website.settings_sections.hours.label]]: opslaan {#action-opening-hours-settings-page-save}

[[action:website.settings_bar.save_draft]] bewaart de openingsuren als concept; [[action:website.settings_bar.discard]] zet de laatst opgeslagen waarden terug.

### [[label:website.settings_sections.hours.label]]: [[action:website.publication.actions.publish_section]] {#action-opening-hours-settings-page-publish_section}

Publiceert de opgeslagen openingsuren.

### [[label:website.settings_sections.hours.label]]: [[action:website.publication.actions.publish_now]] {#action-opening-hours-settings-page-publish_now}

Bouwt de hele site opnieuw op.

### [[label:website.settings_sections.social.label]]: opslaan {#action-social-links-settings-page-save}

[[action:website.settings_bar.save_draft]] bewaart de sociale links als concept; [[action:website.settings_bar.discard]] zet de laatst opgeslagen waarden terug.

### [[label:website.settings_sections.social.label]]: [[action:website.publication.actions.publish_section]] {#action-social-links-settings-page-publish_section}

Publiceert de opgeslagen sociale links.

### [[label:website.settings_sections.social.label]]: [[action:website.publication.actions.publish_now]] {#action-social-links-settings-page-publish_now}

Bouwt de hele site opnieuw op.

### [[label:website.settings_sections.privacy.label]]: opslaan {#action-privacy-consent-settings-page-save}

[[action:website.settings_bar.save_draft]] bewaart de privacy- en toestemmingsinstellingen als concept; [[action:website.settings_bar.discard]] zet de laatst opgeslagen waarden terug.

### [[label:website.settings_sections.privacy.label]]: [[action:website.publication.actions.publish_section]] {#action-privacy-consent-settings-page-publish_section}

Publiceert de opgeslagen privacy- en toestemmingsinstellingen.

### [[label:website.settings_sections.privacy.label]]: [[action:website.publication.actions.publish_now]] {#action-privacy-consent-settings-page-publish_now}

Bouwt de hele site opnieuw op.

## Websiteteksten {#website-copy}

Elke webpagina heeft een eigen editor onder **Content**. De pagina is verdeeld in secties en lijsten zoals de FAQ of de stappen zijn herhaalbare blokken: voeg items toe, verwijder ze of wijzig de volgorde met de knoppen.

- Schrijf elke tekst **één keer, in het Nederlands, Frans, Engels of Duits**. Bij het opslaan herkent de AI de taal, plaatst uw tekst daar en vertaalt de andere drie; die vertalingen wachten in **Translation review** voordat ze live gaan. Voor de andere talen wordt hier verder niets getoond.
- De schakelaar **Vertalingen controleren vóór publicatie** bepaalt of elke vertaling uw goedkeuring nodig heeft (aan, de standaard) of meteen gebruikt wordt zodra ze geschreven is.
- Sla op via de balk onderaan, of maak ongedaan om terug te gaan naar wat is opgeslagen. Bij het opslaan worden alleen gewijzigde velden geschreven, dus ongewijzigde tekst wordt niet opnieuw vertaald.
- De eerste tekst komt van de website zelf: ze is in het Nederlands geïmporteerd en de Franse, Engelse en Duitse versies staan eerst in **Translation review** tot u ze goedkeurt. Tot dan gebruikt de website haar eigen tekst (dezelfde tekst).
- Velden hebben een maximale lengte en accepteren alleen platte tekst (geen `<` of `>`); links beginnen met `http://` of `https://`.

### [[label:website.content.pages.home]]: [[action:website.publication.actions.publish_now]] {#action-home-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

### [[label:website.content.pages.over-ons]]: [[action:website.publication.actions.publish_now]] {#action-about-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

### [[label:website.content.pages.kennis]]: [[action:website.publication.actions.publish_now]] {#action-kennis-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

### [[label:website.content.pages.sectoren]]: [[action:website.publication.actions.publish_now]] {#action-sectoren-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

### [[label:website.content.pages.sector-sport]]: [[action:website.publication.actions.publish_now]] {#action-sector-sport-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

### [[label:website.content.pages.sector-stadions]]: [[action:website.publication.actions.publish_now]] {#action-sector-stadions-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

### [[label:website.content.pages.sector-industrie]]: [[action:website.publication.actions.publish_now]] {#action-sector-industrie-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

### [[label:website.content.pages.sector-publiek]]: [[action:website.publication.actions.publish_now]] {#action-sector-publiek-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

### [[label:website.content.pages.privacy]]: [[action:website.publication.actions.publish_now]] {#action-privacy-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

### [[label:website.content.pages.privacy]]: [[action:website.content.privacy.version_action]] {#action-privacy-content-page-legal_version}

Legt het versienummer en de ingangsdatum vast van het privacybeleid dat op de website staat. Het wijzigt alleen dat juridische gegeven, nooit de paginateksten.

### [[label:website.content.pages.ui]]: [[action:website.publication.actions.publish_now]] {#action-ui-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

### [[label:website.content.pages.notfound]]: [[action:website.publication.actions.publish_now]] {#action-not-found-content-page-publish_now}

Bouwt de hele site opnieuw op met de opgeslagen teksten van alle pagina's. Zie [Publiceren](#publishing).

## Projecten {#projects}

De projectgalerij op de website. Elk project heeft een titel (het webadres wordt ervan gemaakt), een categorie, de klant, de locatie en het jaar, een beschrijving, schakelaars voor gepubliceerd en uitgelicht, en een getal voor de plaats in de volgorde. Je kunt ook rijen in de lijst slepen om de volgorde te wijzigen.

Afbeeldingen: maximaal 10 MB en 8000 pixels per afbeelding. Eén uitgelichte afbeelding, plus een galerij en een detailgalerij die je kunt herschikken.

### [[action:filament-actions::create.single.label?label=website.projects.label]] {#action-project-create}

Vul het project in en sla op. Het komt op de website nadat je [publiceert](#publishing).

### [[action:filament-actions::edit.single.label]] {#action-project-edit}

Wijzig de tekst, schakelaars of afbeeldingen van een project, sla op en publiceer.

### [[action:filament-actions::delete.single.label]] {#action-project-delete}

Op de bewerkpagina van het project. Het verwijdert het project; publiceer om het van de website te halen.

### [[action:filament-actions::delete.multiple.label]] {#action-project-delete_bulk}

Selecteer projecten in de lijst en verwijder ze samen.

### [[action:website.publication.actions.publish_now]] {#action-project-publish_now}

Op de lijst en op de bewerkpagina. Bouwt de hele site opnieuw op, zie [Publiceren](#publishing).

## Mediaslots {#media-slots}

Een mediaslot is een vaste plaats op de website, zoals een kopafbeelding. Elk slot toont één afbeelding, gekozen uit de projectafbeeldingen van deze site of uit de eigen afbeeldingen van de site; de slotnaam moet er een zijn die de website gebruikt, dus vraag de webontwikkelaar voor je een naam typt die niet wordt voorgesteld.

Op de Claesen-website zijn dit de slots: het hoofdbeeld van de homepage (`home.hero`), de vier sectorbeelden (`home.sector.sport`, `home.sector.stadion`, `home.sector.industrie`, `home.sector.publiek`), de teamfoto op de pagina Over ons (`over-ons.team`), de vijf stappen van de methode (`home.method.studie`, `home.method.grond`, `home.method.mast`, `home.method.install`, `home.method.meting`), de elf klantlogo's op de homepage (`home.client.1` tot `home.client.11`) en het standaardbeeld dat getoond wordt wanneer een pagina gedeeld wordt (`seo.og-default`). Een wijziging verschijnt op de website nadat je publiceert.

### [[action:filament-actions::create.single.label?label=website.media_slots.label]] {#action-media-slot-create}

Kies een van de voorgestelde slotnamen of typ er een, en kies de afbeelding. Een naam kan maar één keer per site gebruikt worden.

### [[action:filament-actions::edit.single.label]] {#action-media-slot-edit}

Kies een andere afbeelding voor het slot.

### [[action:filament-actions::delete.single.label]] {#action-media-slot-delete}

Verwijdert het slot.

### [[action:website.publication.actions.publish_now]] {#action-media-slot-publish_now}

Bouwt de hele site opnieuw op, zie [Publiceren](#publishing).

## Mededelingen {#announcements}

Korte berichten voor de website, bijvoorbeeld een sluiting tijdens de feestdagen. Een mededeling is een **balk** (een regel tekst bovenaan elke pagina) of een **modal** (een venster met een titel, een optionele afbeelding en een knop, dat verschijnt zodra de bezoeker een ingesteld percentage van de pagina heeft gescrold). Ze is concept, gepubliceerd of gearchiveerd, en kan een optionele begin- en einddatum hebben. Bij meerdere mededelingen komt de hoogste prioriteit eerst. Opslaan of de afbeelding wijzigen zet de site op 'te publiceren': bezoekers zien de wijziging na de volgende publicatie.

### [[action:filament-actions::create.single.label?label=website.announcements.label]] {#action-announcement-create}

Kies balk of modal, schrijf het bericht en stel de status en eventueel de datums in. Een modal heeft daarnaast een titel, een afbeelding, een knoptekst met link (een pagina van de site zoals `/contact/`, of een volledig `https://`-adres; een link naar de site zelf wordt als paginapad opgeslagen) en het scrollpercentage waarop ze opent. Een balk toont alleen het bericht en, als je ze invult, dezelfde knop. Beide kunnen de link in een nieuw tabblad openen: zet de optie voor een nieuw tabblad naast de knoplink aan. De mededeling wordt bij het opslaan door AI vertaald naar de andere sitetalen; kies bij vertaling of een vertaling meteen live gaat (automatisch) of dat bezoekers de oorspronkelijke taal blijven zien tot je ze goedkeurt (eerst nakijken).

### [[action:filament-actions::edit.single.label]] {#action-announcement-edit}

Wijzig het type, de teksten, de afbeelding, de status of de datums.

### [[action:filament-actions::delete.single.label]] {#action-announcement-delete}

Verwijdert de mededeling. Wil je ze alleen verbergen, archiveer ze dan.

### [[action:website.publication.actions.publish_now]] {#action-announcement-publish_now}

Op de lijst en op de bewerkpagina. Bouwt de hele site opnieuw op zodat de mededelingen online komen, zie [Publiceren](#publishing).

## Pagina-publicaties {#page-publications}

[[label:website.page_publication_review.label]] bepaalt welke websitepagina's zoekmachines mogen tonen, en in welke taal. De tekst van de pagina's schrijven de webontwikkelaars, dus hier valt niets te bewerken: je kijkt pagina's na en zet ze aan of uit.

Een pagina gaat van concept naar nagekeken naar gepubliceerd. Elke stap bewaart wie ze zette en wanneer.

### [[action:website.page_publication_review.actions.approve]] {#action-page-publication-review-page-approve}

Markeert een pagina als nagekeken, nadat je ze gecontroleerd hebt. Getoond zolang de pagina niet nagekeken of gepubliceerd is.

### [[action:website.page_publication_review.actions.publish]] {#action-page-publication-review-page-publish}

Markeert een nagekeken pagina als een pagina die zoekmachines in die taal mogen tonen. Getoond voor nagekeken pagina's.

### [[action:website.page_publication_review.actions.retire]] {#action-page-publication-review-page-retire}

Zet een gepubliceerde pagina terug naar nagekeken, zodat zoekmachines ze niet meer tonen. Getoond voor gepubliceerde pagina's.

### [[action:website.publication.actions.publish_now]] {#action-page-publication-review-page-publish_now}

Bouwt de hele site opnieuw op zodat de paginawijzigingen bij de bezoekers komen, zie [Publiceren](#publishing).

## Vertaalreview {#translation-review}

Teksten die in één taal geschreven zijn, worden automatisch vertaald. [[label:website.translation_review.label]] toont die vertalingen, zodat iemand ze kan nakijken voor ze online gaan.

De tabel toont elke rij in de woorden van de editor, bijvoorbeeld "Home › Hero › Kicker", met de brontekst en het AI-voorstel naast elkaar (lange teksten worden ingekort; houd de muis erboven om ze volledig te lezen). Filter op pagina, sectie, taal of status. Na het opslaan van een pagina onder [Websiteteksten](#website-copy) biedt de bevestiging **Vertalingen nakijken** aan, dat dit scherm opent gefilterd op die pagina; u wordt nooit automatisch doorgestuurd en de link verschijnt alleen als een vertaalde tekst is gewijzigd.

### [[action:website.translation_review.actions.approve_selected]] {#action-translation-review-page-approve_selected_bulk}

Vink meerdere rijen aan, bijvoorbeeld alle Franse rijen van één pagina na het filteren, en keur ze in één keer goed. Dezelfde regels als bij **Goedkeuren**: rijen die al nagekeken of gepubliceerd zijn, of geen vertaling hebben, worden overgeslagen en de melding zegt hoeveel er zijn goedgekeurd en overgeslagen.

### [[action:website.translation_review.actions.edit]] {#action-translation-review-page-edit}

Verbeter een vertaling. Je verbetering wordt als concept bewaard en moet nog goedgekeurd worden.

### [[action:website.translation_review.actions.approve]] {#action-translation-review-page-approve}

Markeert een vertaling als nagekeken. Getoond zolang ze niet nagekeken of gepubliceerd is.

### [[action:website.translation_review.actions.publish]] {#action-translation-review-page-publish}

Laat een nagekeken vertaling online gaan. Getoond voor nagekeken vertalingen.

### [[action:website.translation_review.actions.retranslate]] {#action-translation-review-page-retranslate}

Vraagt een nieuwe automatische vertaling. Die vervangt de huidige, ook een goedgekeurde, en moet dus opnieuw goedgekeurd worden.

### [[action:website.publication.actions.publish_now]] {#action-translation-review-page-publish_now}

Bouwt de hele site opnieuw op, zie [Publiceren](#publishing).

## Adviesaanvragen {#consultation-requests}

[[label:website.consultation_requests.plural_label]] zijn de aanvragen die bezoekers via het websiteformulier sturen. Elke aanvraag heeft een status (nieuw, toegewezen, in behandeling, wacht op klant, afgesloten of spam), een prioriteit en de collega aan wie ze is toegewezen.

### [[action:filament-actions::create.single.label?label=website.consultation_requests.label]] {#action-consultation-request-create}

Voer een aanvraag in die op een andere manier binnenkwam, bijvoorbeeld telefonisch.

### [[action:filament-actions::edit.single.label]] {#action-consultation-request-edit}

Wijzig de status, prioriteit of toegewezen collega. Je kunt ook de naam, het e-mailadres, het telefoonnummer en het bedrijf verbeteren, bijvoorbeeld als de persoon erom vraagt. Het type, het projecttype en het bericht blijven zoals ze verstuurd werden.

### [[action:website.consultation_requests.actions.export]] {#action-consultation-request-export}

Downloadt alle aanvragen van deze site als CSV-bestand. Het vraagt het exportrecht en kan je vragen te bevestigen met je authenticator-app of e-mailcode. De beheerders krijgen een melding dat er een export gemaakt is.

### [[action:website.consultation_requests.actions.erase]] {#action-consultation-request-erase}

Verwijdert de persoonsgegevens van een aanvraag, als de persoon daarom vraagt volgens de AVG. Het vraagt het wisrecht en kan je vragen te bevestigen met je authenticator-app of e-mailcode. Het kan niet ongedaan gemaakt worden; daarna wordt de knop voor die aanvraag niet meer getoond.

### [[action:filament-actions::view.single.label]] {#action-consultation-request-activities-view}

In de geschiedenis van de aanvraag: opent één regel om ze te lezen. De geschiedenis kan niet gewijzigd worden.

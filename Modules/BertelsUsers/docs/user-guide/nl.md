---
module: BertelsUsers
title: Gebruikers Electro Bertels
navigation_label: Gebruikers Bertels
locale: nl
summary: Hoe superbeheerders de accounts van Electro Bertels aanmaken en beheren in het Bertels-paneel — interne en externe medewerkers, rollen, activatiemails en sessies.
---
## Overzicht {#overview}

Het Bertels-paneel heeft een eigen lijst met gebruikers: de mensen van Electro Bertels. Je vindt ze onder [[nav:navigation.groups.user_management > users/resource.plural_model_label]]. De lijst toont alleen gebruikers van de organisatie Electro Bertels; gebruikers van Claesen worden in het Claesen-paneel beheerd.

## Wie mag wat {#access}

Alleen een superbeheerder opent deze schermen en deze handleiding. Beheerders en andere gebruikers van Electro Bertels zien ze niet.

## Accounttypes en rollen {#account-types}

Het formulier voor een nieuwe gebruiker werkt zoals dat van het Claesen-paneel. Het [[label:users/resource.fields.account_type]] bepaalt hoe de gebruiker wordt toegevoegd:

- **Interne medewerker**: je kiest de persoon in de lijst [[label:users/resource.fields.employee]]. Die toont de actieve medewerkers van Electro Bertels (uit Cafca, met hun specialiteit als die bekend is) die nog niet aan een account gekoppeld zijn, ongeacht welk e-mailadres Cafca van hen heeft. De naam en het e-mailadres dat Cafca voor de persoon heeft, worden voor je ingevuld; je kunt het adres wijzigen. Met een bedrijfsadres (het domein onder het veld) meldt de gebruiker zich aan met Microsoft en krijgt geen activatiemail — dat is ook wat de magazijn-app nodig heeft. Met een ander adres (bijvoorbeeld een persoonlijk) wordt het een lokaal account dat een activatiemail krijgt; zo'n account kan de magazijn-app niet gebruiken. Het adres mag niet van een andere gebruiker zijn. Zodra het account bestaat, verdwijnt de persoon uit de lijst.

  Een interne gebruiker heeft geen medewerkerrecord in Cafca nodig: laat [[label:users/resource.fields.employee]] leeg en kies enkel de [[label:users/resource.fields.cafca_user]]. De naam en het e-mailadres komen dan uit CAFCASYSTEM (je kunt het adres nog wijzigen) en dezelfde adresregels gelden — een bedrijfsadres is een Microsoft-account zonder activatiemail, elk ander adres is een lokaal account dat er een krijgt. Je moet een medewerker, een CAFCA-gebruiker of beide kiezen; anders wordt het formulier geweigerd. De CAFCA-gebruiker moet actief zijn en niet aan een andere gebruiker gekoppeld, en een CAFCA-gebruiker zonder naam kan niet zonder medewerker worden gebruikt.

  Daaronder toont de lijst [[label:users/resource.fields.cafca_user]] (optioneel als een medewerker is gekozen) de actieve CAFCASYSTEM-gebruikers — de CAFCA-accounts die ondertekenen — als "naam · login · e-mail", zonder die al aan een andere gebruiker gekoppeld zijn. Komt de naam van de medewerker overeen met precies één van hen (volgorde, hoofdletters en accenten maken niet uit), dan is die al geselecteerd; anders blijft het veld leeg en kies je er een of laat je het leeg. De hulptekst toont beide e-mailadressen van de persoon (dat van de CAFCA-medewerker en dat van CAFCASYSTEM). Met een gekozen CAFCASYSTEM-gebruiker wordt het e-mailveld ingevuld met het bedrijfsadres ervan, anders met het adres van de medewerker; je kunt het nog wijzigen. De login van de gekozen gebruiker ondertekent de voorraadtellingen van de persoon wanneer ze naar CAFCA worden verstuurd: zonder gekoppelde, actieve login kan er niets worden verstuurd. Je kunt de koppeling later bij het bewerken van de gebruiker wijzigen of wissen; de gebruikerslijst toont ze in de kolom [[label:users/resource.fields.cafca_login]]. De lijst wordt bijgewerkt door de dagelijkse CAFCA-synchronisatie.
- **Externe medewerker (niet in Cafca)**: je typt de naam en een e-mailadres buiten het bedrijfsdomein. De gebruiker krijgt een activatiemail om een wachtwoord te kiezen.

Omdat het adres de soort bepaalt, kun je een e-mailadres niet van een bedrijfsadres naar een ander adres wijzigen, of omgekeerd. Om te wisselen maak je een nieuwe gebruiker aan.

Naast de bestaande rollen zijn er twee voor het magazijn en de werkvloer:

- **Verkoper**: een kantoorgebruiker van Electro Bertels. Zoals de andere kantoorrollen opent een verkoper het Bertels-paneel.
- **Magazijnier**: gebruikt alleen de Magazijn-app (daar aanmelden met Microsoft). Een gebruiker met enkel de rol magazijnier kan het Bertels-paneel en het Claesen-paneel niet openen en komt op de pagina "geen toegang" terecht. Geef een andere kantoorrol erbij als die persoon ook in het paneel moet werken.

## De gebruikers {#users}

### [[action:filament-actions::create.single.label?label=users/resource.model_label]] {#action-bertels-user-create}

Kies het [[label:users/resource.fields.account_type]]. Kies bij een interne medewerker de [[label:users/resource.fields.employee]] en/of de [[label:users/resource.fields.cafca_user]]; vul bij een externe medewerker de naam en het e-mailadres in. Vink daarna minstens één van de [[label:users/resource.fields.roles]] aan. Superbeheerder en klant worden nooit aangeboden. De gebruiker wordt toegevoegd aan Electro Bertels; een externe medewerker krijgt de activatiemail zodra het account bewaard is.

### [[action:filament-actions::edit.single.label]] {#action-bertels-user-edit}

Wijzig de naam of het e-mailadres (binnen dezelfde soort account), of zet [[label:users/resource.fields.is_active]] uit om het account te blokkeren zonder het te verwijderen. Rollen wijzig je met de knop hieronder.

### [[action:users/resource.actions.change_roles]] {#action-bertels-user-changeRoles}

Op de bewerkpagina: vink de rollen aan die de gebruiker moet hebben. Heb je tweestapsverificatie ingesteld, dan bevestig je eerst met je code. Superbeheerder en klant kun je hier niet toekennen.

### [[action:users/resource.actions.resend_activation]] {#action-bertels-user-resendActivationEmail}

Op de bewerkpagina van een actief lokaal account dat nog geen wachtwoord koos. Na je bevestiging krijgt de gebruiker een nieuwe link, 72 uur geldig; de vorige link werkt niet meer. Microsoft-accounts krijgen er nooit een.

### [[action:users/resource.actions.revoke_sessions]] {#action-bertels-user-revokeSessions}

Op de bewerkpagina: na je bevestiging wordt de gebruiker op elk toestel afgemeld en moet de gebruiker zich opnieuw aanmelden. Gebruik dit als een toestel verloren is of je een account verdenkt van misbruik. Om iemand buiten te houden, zet je ook [[label:users/resource.fields.is_active]] uit.

### [[action:filament-actions::delete.single.label]] {#action-bertels-user-delete}

Op de bewerkpagina: verwijdert de gebruiker na je bevestiging definitief. Wil je het account en zijn geschiedenis bewaren, zet dan [[label:users/resource.fields.is_active]] uit.

### [[action:filament-actions::delete.multiple.label]] {#action-bertels-user-delete_bulk}

Selecteer gebruikers in de lijst om ze na je bevestiging definitief te verwijderen.

## KNX-personeel {#knx-staff}

De mensen die in de KNX-app mogen werken (kantoor en veld) staan onder [[nav:navigation.groups.user_management > knx_staff.plural_model_label]]. Het onderdeel is er ook als de KNX-app nog uitstaat, zodat je het personeel vooraf kunt klaarzetten. Niemand wordt ooit verwijderd: om iemand de KNX-app te ontzeggen zet je [[label:knx_staff.fields.active]] uit.

Een persoon kan zonder account bestaan. Om iemand in de KNX-app te laten inloggen koppel je een Electro Bertels-account dat actief is, een wachtwoord heeft en bij Gebruikers de juiste rol heeft: `knx_office` voor het type kantoor, `knx_field` voor het type veld. Dit scherm wijzigt nooit rollen. Past de rol niet, dan mislukt het bewaren en zie je welke rol je eerst bij Gebruikers moet toekennen. Een account kan maar aan één persoon gekoppeld worden.

## Waarschuwingen {#knx-staff-warnings}

Twee situaties worden bewaard maar gemeld, omdat ze niets blokkeren:

- Het gekoppelde account heeft geen wachtwoord (een Microsoft-account). Het kan niet inloggen in de KNX-app, die alleen een wachtwoord accepteert.
- De gekoppelde [[label:knx_staff.fields.cafca_employee]] is inactief in CAFCA.

### [[action:filament-actions::create.single.label?label=knx_staff.model_label]] {#action-knx-staff-create}

Vul de [[label:knx_staff.fields.name]] in (de [[label:knx_staff.fields.initials]] worden voor je ingevuld en kun je aanpassen, maximaal 8 tekens), kies het [[label:knx_staff.fields.kind]] en eventueel de [[label:knx_staff.fields.knx_role]]. Kies eventueel het [[label:knx_staff.fields.user]] en de [[label:knx_staff.fields.cafca_employee]]; een CAFCA-medewerker kan maar aan één persoon gekoppeld worden. De persoon wordt toegevoegd aan Electro Bertels.

### [[action:filament-actions::edit.single.label]] {#action-knx-staff-edit}

Wijzig een van de velden, of zet [[label:knx_staff.fields.active]] uit om de toegang tot de KNX-app te stoppen zonder de persoon of zijn geschiedenis te verwijderen.

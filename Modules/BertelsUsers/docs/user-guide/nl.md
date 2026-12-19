---
module: BertelsUsers
title: Gebruikers Electro Bertels
navigation_label: Gebruikers Bertels
locale: nl
summary: Hoe superbeheerders de accounts van Electro Bertels aanmaken en beheren in het Bertels-paneel — Microsoft- of lokale accounts, rollen, activatiemails en sessies.
---
## Overzicht {#overview}

Het Bertels-paneel heeft een eigen lijst met gebruikers: de mensen van Electro Bertels. Je vindt ze onder [[nav:navigation.groups.user_management > users/resource.plural_model_label]]. De lijst toont alleen gebruikers van de organisatie Electro Bertels; gebruikers van Claesen worden in het Claesen-paneel beheerd.

## Wie mag wat {#access}

Alleen een superbeheerder opent deze schermen en deze handleiding. Beheerders en andere gebruikers van Electro Bertels zien ze niet.

## Microsoft- of lokaal account {#account-types}

Elke nieuwe gebruiker is een van twee soorten, en het e-mailadres beslist welke:

- Een **Microsoft-account** heeft een bedrijfsadres (het domein staat onder het e-mailveld). De gebruiker meldt zich aan met Microsoft en krijgt nooit een activatiemail.
- Een **lokaal account** heeft een ander adres. De gebruiker krijgt een activatiemail om een wachtwoord te kiezen.

Omdat het adres de soort bepaalt, kun je een e-mailadres niet van een bedrijfsadres naar een ander adres wijzigen, of omgekeerd. Om te wisselen maak je een nieuwe gebruiker aan.

## De gebruikers {#users}

### [[action:filament-actions::create.single.label?label=users/resource.model_label]] {#action-bertels-user-create}

Kies het [[label:users/resource.fields.account_type]], vul de [[label:users/resource.fields.name]] en het [[label:users/resource.fields.email]] in, en vink minstens één van de [[label:users/resource.fields.roles]] aan. Superbeheerder en klant worden nooit aangeboden. De gebruiker wordt toegevoegd aan Electro Bertels; een lokaal account krijgt de activatiemail zodra het bewaard is.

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

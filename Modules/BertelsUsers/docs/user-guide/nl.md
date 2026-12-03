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

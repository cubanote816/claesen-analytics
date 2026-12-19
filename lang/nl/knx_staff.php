<?php

return [
    'model_label' => 'KNX-medewerker',
    'plural_model_label' => 'KNX-personeel',
    'fields' => [
        'name' => 'Naam',
        'initials' => 'Initialen',
        'initials_hint' => 'Wordt ingevuld vanuit de naam; je kunt ze aanpassen (max. 8 tekens).',
        'kind' => 'Type',
        'knx_role' => 'KNX-rol',
        'active' => 'Actief',
        'active_hint' => 'Zet uit om deze persoon de KNX-app te ontzeggen. Niemand wordt ooit verwijderd.',
        'user' => 'Gekoppeld account',
        'user_hint' => 'Optioneel. Alleen een actief Electro Bertels-account met de juiste KNX-rol (knx_office voor kantoor, knx_field voor veld) kan gekoppeld worden; rollen ken je toe bij Gebruikers.',
        'cafca_employee' => 'CAFCA-medewerker',
        'cafca_employee_hint' => 'Optioneel. Kies dezelfde persoon in CAFCA; een CAFCA-medewerker kan maar aan één persoon gekoppeld zijn.',
        'email' => 'E-mail van het account',
    ],
    'kinds' => [
        'office' => 'Kantoor',
        'field' => 'Veld',
    ],
    'roles' => [
        'lead' => 'Projectleider',
        'planner' => 'Planner',
        'technician' => 'Technieker',
        'admin' => 'Beheerder',
    ],
    'errors' => [
        'name' => 'Een naam is verplicht.',
        'kind' => 'Kies kantoor of veld.',
        'knx_role' => 'Ongeldige KNX-rol.',
        'initials' => 'Initialen zijn verplicht en maximaal 8 tekens.',
        'user_other_organization' => 'Dit account hoort niet bij Electro Bertels.',
        'user_already_linked' => 'Dit account is al gekoppeld aan een andere KNX-persoon.',
        'user_role_mismatch' => 'Dit account heeft de rol :role niet. Ken die eerst toe bij Gebruikers, of kies een ander type.',
        'cafca_unknown' => 'Deze CAFCA-medewerker bestaat niet.',
        'cafca_already_linked' => 'Deze CAFCA-medewerker is al gekoppeld aan een andere KNX-persoon.',
    ],
    'warnings' => [
        'no_password' => 'Dit account heeft geen wachtwoord (Microsoft-account): het kan niet inloggen in de KNX-app, die alleen een wachtwoord accepteert.',
        'no_password_title' => 'Opgeslagen, maar dit account kan niet inloggen in de KNX-app',
        'no_password_short' => 'Geen wachtwoord: kan niet inloggen in KNX',
        'cafca_inactive' => 'Deze medewerker is inactief in CAFCA. Je kunt hem of haar toch koppelen.',
        'cafca_inactive_title' => 'Opgeslagen, maar deze medewerker is inactief in CAFCA',
        'cafca_inactive_short' => 'Inactief in CAFCA',
    ],
];

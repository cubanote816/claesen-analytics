<?php

return [
    'model_label' => 'KNX-Mitarbeiter',
    'plural_model_label' => 'KNX-Personal',
    'fields' => [
        'name' => 'Name',
        'initials' => 'Initialen',
        'initials_hint' => 'Werden aus dem Namen übernommen; Sie können sie ändern (max. 8 Zeichen).',
        'kind' => 'Typ',
        'knx_role' => 'KNX-Rolle',
        'active' => 'Aktiv',
        'active_hint' => 'Ausschalten, damit diese Person die KNX-App nicht mehr nutzen kann. Niemand wird je gelöscht.',
        'user' => 'Verknüpftes Konto',
        'user_hint' => 'Optional. Nur ein aktives Electro-Bertels-Konto mit der passenden KNX-Rolle (knx_office für Büro, knx_field für Außendienst) kann verknüpft werden; Rollen werden unter Benutzer zugewiesen.',
        'cafca_employee' => 'CAFCA-Mitarbeiter',
        'cafca_employee_hint' => 'Optional. Wählen Sie dieselbe Person in CAFCA; ein CAFCA-Mitarbeiter kann nur mit einer Person verknüpft werden.',
        'email' => 'E-Mail des Kontos',
    ],
    'kinds' => [
        'office' => 'Büro',
        'field' => 'Außendienst',
    ],
    'roles' => [
        'lead' => 'Projektleiter',
        'planner' => 'Planer',
        'technician' => 'Techniker',
        'admin' => 'Administrator',
    ],
    'errors' => [
        'name' => 'Ein Name ist erforderlich.',
        'kind' => 'Wählen Sie Büro oder Außendienst.',
        'knx_role' => 'Ungültige KNX-Rolle.',
        'initials' => 'Initialen sind erforderlich, höchstens 8 Zeichen.',
        'user_other_organization' => 'Dieses Konto gehört nicht zu Electro Bertels.',
        'user_already_linked' => 'Dieses Konto ist bereits mit einer anderen KNX-Person verknüpft.',
        'user_role_mismatch' => 'Dieses Konto hat die Rolle :role nicht. Weisen Sie sie zuerst unter Benutzer zu oder wählen Sie einen anderen Typ.',
        'cafca_unknown' => 'Dieser CAFCA-Mitarbeiter existiert nicht.',
        'cafca_already_linked' => 'Dieser CAFCA-Mitarbeiter ist bereits mit einer anderen KNX-Person verknüpft.',
    ],
    'warnings' => [
        'no_password' => 'Dieses Konto hat kein Passwort (Microsoft-Konto): Es kann sich nicht in der KNX-App anmelden, die nur ein Passwort akzeptiert.',
        'no_password_title' => 'Gespeichert, aber dieses Konto kann sich nicht in der KNX-App anmelden',
        'no_password_short' => 'Kein Passwort: KNX-Anmeldung nicht möglich',
        'cafca_inactive' => 'Dieser Mitarbeiter ist in CAFCA inaktiv. Sie können ihn trotzdem verknüpfen.',
        'cafca_inactive_title' => 'Gespeichert, aber dieser Mitarbeiter ist in CAFCA inaktiv',
        'cafca_inactive_short' => 'In CAFCA inaktiv',
    ],
];

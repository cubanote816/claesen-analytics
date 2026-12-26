<?php

return [
    'model_label' => 'Membre du personnel KNX',
    'plural_model_label' => 'Personnel KNX',
    'fields' => [
        'name' => 'Nom',
        'initials' => 'Initiales',
        'initials_hint' => 'Remplies à partir du nom ; vous pouvez les modifier (8 caractères maximum).',
        'kind' => 'Type',
        'knx_role' => 'Rôle KNX',
        'active' => 'Actif',
        'active_hint' => 'Désactivez pour retirer à cette personne l\'accès à l\'app KNX. Personne n\'est jamais supprimé.',
        'user' => 'Compte lié',
        'user_hint' => 'Facultatif. Seul un compte Electro Bertels actif avec le bon rôle KNX (knx_office pour le bureau, knx_field pour le terrain) peut être lié ; les rôles s\'attribuent dans Utilisateurs.',
        'cafca_employee' => 'Employé CAFCA',
        'cafca_employee_hint' => 'Facultatif. Choisissez la même personne dans CAFCA ; un employé CAFCA ne peut être lié qu\'à une seule personne.',
        'email' => 'E-mail du compte',
    ],
    'kinds' => [
        'office' => 'Bureau',
        'field' => 'Terrain',
    ],
    'roles' => [
        'lead' => 'Chef de projet',
        'planner' => 'Planificateur',
        'technician' => 'Technicien',
        'admin' => 'Administrateur',
    ],
    'errors' => [
        'name' => 'Un nom est obligatoire.',
        'kind' => 'Choisissez bureau ou terrain.',
        'knx_role' => 'Rôle KNX invalide.',
        'initials' => 'Les initiales sont obligatoires, 8 caractères au maximum.',
        'user_other_organization' => 'Ce compte n\'appartient pas à Electro Bertels.',
        'user_already_linked' => 'Ce compte est déjà lié à une autre personne KNX.',
        'user_role_mismatch' => 'Ce compte n\'a pas le rôle :role. Attribuez-le d\'abord dans Utilisateurs, ou choisissez un autre type.',
        'cafca_unknown' => 'Cet employé CAFCA n\'existe pas.',
        'cafca_already_linked' => 'Cet employé CAFCA est déjà lié à une autre personne KNX.',
    ],
    'warnings' => [
        'no_password' => 'Ce compte n\'a pas de mot de passe (compte Microsoft) : il ne peut pas se connecter à l\'app KNX, qui n\'accepte qu\'un mot de passe.',
        'no_password_title' => 'Enregistré, mais ce compte ne peut pas se connecter à l\'app KNX',
        'no_password_short' => 'Pas de mot de passe : connexion KNX impossible',
        'cafca_inactive' => 'Cet employé est inactif dans CAFCA. Vous pouvez quand même le lier.',
        'cafca_inactive_title' => 'Enregistré, mais cet employé est inactif dans CAFCA',
        'cafca_inactive_short' => 'Inactif dans CAFCA',
    ],
];

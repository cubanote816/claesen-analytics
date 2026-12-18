<?php

return [
    'model_label' => 'KNX staff member',
    'plural_model_label' => 'KNX staff',
    'fields' => [
        'name' => 'Name',
        'initials' => 'Initials',
        'initials_hint' => 'Filled in from the name; you can change them (max. 8 characters).',
        'kind' => 'Type',
        'knx_role' => 'KNX role',
        'active' => 'Active',
        'active_hint' => 'Switch off to stop this person using the KNX app. Nobody is ever deleted.',
        'user' => 'Linked account',
        'user_hint' => 'Optional. Only an active Electro Bertels account with the matching KNX role (knx_office for office, knx_field for field) can be linked; roles are assigned in Users.',
        'cafca_employee' => 'CAFCA employee',
        'cafca_employee_hint' => 'Optional. Choose the same person in CAFCA; one CAFCA employee can be linked to one person only.',
        'email' => 'Account email',
    ],
    'kinds' => [
        'office' => 'Office',
        'field' => 'Field',
    ],
    'roles' => [
        'lead' => 'Lead',
        'planner' => 'Planner',
        'technician' => 'Technician',
        'admin' => 'Admin',
    ],
    'errors' => [
        'name' => 'A name is required.',
        'kind' => 'Choose office or field.',
        'knx_role' => 'Invalid KNX role.',
        'initials' => 'Initials are required and at most 8 characters.',
        'user_other_organization' => 'This account does not belong to Electro Bertels.',
        'user_already_linked' => 'This account is already linked to another KNX person.',
        'user_role_mismatch' => 'This account does not have the :role role. Assign it in Users first, or choose another type.',
        'cafca_unknown' => 'This CAFCA employee does not exist.',
        'cafca_already_linked' => 'This CAFCA employee is already linked to another KNX person.',
    ],
    'warnings' => [
        'no_password' => 'This account has no password (Microsoft account): it cannot sign in to the KNX app, which only accepts a password.',
        'no_password_title' => 'Saved, but this account cannot sign in to the KNX app',
        'no_password_short' => 'No password: cannot sign in to KNX',
        'cafca_inactive' => 'This employee is inactive in CAFCA. You can still link them.',
        'cafca_inactive_title' => 'Saved, but this employee is inactive in CAFCA',
        'cafca_inactive_short' => 'Inactive in CAFCA',
    ],
];

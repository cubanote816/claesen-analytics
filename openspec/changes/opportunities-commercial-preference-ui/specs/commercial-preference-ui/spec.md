# CommercialPreference backoffice UI (CLA-415 / OPP-009)

Adds a Filament resource so super_admin/admin can declare and edit
geography-country business rules without a seeder or raw SQL. It adds no
`ProcurementCategory`/segment UI, no `ScoringParameter` edit UI, no hard
delete, and no change to `Scoring/**`. It depends on CLA-410
(`CommercialPreference`) and CLA-417/418 (the live read path and the
Filament RBAC pattern this resource reuses).

## Requirements

### Requirement P1: Only super_admin/admin can access or edit preferences

The system MUST restrict `CommercialPreferenceResource` navigation, direct
URL access, and every create/edit action to users holding the
`super_admin` or `admin` role.

#### Scenario: Allowed roles can access

- GIVEN a user with role `super_admin` or `admin`
- WHEN they navigate to `CommercialPreferenceResource` or call `canAccess()`
- THEN access SHALL be granted

#### Scenario: Other roles and anonymous users are denied

- GIVEN a user with any other role, or no authenticated user
- WHEN they attempt to access `CommercialPreferenceResource`
- THEN access SHALL be denied

### Requirement P2: Only the geography-country dimension is exposed

The system MUST create every preference through this UI with dimension
`geography_country` and value type `iso_country_code`. It MUST NOT offer
`procurement_category` as a creatable option.

#### Scenario: The form never produces a non-geography preference

- GIVEN an admin submits the create form
- WHEN the row is persisted
- THEN its dimension SHALL be `geography_country`
- AND its value type SHALL be `iso_country_code`

### Requirement P3: A preference is never hard-deleted

The system MUST NOT offer a delete action for any `CommercialPreference`
row. Removing a rule from effect MUST be done by archiving it
(`is_active = false`, `archived_at` set), and re-declaring the same rule
MUST reactivate the existing row rather than create a new one.

#### Scenario: No delete action exists

- GIVEN the CommercialPreference list or edit page
- WHEN an admin views available actions
- THEN no delete action SHALL be offered

#### Scenario: Reactivating an archived rule edits the same row

- GIVEN an archived preference row for a given declaration
- WHEN an admin re-declares the same scope/country/disposition
- THEN the existing row SHALL be reactivated
- AND no second row SHALL be created for that declaration

### Requirement P4: Every create or edit is audited

The system MUST record which user created a preference and which user most
recently updated it, in a form that survives that user later being
deleted.

#### Scenario: Creation records the actor

- GIVEN an admin creates a new preference
- WHEN the row is persisted
- THEN it SHALL record that admin as both creator and last editor

#### Scenario: An edit updates only the editor record

- GIVEN an existing preference created by one admin
- WHEN a different admin edits it
- THEN the last-editor record SHALL change to the second admin
- AND the original creator record SHALL remain unchanged

### Requirement P5: New rules are inactive by default and never fabricated

The system MUST default a new preference to inactive unless the admin
explicitly activates it, and MUST NOT ship any seeder or automatic process
that creates or activates a preference on its own.

#### Scenario: A newly created rule defaults to inactive

- GIVEN an admin submits the create form without toggling activation
- WHEN the row is persisted
- THEN it SHALL be inactive

### Requirement P6: Invalid or duplicate declarations are rejected clearly

The system MUST reject a malformed country value or a duplicate
declaration with a specific, field-level error before any database write,
and MUST NOT allow a raw database error to reach the user.

#### Scenario: A malformed country code is rejected

- GIVEN an admin submits a country value that is not exactly two letters
- WHEN the form is submitted
- THEN the submission SHALL be rejected with a field-level error
- AND no row SHALL be created

#### Scenario: A duplicate declaration is rejected

- GIVEN a preference already declared for a given scope, country, and
  disposition, active or archived
- WHEN an admin attempts to declare the same combination as a new row
- THEN the submission SHALL be rejected with a field-level error
  referencing the existing declaration

### Requirement P7: Declared rules stay separate from learned preferences

The system MUST present preferences managed through this UI only as
explicitly declared business rules, and MUST NOT present, merge, or infer
them from any AI-learned preference mechanism.

#### Scenario: The UI never conflates declared and learned preferences

- GIVEN the CommercialPreference list and forms
- WHEN they are rendered
- THEN they SHALL reference only explicitly declared rules
- AND SHALL NOT reference or incorporate any learned-preference data

# Capability Registry — Verification and Initial Seed (CLA-411 / OPP-002)

This specification extends the CLA-410 `CapabilityRegistryEntry` foundation. It
adds an evidence/verification axis and defines a one-time, idempotent seed from
Claesen's reviewed technical profile. It changes no other Opportunities table
and adds no operational surface.

## Requirements

### Requirement: Independent verification axis

`CapabilityRegistryEntry` MUST record a verification status independent of its
lifecycle status. The verification status MUST be one of `VERIFIED`,
`PARTIALLY_VERIFIED`, `UNKNOWN`, or `NOT_AVAILABLE`, enforced by a database
allow-list constraint, and MUST default to `UNKNOWN`. The existing lifecycle
`status` (`draft`/`active`/`inactive`) column, enum, and constraint MUST remain
unchanged.

#### Scenario: Verification status defaults to unknown

- GIVEN a capability entry created without an explicit verification status
- WHEN it is persisted
- THEN its verification status SHALL be `UNKNOWN`
- AND its lifecycle status SHALL keep the CLA-410 default (`draft`)

#### Scenario: Verification status is limited to known values

- GIVEN a capability entry
- WHEN a verification status outside the allow-list is written directly to the database
- THEN the database SHALL reject the row

#### Scenario: Lifecycle status is unaffected

- GIVEN the CLA-410 lifecycle status behavior and tests
- WHEN the verification axis is added
- THEN lifecycle status values, its constraint, and its enum SHALL be unchanged

### Requirement: Evidence citation and evidence rule

`CapabilityRegistryEntry` MUST provide a nullable `evidence_ref` citation. A
database constraint MUST require `evidence_ref` to be present when the
verification status is `VERIFIED` or `PARTIALLY_VERIFIED`, and MUST require it
to be absent when the verification status is `UNKNOWN` or `NOT_AVAILABLE`. An
unproven capability MUST NOT be recorded as `VERIFIED` or `PARTIALLY_VERIFIED`.

#### Scenario: Verified capability requires evidence

- GIVEN a capability entry with verification status `VERIFIED`
- WHEN it is persisted without an `evidence_ref`
- THEN the database SHALL reject the row

#### Scenario: Partially verified capability requires evidence

- GIVEN a capability entry with verification status `PARTIALLY_VERIFIED`
- WHEN it is persisted without an `evidence_ref`
- THEN the database SHALL reject the row

#### Scenario: Unknown capability carries no evidence

- GIVEN a capability entry with verification status `UNKNOWN` or `NOT_AVAILABLE`
- WHEN it is persisted with a non-null `evidence_ref`
- THEN the database SHALL reject the row

#### Scenario: Verified capability with a citation is accepted

- GIVEN a capability entry with verification status `VERIFIED`
- AND a non-null `evidence_ref` citing the source document and section
- WHEN it is persisted
- THEN the row SHALL be accepted

### Requirement: Idempotent initial seed from the technical profile

An explicitly-invoked seeder MUST populate capability entries from the reviewed
`Claesen_perfil.docx` content. It MUST use `updateOrCreate` keyed by `key` so
repeated runs produce the same rows without duplication. Capabilities the
profile states explicitly MUST be seeded as `VERIFIED` with an `evidence_ref`
citing the relevant profile section. Capabilities required by the wider project
but not confirmed by the profile MUST be seeded as `UNKNOWN` with a null
`evidence_ref`.

#### Scenario: Seed records verified capabilities with citations

- GIVEN the seeder runs against an empty registry
- WHEN it completes
- THEN sports-field lighting, LED retrofit, lighting engineering, electrical
  installations, masts/structures, control systems, commissioning, maintenance,
  turnkey delivery, and BE/NL/DE reach SHALL each be `VERIFIED`
- AND each SHALL have a non-null `evidence_ref` citing the profile

#### Scenario: Seed records unproven capabilities as unknown

- GIVEN the seeder runs
- WHEN it completes
- THEN VCA* certification, financial capacity, comparable-reference count, and
  insurance policies SHALL each be `UNKNOWN`
- AND each SHALL have a null `evidence_ref`

#### Scenario: Seeding is idempotent

- GIVEN the seeder has run once
- WHEN it runs again
- THEN the number of capability entries SHALL be unchanged
- AND no duplicate `key` SHALL exist

#### Scenario: No unproven capability is verified

- GIVEN the seeded registry
- WHEN entries are inspected
- THEN no entry for a certification, financial figure, reference count, or
  insurance policy SHALL have verification status `VERIFIED` or
  `PARTIALLY_VERIFIED`

### Requirement: Seed is not automatic and adds no operational surface

The seeder MUST NOT run during module boot, during `migrate`, or from the
default application `DatabaseSeeder`. Adding this change MUST NOT introduce any
route, Filament resource, command, job, mailable, notification, scheduled task,
connector, or external-service call, and MUST NOT read or write CAFCA/SQL Server.

#### Scenario: Enabling the module seeds nothing

- GIVEN the Opportunities module is enabled and its migrations run
- WHEN the capability registry is inspected without invoking the seeder
- THEN zero capability entries SHALL exist

#### Scenario: No operational surface is added

- GIVEN this change is applied
- WHEN the module's registered surfaces are inspected
- THEN it SHALL contribute zero routes, Filament resources, commands, jobs,
  mailables, notifications, or scheduled tasks

### Requirement: Reversible owned migration

The additive migration MUST affect only `opportunities_capability_registry_entries`
and MUST define a dependency-safe rollback that removes `verification_status`,
`evidence_ref`, and their constraints, restoring the CLA-410 schema. Applying
and reversing it MUST leave unrelated schema and data unchanged.

#### Scenario: Apply and reverse the migration

- GIVEN an isolated test database with the CLA-410 schema present
- WHEN the migration is applied and then reversed
- THEN only the two new columns and their constraints SHALL be added and removed
- AND unrelated module schema and data SHALL remain unchanged

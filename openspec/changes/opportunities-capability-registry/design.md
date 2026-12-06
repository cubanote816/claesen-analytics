# CLA-411 — Design: Capability Registry Verification and Seed

## Context

CLA-410 delivered `opportunities_capability_registry_entries` with columns
`key`, `name`, `description`, `status` (lifecycle enum `draft`/`active`/
`inactive`), `archived_at`, timestamps, and a unique `key`. This change adds a
verification axis and an initial seed, without disturbing the lifecycle axis.

Confirmed product decisions (2026-09-13):
- Add a **separate** `verification_status` axis plus `evidence_ref`; keep the
  lifecycle `status` intact.
- Populate via an **idempotent seeder** (`updateOrCreate`), not a data migration.
- `evidence_ref` is a **citation string**; both `VERIFIED` and
  `PARTIALLY_VERIFIED` require it; `UNKNOWN`/`NOT_AVAILABLE` forbid it.

## Schema change

One additive migration on `opportunities_capability_registry_entries`:

```
verification_status  VARCHAR(24) NOT NULL DEFAULT 'UNKNOWN'
evidence_ref         VARCHAR(500) NULL
```

Two CHECK constraints (named, under MySQL's 64-char identifier limit):

- `opportunities_capability_verification_allowed`:
  `verification_status IN ('VERIFIED','PARTIALLY_VERIFIED','UNKNOWN','NOT_AVAILABLE')`
- `opportunities_capability_evidence_rule`:
  ```
  (verification_status IN ('VERIFIED','PARTIALLY_VERIFIED') AND evidence_ref IS NOT NULL)
  OR
  (verification_status IN ('UNKNOWN','NOT_AVAILABLE') AND evidence_ref IS NULL)
  ```

`down()` drops both constraints, then both columns. No other table is touched;
`users`, FK checks, and CAFCA/SQL Server are untouched. This mirrors the
DDL-safe, reversible pattern proven by CLA-410's `MigrationOwnershipTest`.

MySQL note: unlike CLA-410's `DigestRecipient` (error 3823, CHECK forbidden on a
column governed by `ON DELETE SET NULL`), `evidence_ref` has no foreign key, so
a CHECK on it is legal. The evidence rule is therefore enforced in the database,
not only in the model.

## Enum

New backed enum `Modules/Opportunities/Enums/CapabilityVerificationStatus`:

```php
enum CapabilityVerificationStatus: string
{
    case Verified = 'VERIFIED';
    case PartiallyVerified = 'PARTIALLY_VERIFIED';
    case Unknown = 'UNKNOWN';
    case NotAvailable = 'NOT_AVAILABLE';
}
```

The existing `CapabilityStatus` (lifecycle) enum is not modified.

## Model

`CapabilityRegistryEntry` gains `verification_status` and `evidence_ref` in
`$fillable` and a cast `verification_status => CapabilityVerificationStatus`.
The database CHECK is the backstop; a light model guard MAY normalize obvious
misuse (e.g. clearing `evidence_ref` when status is `UNKNOWN`) but the spec is
satisfied by the DB constraint alone, so model logic stays minimal.

## Seeder

`Modules/Opportunities/database/seeders/OpportunityCapabilityRegistrySeeder.php`:

- Declares a static array of capability rows: `key`, `name`, optional
  `description`, `verification_status`, `evidence_ref`.
- Persists each with `updateOrCreate(['key' => …], […])` so re-runs are
  idempotent and never duplicate a `key`.
- Registered nowhere automatic: not in `OpportunitiesServiceProvider::boot()`,
  not in any migration, not in the root `Database\Seeders\DatabaseSeeder`. It is
  invoked explicitly (`php artisan db:seed --class=…`) or by tests.

### Seed content (transcribed from the reviewed profile, not parsed)

`VERIFIED`, each with `evidence_ref` citing a profile section
(`Claesen_perfil.docx#<Section>`):

| key | Profile section |
|---|---|
| `sports_field_lighting` | Sports Lighting |
| `stadium_complex_lighting` | Sports Lighting |
| `led_modernization_retrofit` | LED Modernization and Retrofit |
| `outdoor_site_lighting` | Outdoor and Industrial Lighting |
| `industrial_logistics_lighting` | Outdoor and Industrial Lighting |
| `floodlighting_systems` | What We Do |
| `lighting_masts_structures` | Lighting Masts and Structures |
| `electrical_panels_distribution` | Associated Electrical Installations |
| `cabling_connections` | Associated Electrical Installations |
| `lighting_control_systems` | Associated Electrical Installations |
| `lighting_engineering` | Lighting Engineering |
| `testing_commissioning` | How We Approach a Project |
| `maintenance_renovation` | Maintenance and Operational Continuity |
| `turnkey_delivery` | Turnkey Projects |
| `geographic_reach_be_nl_de` | Geographic Scope |

`UNKNOWN`, each with null `evidence_ref` (project needs them, profile is silent):

| key | Why unknown |
|---|---|
| `vca_certification` | Not mentioned in the profile |
| `financial_capacity` | No turnover/capacity figures in the profile |
| `comparable_references_count` | No client references in the profile |
| `insurance_policies` | No insurance information in the profile |

Exact `name`/`description` strings are finalized during implementation; keys and
statuses above are the contract. No `PARTIALLY_VERIFIED` or `NOT_AVAILABLE` rows
are seeded initially; both states exist for future evidence-driven updates.

## Testing

Strict TDD on isolated MySQL 8.4 (`./vendor/bin/sail artisan test`), serial:

- `CapabilityVerificationTest` (model/DB contract): default `UNKNOWN`;
  allow-list rejection via raw insert; evidence rule accept/reject for each of
  the four states (raw insert to bypass casts); lifecycle status untouched.
- `CapabilityRegistrySeedTest`: seeder produces the expected `VERIFIED` set each
  with evidence; the `UNKNOWN` set each with null evidence; idempotency (run
  twice, count stable, no duplicate key); no certification/financial/reference/
  insurance key is `VERIFIED`/`PARTIALLY_VERIFIED`; enabling the module without
  invoking the seeder leaves zero entries.
- Extend the existing `MigrationOwnershipTest` (or add a focused reversibility
  check) so the new migration's apply/reverse is covered and unrelated schema
  survives.
- Re-run CLA-410's `DeclarativeConfigurationTest` unchanged to prove the
  lifecycle axis and prior constraints still hold.

## Tradeoffs

| Decision | Alternative | Why chosen |
|---|---|---|
| Separate verification axis | Repurpose lifecycle `status` | Preserves CLA-410 semantics/tests; the two concepts are orthogonal. |
| DB CHECK for the evidence rule | Model validation only | A raw insert must not be able to create a `VERIFIED` row without evidence; the DB is the backstop. |
| Idempotent seeder | Data migration | Re-runnable, separates data from schema, matches fase0 §2.4. |
| Transcribe profile into code | Parse `.docx` at runtime | Keeps the module inert; no parsing/file surface; content is reviewed and version-controlled. |
| Evidence required for VERIFIED and PARTIALLY_VERIFIED | Only VERIFIED | PARTIALLY_VERIFIED still asserts partial reality and must cite its basis. |

## Rollout and rollback

Additive, reversible migration; explicit idempotent seeder. Rollback reverses
the migration to the exact CLA-410 schema. No ingestion, scoring, delivery, or
CAFCA mutation is introduced, so rollback needs no external compensation.

## Acceptance traceability

| Spec requirement | Mechanism |
|---|---|
| Independent verification axis | New column + allow-list CHECK + enum; lifecycle untouched |
| Evidence citation and rule | `evidence_ref` column + evidence CHECK; tests via raw insert |
| Idempotent initial seed | `updateOrCreate` seeder + seed-content tests |
| Not automatic / no surface | Seeder unregistered; inertness assertions reused from CLA-410 |
| Reversible owned migration | Additive migration `down()` + reversibility test |

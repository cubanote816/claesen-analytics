# CLA-411 — Seed the Initial Capability Registry (OPP-002)

## Proposal

Extend the inert `CapabilityRegistryEntry` foundation from CLA-410 with an
evidence/verification dimension, and populate it once from Claesen's official
technical profile (`docs/oportunities/Claesen_perfil.docx`). Capabilities the
profile states explicitly are recorded as `VERIFIED` with a citation; everything
the future system needs but the profile does not confirm is recorded as
`UNKNOWN` without evidence. No scoring, matching, UI, or evaluation is added.

This proposal authorizes planning only. Application implementation requires a
later apply authorization and a delivery-budget decision.

## Problem

CLA-410 built `opportunities_capability_registry_entries` with a lifecycle
`status` (`draft`/`active`/`inactive`) but **no way to record how confident we
are that a capability is real, nor the evidence backing it**. OPP-002 needs a
verification axis (`VERIFIED`/`PARTIALLY_VERIFIED`/`UNKNOWN`/`NOT_AVAILABLE`) and
an `evidence_ref` pointer so that later scoring (OPP-006/CLA-417) can apply the
project's hard rule (§10): never treat an unproven capability as available.

Without this, the first real capability data would have to overload the
lifecycle status, conflating "is this entry in use" with "is this capability
verified", and no evidence trail would exist to audit a `VERIFIED` claim.

The source profile is a commercial/marketing document, not formal evidence
(no certifications, client references, or insurance policies). The registry
must reflect that honestly rather than inflating unproven capabilities.

## Objectives

1. Add an independent verification axis to `CapabilityRegistryEntry` without
   changing the existing lifecycle `status` semantics from CLA-410.
2. Add a nullable `evidence_ref` citation column.
3. Enforce that `VERIFIED` and `PARTIALLY_VERIFIED` entries always carry an
   `evidence_ref`, and that `UNKNOWN`/`NOT_AVAILABLE` carry none.
4. Provide an idempotent, explicitly-invoked seeder that records Claesen's
   capabilities from the technical profile with correct verification status.
5. Keep the module inert: the seeder never runs at boot, on migrate, or in the
   default `DatabaseSeeder`; no scoring, matching, UI, or delivery is added.

## Scope

### Schema delta on `opportunities_capability_registry_entries`

| Column | Type | Rule |
|---|---|---|
| `verification_status` | string(24), CHECK allow-list | `VERIFIED`/`PARTIALLY_VERIFIED`/`UNKNOWN`/`NOT_AVAILABLE`, default `UNKNOWN` |
| `evidence_ref` | string(500), nullable | Source citation, e.g. `Claesen_perfil.docx#Sports Lighting` |

Database CHECK: `evidence_ref` MUST be non-null when `verification_status` is
`VERIFIED` or `PARTIALLY_VERIFIED`, and MUST be null when it is `UNKNOWN` or
`NOT_AVAILABLE`. The existing `status` (`draft`/`active`/`inactive`) lifecycle
column, its CHECK, and its enum are left untouched.

### Seeder

`OpportunityCapabilityRegistrySeeder` populates entries with `updateOrCreate`
keyed by `key`, so re-running never duplicates. It is registered nowhere
automatic: not in `boot()`, not in migrations, not in the root `DatabaseSeeder`.
It is invoked explicitly (`db:seed --class=...`) or exercised by tests.

### Seed content (from the profile)

- `VERIFIED` (profile states explicitly): sports-field lighting, stadium/complex
  lighting, LED modernization/retrofit, outdoor/site lighting, industrial &
  logistics lighting, floodlighting, lighting masts & support structures,
  electrical panels & power distribution, cabling & connections, lighting
  control/management systems, testing/commissioning/optimization,
  maintenance/repair/renovation, lighting engineering (studies/calculations/
  simulations), turnkey delivery, geographic reach BE/NL/DE.
- `UNKNOWN` (needed later but not in the profile): VCA* certification, financial
  capacity/turnover, count of comparable references, insurance policies.

Exact keys, names, and citations belong in specification/design.

## Capability deltas

### ADDED: Capability verification and evidence

`CapabilityRegistryEntry` can record a verification status and an evidence
citation independently from its lifecycle status, with a database-enforced
evidence rule.

### ADDED: Initial capability seed

The system can populate its capability registry once, idempotently, from
Claesen's technical profile, honestly separating verified capabilities from
unknown ones.

## Non-goals

- Any scoring, matching, ranking, or evaluation of capabilities against notices.
- Any UI, Filament resource, API, command, job, mail, notification, or schedule.
- Parsing the `.docx` at runtime; the seed content is transcribed into code from
  the reviewed profile, not extracted live.
- Enriching capabilities from external sources (web, registries, certifications).
- Changing the lifecycle `status` axis, its enum, or any other CLA-410 table.
- Promoting any `UNKNOWN` capability to `VERIFIED` without a real evidence_ref.
- CAFCA/ERP reads or writes.

## Acceptance outcomes

1. `verification_status` and `evidence_ref` columns exist with the allow-list
   and evidence CHECK constraints; the migration is reversible.
2. A `VERIFIED` or `PARTIALLY_VERIFIED` row without `evidence_ref` is rejected by
   the database; an `UNKNOWN`/`NOT_AVAILABLE` row with `evidence_ref` is rejected.
3. The existing lifecycle `status` behavior and CLA-410 tests remain unchanged.
4. Running the seeder twice yields the same rows (idempotent, no duplicates).
5. After seeding, every `VERIFIED` entry has a non-null `evidence_ref`; capabilities
   the profile does not confirm are `UNKNOWN` with null `evidence_ref`.
6. No capability is seeded as `VERIFIED` for certifications, financial capacity,
   references, or insurance (profile does not confirm them).
7. The seeder is not registered to run automatically anywhere; enabling the
   module or running `migrate` seeds zero capabilities.
8. No route, Filament resource, command, job, mail, notification, schedule, or
   external call is added.

## Measurable success

- **2** new columns with **2** database constraints (allow-list + evidence rule).
- **0** capabilities seeded automatically at boot/migrate/default-seed.
- **0** `VERIFIED` capabilities lacking `evidence_ref`.
- **0** changes to the lifecycle `status` enum/column/CHECK.
- Foundation tests from CLA-410 still pass unchanged.

## Dependencies

- CLA-410 Opportunities foundation (Done) — provides the table and model.
- Reviewed `docs/oportunities/Claesen_perfil.docx` (committed) as the evidence
  source for `VERIFIED` capabilities.
- Laravel 13 / PHP 8.4, local MySQL 8.4.

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| Overloading lifecycle status with verification meaning. | Add a separate `verification_status` axis; leave `status` untouched. |
| A marketing profile inflates unproven capabilities to VERIFIED. | Only transcribe capabilities the profile states explicitly; everything else is UNKNOWN with null evidence. |
| Evidence rule bypassed by raw insert. | Enforce with a database CHECK, not only model validation. |
| Seeder runs accidentally and pollutes environments. | Register it nowhere automatic; invoke explicitly; test asserts zero auto-seed. |
| Re-running the seeder duplicates rows. | `updateOrCreate` keyed by `key`. |

## Rollback

Reverse the single additive migration (drops `verification_status` and
`evidence_ref` and their constraints), restoring the CLA-410 schema exactly.
Because the seeder is explicit and idempotent, rollback needs no data
compensation beyond the standard export/retention decision if rows were entered.

## Alternatives considered

| Alternative | Decision |
|---|---|
| Repurpose the existing `status` enum for verification. | Rejected; rewrites CLA-410 semantics and tests, conflates two axes. |
| Seed via a data migration. | Rejected; mixes data with schema and is less re-runnable than an idempotent seeder. |
| Parse the `.docx` at runtime. | Rejected; adds a parsing surface to an inert module; transcribe reviewed content into the seeder instead. |
| Require evidence only for VERIFIED. | Rejected; PARTIALLY_VERIFIED also asserts partial reality and must cite its basis. |

## Delivery and review gate

The change is small (one additive migration, one enum, model/factory updates,
one seeder, focused tests). It is expected to stay within the 400-line review
budget, but the actual changed-line count is confirmed before commit.

## References

- Linear ticket **CLA-411** (OPP-002), child of the Opportunities initiative.
- `docs/oportunities/fase0-opportunities-module.md` §2.4 (Capability Registry).
- `docs/oportunities/Claesen_perfil.docx` (evidence source).
- CLA-410 `openspec/changes/opportunities-foundation/` (foundation this extends).

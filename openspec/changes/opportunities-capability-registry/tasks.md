# CLA-411 — Implementation Task Plan (OPP-002)

Converts the approved design into strict-TDD slices. This plan does **not**
authorize apply, code changes, command execution, commits, pull requests,
deployment, or Linear updates.

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | 300–450 additions across roughly 8–10 files |
| 400-line budget risk | Low–Medium |
| Chained PRs recommended | No (single cohesive slice likely) |
| Delivery strategy | ask-on-risk |
| Chain strategy | pending |

If the cohesive slice exceeds 400 changed lines, report actual additions plus
deletions rather than splitting tests from the behavior they prove.

## Scope Guardrails

- Change only `opportunities_capability_registry_entries` (additive columns +
  constraints), the capability enum/model/factory, one seeder, and focused tests.
- Do not modify the lifecycle `status` enum/column/CHECK or any other CLA-410
  table, model, or migration except to extend the reversibility test.
- Register the seeder nowhere automatic (not boot, not migrate, not root
  `DatabaseSeeder`).
- Do not add routes, Filament, commands, jobs, mail, notifications, schedules,
  connectors, AI, or `.docx` parsing.
- Do not touch `Modules/Cafca/**`, `Modules/Analytics/**`, root `composer.json`,
  lockfiles, `.env*`, or unrelated working-tree changes.
- Local MySQL connection only; no SQL Server.

## Verification Command Policy

- Focused RED/GREEN loops: `./vendor/bin/sail artisan test <single-test-path>`
  on the isolated MySQL 8.4 test database, run serially.
- Broader module check after slices:
  `./vendor/bin/sail artisan test --testsuite=Modules --filter=Opportunities`.
- `composer test` (full suite) only after explicit separate authorization.

## Acceptance Keys

| Key | Requirement |
|---|---|
| C1 | Independent verification axis (default UNKNOWN, allow-list, lifecycle untouched) |
| C2 | Evidence citation and evidence rule (VERIFIED/PARTIALLY need it; UNKNOWN/NOT_AVAILABLE forbid it) |
| C3 | Idempotent initial seed from the reviewed profile |
| C4 | Seed is not automatic and adds no operational surface |
| C5 | Reversible owned migration |

## Work Unit 1 — Verification axis and evidence rule

**Dependency:** CLA-410 (Done). **Finish boundary:** the two columns and their
constraints exist and are proven; the lifecycle axis is unchanged. **Rollback
boundary:** reverse the additive migration to the exact CLA-410 schema.

- [ ] **RED — verification/evidence contracts.** Add
  `Modules/Opportunities/tests/Feature/CapabilityVerificationTest.php` with
  failing cases: default `UNKNOWN`; allow-list rejection (raw insert); evidence
  rule reject for `VERIFIED`/`PARTIALLY_VERIFIED` without `evidence_ref` and for
  `UNKNOWN`/`NOT_AVAILABLE` with `evidence_ref`; accept a `VERIFIED` row with a
  citation; assert lifecycle `status` default and behavior unchanged. Focused
  verification: `sail artisan test .../CapabilityVerificationTest.php`.
  Trace: C1, C2, C5. <!-- sdd-owner: implementation -->
- [ ] **GREEN — migration, enum, model.** Add the additive migration
  (`verification_status` + `evidence_ref` + two named CHECKs) with a reversible
  `down()`; add `Enums/CapabilityVerificationStatus`; extend
  `CapabilityRegistryEntry` (`$fillable`, cast). Focused verification: rerun the
  RED test to GREEN. Trace: C1, C2, C5. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — edge cases.** Prove each of the four verification states
  against the evidence rule via raw insert (bypassing casts), and that a valid
  `PARTIALLY_VERIFIED` row with evidence is accepted. Trace: C1, C2.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — keep axis minimal.** Review only the migration, enum, model,
  and factory; ensure factory default is `UNKNOWN`/null evidence; no lifecycle
  change; named constraints under MySQL limits. Trace: C1, C2.
  <!-- sdd-owner: implementation -->

## Work Unit 2 — Idempotent capability seed

**Dependency:** Work Unit 1. **Finish boundary:** the seeder populates the
reviewed capabilities with correct verification/evidence, idempotently, and is
registered nowhere automatic. **Rollback boundary:** remove the seeder file; no
schema impact.

- [ ] **RED — seed contract.** Add
  `Modules/Opportunities/tests/Feature/CapabilityRegistrySeedTest.php` with
  failing cases: the expected `VERIFIED` key set each with non-null evidence;
  the expected `UNKNOWN` key set each with null evidence; idempotency (run twice,
  count stable, no duplicate `key`); no certification/financial/reference/
  insurance key is `VERIFIED`/`PARTIALLY_VERIFIED`; enabling the module without
  invoking the seeder yields zero entries. Trace: C3, C4.
  <!-- sdd-owner: implementation -->
- [ ] **GREEN — seeder.** Add
  `database/seeders/OpportunityCapabilityRegistrySeeder.php` transcribing the
  reviewed profile content (design table) with `updateOrCreate` keyed by `key`.
  Register it nowhere automatic. Focused verification: rerun the RED test to
  GREEN. Trace: C3, C4. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — idempotency and honesty.** Prove a second run mutates no
  counts and creates no duplicate, and that seeded content contains none of the
  real reviewer names and no inflated certification/financial capability.
  Trace: C3, C4. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — declarative seed only.** Review only the seeder and its test;
  ensure it holds data only (no evaluation, matching, or side effects) and stays
  out of boot/migrate/root DatabaseSeeder. Trace: C3, C4.
  <!-- sdd-owner: implementation -->

## Work Unit 3 — Reversibility and cross-slice verification

**Dependency:** Work Units 1–2. **Finish boundary:** the new migration's
apply/reverse is covered, unrelated data survives, and the full Opportunities
suite is green including unchanged CLA-410 tests. **Rollback boundary:**
documentation is independently revertible.

- [ ] **RED/GREEN — reversibility.** Extend
  `MigrationOwnershipTest` (or add a focused check) so applying and reversing the
  new migration is asserted and a sentinel table/data survives. Trace: C5.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — serial cross-slice run.** Only after apply authorization,
  run `sail artisan test --testsuite=Modules --filter=Opportunities` serially;
  capture counts; prove CLA-410 `DeclarativeConfigurationTest` still passes
  unchanged alongside the new tests. Trace: C1–C5.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — docs with tested facts only.** Update
  `docs/opportunities-foundation.md` (capability registry now has a verification
  axis + seed), `docs/ai/context-map.md`, and `handoff.md` with verified facts.
  Do not claim deployment or operational capability. Trace: C1–C5.
  <!-- sdd-owner: implementation -->

## Human-Controlled Gates (Not Implementation Tasks)

1. **Before apply:** obtain explicit implementation authorization; confirm the
   delivery strategy and review-budget handling.
2. **Before each commit:** present the focused diff and test-gate evidence for
   human technical GO; keep tests with the behavior they prove.
3. **Before full suite:** explicitly authorize `composer test` (clears config
   cache); do not run it concurrently with DB tests.
4. **After commit, if authorized:** report the hash and wait for explicit GO
   before any Linear transition. No push, merge, deploy, or Linear write is
   authorized by this plan.

## Acceptance Traceability Summary

| Work unit | Coverage |
|---|---|
| 1 | C1, C2, C5 |
| 2 | C3, C4 |
| 3 | C1–C5, reversibility and cross-slice inertness |

## Explicit Non-authorization

No task is approved to start by the existence of this file. No tests, database
operations, commits, Linear writes, or application-code edits were performed
while creating this plan.

# CLA-413 — Implementation Task Plan (OPP-004)

Converts the approved design into strict-TDD slices. This plan does **not**
authorize apply, code changes, command execution, commits, pull requests,
deployment, or Linear updates.

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | 400–600 additions across client, mapper, job, fixtures, tests |
| 400-line budget risk | Medium–High |
| Chained PRs recommended | Possible, decide against actual diff |
| Delivery strategy | ask-on-risk |
| Chain strategy | pending |

## Scope Guardrails

- Add exactly: `TenderNedClient`, `TenderNedRecordMapper`,
  `FetchTenderNedNoticesJob`, a CPV-suffix normalization helper, recorded
  fixtures, and focused tests.
- Reuse `TedCpvScope::CODES` unchanged; do not create a second CPV list.
- Do not modify any CLA-410 migration, schema, or column.
- Do not add a raw-payload column/table, a scheduler entry, a route, a
  Filament resource, or any automatic dispatch of the job.
- Do not implement the Atom feed or the XML API path (explicit non-goals).
- Do not implement `OpportunityLot`/`OpportunityLotRevision` population from
  `tender.lots[]` (explicit non-goal for this proposal).
- No live network call in any automated test; fixtures only.
- Do not touch `Modules/Cafca/**`, `Modules/Analytics/**`, root `composer.json`
  (unless a PSR-4 mapping is separately authorized, matching prior work
  units), lockfiles, `.env*`, or unrelated working-tree changes.

## Verification Command Policy

- Focused RED/GREEN loops: `./vendor/bin/sail artisan test <single-test-path>`
  on the isolated MySQL 8.4 test database, run serially.
- Broader module check after slices:
  `./vendor/bin/sail artisan test --testsuite=Modules --filter=Opportunities`.
- `composer test` (full suite) only after explicit separate authorization.

## Acceptance Keys

| Key | Requirement |
|---|---|
| N1 | Year-scoped OCDS dataset download |
| N2 | CPV scope match tolerates the check-digit suffix |
| N3 | Direct mapping into foundation entities, no raw payload |
| N4 | Unknown values stay unknown, never fabricated or zero |
| N5 | Idempotent ingestion |
| N6 | Queued but never scheduled/auto-dispatched |
| N7 | A single malformed record does not lose the batch |
| N8 | Tests never call the live dataset download |

## Work Unit 1 — TenderNed client and CPV normalization

**Dependency:** CLA-412 (Done, provides `TedCpvScope`). **Finish boundary:**
the client downloads and decodes a year's file entirely against fixtures, and
CPV suffix matching is proven. **Rollback boundary:** remove the client and
its tests; no schema impact.

- [ ] **RED — client and CPV normalization contracts.** Add
  `Modules/Opportunities/tests/Feature/TenderNedClientTest.php` with failing
  cases: fetching a recorded gzip fixture yields the expected decoded
  records; a suffixed CPV code (`"45316110-9"`) matches the shared scope; an
  unsuffixed or non-matching code behaves correctly. Trace: N1, N2, N8.
  <!-- sdd-owner: implementation -->
- [ ] **GREEN — TenderNedClient and fixtures.** Add
  `Modules/Opportunities/Services/TenderNedClient.php` and a recorded gzip
  fixture (a small trimmed excerpt of the verified 2016 download) under
  `Modules/Opportunities/tests/Fixtures/tenderned/`. Add the CPV-suffix
  normalization helper reusing `TedCpvScope::CODES`. Trace: N1, N2, N8.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — non-matching and malformed CPV values.** Prove a
  classification id outside the scope does not match, and a missing
  `classification.id` is handled without throwing. Trace: N2.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — client stays download-only.** Confirm no mapping/persistence
  logic lives in the client. Trace: N1. <!-- sdd-owner: implementation -->

## Work Unit 2 — Record mapper and idempotent persistence

**Dependency:** Work Unit 1. **Finish boundary:** a fixture record maps
correctly into `Opportunity`/`OpportunityNotice`/`Buyer` with unknowns
preserved and re-processing idempotent. **Rollback boundary:** remove the
mapper and its tests; no schema impact.

- [ ] **RED — mapper contracts.** Add
  `Modules/Opportunities/tests/Feature/TenderNedRecordMapperTest.php` with
  failing cases per `design.md`'s field mapping table: full record with award
  maps to one `Opportunity`/`OpportunityNotice`/`Buyer` with the award's
  value; a record without an award/value leaves value fields null; a record
  without a `buyer`-role party leaves the notice's buyer null and creates no
  `Buyer`; `evidence_locator` populated and bounded; re-processing the same
  fixture does not duplicate; mutating a mapped notice still raises
  `LogicException`. Trace: N3, N4, N5. <!-- sdd-owner: implementation -->
- [ ] **GREEN — TenderNedRecordMapper.** Add
  `Modules/Opportunities/Services/TenderNedRecordMapper.php` per the mapping
  table. Trace: N3, N4, N5. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — schema honesty.** Reuse/extend the CLA-412 pattern:
  assert no raw-payload column/table exists for this connector's writes
  either. Trace: N3. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — mapper stays declarative.** Remove any unused OCDS fields
  not in the design's mapping table; keep the status mapping closed. Trace:
  N3, N4. <!-- sdd-owner: implementation -->

## Work Unit 3 — Queued job and cross-slice verification

**Dependency:** Work Units 1–2. **Finish boundary:** the job performs the real
fetch-and-map work end to end against fixtures for a given year, is
dispatchable, resilient to one malformed record, and provably absent from any
automatic trigger. **Rollback boundary:** remove the job and its test; no
schema impact.

- [ ] **RED — job contracts.** Add
  `Modules/Opportunities/tests/Feature/FetchTenderNedNoticesJobTest.php` with
  failing cases: dispatching the job for a year with a faked client/fixture
  set ingests the expected records; a malformed record among valid ones does
  not lose the batch; the job does not appear on `schedule:list`; no
  boot-time/provider code dispatches it. Trace: N6, N7.
  <!-- sdd-owner: implementation -->
- [ ] **GREEN — FetchTenderNedNoticesJob.** Add
  `Modules/Opportunities/Jobs/FetchTenderNedNoticesJob.php` (`ShouldQueue`,
  takes a `year`), orchestrating the client + CPV filter + mapper with a
  per-record DB transaction. Register it nowhere automatic. Trace: N6, N7.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — cross-slice run.** Run
  `sail artisan test --testsuite=Modules --filter=Opportunities` serially;
  confirm all CLA-410/411/412 tests remain green alongside the new connector
  tests. Trace: N1–N8. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — docs with tested facts only.** Update
  `docs/opportunities-foundation.md`, `docs/ai/context-map.md`, and
  `handoff.md` with the connector's verified scope and explicit non-goals
  (Atom feed, XML API, lots). Trace: N1–N8. <!-- sdd-owner: implementation -->

## Human-Controlled Gates (Not Implementation Tasks)

1. **Before apply:** obtain explicit implementation authorization; resolve
   the review-budget risk under `ask-on-risk`.
2. **Before each commit:** present the focused diff and test-gate evidence
   for human technical GO.
3. **Before full suite:** explicitly authorize `composer test`.
4. **After commit, if authorized:** report the hash and wait for explicit GO
   before any Linear transition, before manually dispatching the job against
   the real dataset, and before any scheduler registration.

## Acceptance Traceability Summary

| Work unit | Coverage |
|---|---|
| 1 | N1, N2, N8 |
| 2 | N3, N4, N5 |
| 3 | N6, N7, plus cross-slice N1–N8 |

## Explicit Non-authorization

No task is approved to start by the existence of this file. No tests,
downloads, database operations, commits, Linear writes, or application-code
edits were performed while creating this plan.

# CLA-412 — Implementation Task Plan (OPP-003)

Converts the approved design into strict-TDD slices. This plan does **not**
authorize apply, code changes, command execution, commits, pull requests,
deployment, or Linear updates.

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | 500–750 additions across client, mapper, CPV scope, job, fixtures, tests |
| 400-line budget risk | High (fixture JSON adds real weight) |
| Chained PRs recommended | Likely — split fixtures/client from mapper/job |
| Delivery strategy | ask-on-risk |
| Chain strategy | pending |

Decision needed before apply: yes. If a cohesive slice exceeds 400 changed
lines, report actual additions plus deletions rather than compressing fixture
data or separating tests from the behavior they prove.

## Scope Guardrails

- Add exactly: `TedClient`, `TedCpvScope`, `TedNoticeMapper`,
  `FetchTedNoticesJob`, recorded fixtures, and focused tests.
- Do not modify any CLA-410 migration, schema, or column. This connector reads
  and writes only through existing Eloquent models.
- Do not add a raw-payload column/table, a scheduler entry, a route, a
  Filament resource, or any automatic dispatch of the job.
- Do not implement TenderNed, BOSA, or NRW connectors (separate tickets).
- Do not implement scoring, matching, or capability comparison.
- No live network call in any automated test; `Http::fake()` against recorded
  fixtures only.
- Do not touch `Modules/Cafca/**`, `Modules/Analytics/**`, root `composer.json`
  (unless a PSR-4 mapping is separately authorized, as in prior Opportunities
  work units), lockfiles, `.env*`, or unrelated working-tree changes.

## Verification Command Policy

- Focused RED/GREEN loops: `./vendor/bin/sail artisan test <single-test-path>`
  on the isolated MySQL 8.4 test database, run serially.
- Broader module check after slices:
  `./vendor/bin/sail artisan test --testsuite=Modules --filter=Opportunities`.
- `composer test` (full suite) only after explicit separate authorization.

## Acceptance Keys

| Key | Requirement |
|---|---|
| T1 | Bounded-backoff TED search client |
| T2 | CPV scope excludes the wrong mast family |
| T3 | Direct mapping into foundation entities, no raw payload |
| T4 | Unknown values stay unknown, never fabricated or zero |
| T5 | Idempotent ingestion |
| T6 | Job queued but never scheduled/auto-dispatched |
| T7 | Tests never call the live TED API |

## Work Unit 1 — TED search client and CPV scope

**Dependency:** CLA-410 (Done). **Finish boundary:** the client issues the
documented request shape and handles success/backoff/bounded-failure entirely
against fixtures. **Rollback boundary:** remove the client, scope constant,
and their tests; no schema impact.

- [ ] **RED — client contracts.** Add `Modules/Opportunities/tests/Feature/TedClientTest.php`
  with failing cases: successful search returns decoded notices; a `429`
  fixture followed by a success fixture results in a retry then a returned
  result; a fixture that fails on every attempt raises after the bounded
  retry count; a `4xx` other than `429` fails immediately without retry; the
  request body sent matches the documented shape (query/fields/limit/scope).
  All via `Http::fake()`. Trace: T1, T7. <!-- sdd-owner: implementation -->
- [ ] **GREEN — TedClient and fixtures.** Add
  `Modules/Opportunities/Services/TedClient.php` and the recorded fixtures
  under `Modules/Opportunities/tests/Fixtures/ted/`. Trace: T1, T7.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — CPV scope.** Add `Modules/Opportunities/Support/TedCpvScope.php`
  with the verified code list from `design.md`; add a test asserting
  `34991000` is absent and `34928510` is present in the built query. Trace: T2.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — client stays HTTP-only.** Review `TedClient` to confirm it
  contains no mapping/persistence logic; confirm backoff constants are named
  and bounded. Trace: T1. <!-- sdd-owner: implementation -->

## Work Unit 2 — Notice mapper and idempotent persistence

**Dependency:** Work Unit 1. **Finish boundary:** a fixture maps correctly
into `Opportunity`/`OpportunityNotice`/`Buyer`/`OpportunityLot` with unknowns
preserved and re-processing idempotent. **Rollback boundary:** remove the
mapper and its tests; no schema impact (foundation tables/columns untouched).

- [ ] **RED — mapper contracts.** Add
  `Modules/Opportunities/tests/Feature/TedNoticeMapperTest.php` with failing
  cases: a full fixture maps to exactly one `Opportunity`/`OpportunityNotice`/
  `Buyer`; a fixture without `total-value` leaves `value_amount`/`value_currency`
  null; a fixture without `buyer-identifier` leaves the notice's buyer null and
  creates no `Buyer` row; a fixture with an unrecognized notice type maps to
  `normalized_status = unknown`; `evidence_locator` is populated and bounded;
  re-processing the same fixture does not duplicate the `Opportunity` or the
  `OpportunityNotice`; attempting to mutate a mapped `OpportunityNotice`
  directly still raises `LogicException` (CLA-410's guard). Focused
  verification: `sail artisan test .../TedNoticeMapperTest.php`. Trace: T3, T4,
  T5. <!-- sdd-owner: implementation -->
- [ ] **GREEN — TedNoticeMapper.** Add
  `Modules/Opportunities/Services/TedNoticeMapper.php` per the field mapping
  table in `design.md`, using `firstOrCreate`/existence checks keyed on the
  CLA-410 unique constraints. Trace: T3, T4, T5. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — schema honesty.** Add a test asserting no column or table
  in the Opportunities schema holds a raw JSON blob of the notice (inspect
  `information_schema.COLUMNS` for a `json`/long-text column outside the
  already-known bounded fields). Trace: T3. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — mapper stays declarative.** Review the mapper for dead
  branches, remove any unused eForms fields not in the design's mapping table,
  keep the status mapping closed and explicit. Trace: T3, T4.
  <!-- sdd-owner: implementation -->

## Work Unit 3 — Queued job and inertness boundary

**Dependency:** Work Units 1–2. **Finish boundary:** the job performs the real
fetch-and-map work end-to-end against fixtures, is dispatchable, and is
provably absent from any automatic trigger. **Rollback boundary:** remove the
job and its test; no schema impact.

- [ ] **RED — job and inertness contracts.** Add
  `Modules/Opportunities/tests/Feature/FetchTedNoticesJobTest.php` with
  failing cases: dispatching the job with a faked client/fixture set results
  in the expected `Opportunity`/`OpportunityNotice` rows; a single notice's
  mapping failure does not lose the rest of the batch (per-notice transaction);
  the job class does not appear in `schedule:list`; no boot-time/service-provider
  code dispatches it. Trace: T6. <!-- sdd-owner: implementation -->
- [ ] **GREEN — FetchTedNoticesJob.** Add
  `Modules/Opportunities/Jobs/FetchTedNoticesJob.php` (`ShouldQueue`),
  orchestrating `TedClient` + `TedCpvScope` + `TedNoticeMapper` with a
  per-notice DB transaction. Register it nowhere automatic. Trace: T6.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — cross-slice run.** Run
  `sail artisan test --testsuite=Modules --filter=Opportunities` serially;
  confirm all CLA-410/CLA-411 tests remain green alongside the new connector
  tests, and `Laravel13ModulesCompatibilityTest` is unaffected. Trace: T1–T7.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — docs with tested facts only.** Update
  `docs/opportunities-foundation.md` and `handoff.md` with the connector's
  verified scope, CPV list, and explicit statement that ingestion is not yet
  scheduled/authorized to run automatically. Trace: T1–T7.
  <!-- sdd-owner: implementation -->

## Human-Controlled Gates (Not Implementation Tasks)

1. **Before apply:** obtain explicit implementation authorization; resolve the
   High review-budget risk under `ask-on-risk`; choose a chain strategy or
   accept `size:exception` explicitly.
2. **Before each commit:** present the focused diff and test-gate evidence for
   human technical GO.
3. **Before full suite:** explicitly authorize `composer test`.
4. **After commit, if authorized:** report the hash and wait for explicit GO
   before any Linear transition, before manually dispatching the job against
   the real TED API, and before any scheduler registration (separate, future
   authorization, out of this plan's scope).

## Acceptance Traceability Summary

| Work unit | Coverage |
|---|---|
| 1 | T1, T2, T7 |
| 2 | T3, T4, T5 |
| 3 | T6, plus cross-slice T1–T7 |

## Explicit Non-authorization

No task is approved to start by the existence of this file. No tests, HTTP
calls, database operations, commits, Linear writes, or application-code edits
were performed while creating this plan. In particular, no live call to
`api.ted.europa.eu` is authorized by any test or by dispatching
`FetchTedNoticesJob` outside of a manually authorized, separately gated
operational decision.

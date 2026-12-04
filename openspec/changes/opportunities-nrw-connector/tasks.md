# CLA-441 — Implementation Task Plan (OPP-011)

Converts `design.md` into strict-TDD Work Units, chained (each commits and
verifies before the next starts), following the same shape as
`opportunities-ted-connector`. Running under this session's standing
autonomous-implementation authorization (no per-Work-Unit GO required);
push/deploy/scheduler-registration remain out of scope regardless.

## Scope Guardrails

- Add exactly: `NrwClient`, `NrwNoticeMapper`, `FetchNrwNoticesJob`, the
  recorded fixture ZIP, and focused tests.
- No CLA-410 migration/schema/column change.
- No raw-payload column/table, no scheduler entry, no route, no Filament
  resource, no automatic dispatch of the job.
- Do not implement the other six regional NRW portals (see proposal.md
  §Non-goals).
- No live network call in any automated test; `Http::fake()` against the
  recorded fixture only.
- Reuse `TedCpvScope` as-is; do not fork or duplicate it.

## Verification Command Policy

- Focused RED/GREEN loop:
  `docker compose run --rm --no-deps laravel.test php artisan test <path>`
  (this environment's working invocation for a one-off command; see
  `handoff.md` for why the persistent `laravel.test` service's own port is
  unavailable in this sandbox).
- After each Work Unit:
  `php artisan test --testsuite=Modules --filter=Opportunities` must stay
  green with no regression to CLA-410/411/412/413/415/417/418/419/540.
- `./vendor/bin/pint --test` on touched files before each commit.
- Full `composer test` only under separate explicit authorization.

## Acceptance Keys

| Key | Requirement |
|---|---|
| N1 | Client fetches the real opendata ZIP with bounded backoff |
| N2 | Both `NOTICE_NAT` and UBL eForms-DE formats map correctly |
| N3 | CPV-out-of-scope notices are never persisted |
| N4 | Status resolves via the closed NOTICE_NAT/UBL mapping, never fabricated |
| N5 | Idempotent ingestion (no duplicates on re-run) |
| N6 | Job queued but never scheduled/auto-dispatched |
| N7 | An unrecognized root or malformed entry does not lose the rest of the batch |
| N8 | No raw XML payload persisted |

## Work Unit 1 — `NrwClient`

**Dependency:** none (reuses existing `TedClient` backoff shape).
**Finish boundary:** the client fetches the fixed opendata URL and handles
success/backoff/bounded-failure entirely against fixtures.
**Rollback boundary:** remove the client and its test; no schema impact.

- [x] RED — `Modules/Opportunities/tests/Feature/NrwClientTest.php`:
  successful fetch returns the raw fixture ZIP bytes; a `429` fixture then a
  success retries and returns the bytes; a fixture failing every attempt
  raises after the bounded retry count; a `4xx` other than `429` fails
  immediately without retry. All via `Http::fake()`. Trace: N1.
- [x] GREEN — `Modules/Opportunities/Services/NrwClient.php`, same
  backoff constants/predicate as `TedClient`. Trace: N1.
- [x] TRIANGULATE — assert the exact request URL matches the verified
  live `evergabe.nrw.de` opendata URL (regression guard against silently
  drifting to a different/wrong dataset id). Trace: N1.
- [x] REFACTOR — confirm the client contains no XML/ZIP/mapping logic.

Commit: `21657c6`. 5/5 `NrwClientTest` green.

## Work Unit 2 — `NrwNoticeMapper` (format dispatch + CPV filter + mapping)

**Dependency:** Work Unit 1 (fixture ZIP already needed here too, added in
this Work Unit). **Finish boundary:** the fixture ZIP maps to exactly the
**three** expected `Opportunity`/`OpportunityNotice` rows (revised from the
originally planned two — see design.md's `external_notice_id`/
`evidence_locator` section: the UBL PriorInformationNotice fixture was
mis-assessed as out-of-scope during research and is actually in scope),
correct status each, out-of-scope and unrecognized entries produce nothing,
re-run is idempotent. **Rollback boundary:** remove the mapper, fixtures,
and tests; no schema impact.

- [x] RED — `Modules/Opportunities/tests/Feature/NrwNoticeMapperTest.php`
  against `tests/Fixtures/nrw/open-data-batch.zip`: exactly 3
  `Opportunity`/`OpportunityNotice` rows created (two `NOTICE_NAT` + one UBL
  `PriorInformationNotice`); the open `NOTICE_NAT` notice has
  `normalized_status = Active`, correct `cpv_codes`, correct
  `evidence_locator` (matches the real `URL_PARTICIPATION`), correct
  `submission_deadline_at` (2026-10-13 10:00 Europe/Berlin); the awarded
  `NOTICE_NAT` notice has `normalized_status = Complete`; the three
  out-of-scope-CPV notices (1 `NOTICE_NAT`, 1 `ContractNotice`, 1
  `ContractAwardNotice`) create no rows; `index.xml` itself is skipped
  without raising; re-calling `mapBatch()` with the same ZIP creates no
  duplicate rows; no raw XML string appears in any created row's columns.
  Trace: N2, N3, N4, N5, N7, N8.
- [x] GREEN — `Modules/Opportunities/Services/NrwNoticeMapper.php` per
  `design.md`'s field-mapping tables and status-resolution rules; add the
  fixture ZIP (already assembled during research — real, unmodified-content
  files, see proposal.md §Fixtures). Two real bugs found and fixed by this
  RED/GREEN loop (not by further research): a `SimpleXMLElement`
  `iterator_to_array()` key-collapse bug that silently dropped all but the
  last of several same-named `CPV_CODE` siblings, and `external_notice_id`/
  `evidence_locator` being read from format-specific fields instead of the
  ZIP filename (see design.md). Trace: N2, N3, N4, N5, N8.
- [x] TRIANGULATE — a small malformed/truncated XML string entry
  (not a full second fixture file) fed through the same per-entry mapping
  path used by the job raises internally but the mapper's own batch loop
  (or the job's, per design.md's placement decision) continues past it.
  Trace: N7.
- [x] REFACTOR — confirm the status mapping stays closed (no default branch
  guessing `Active` for an unrecognized root); confirm CPV collection reads
  both top-level and per-lot classification codes for the UBL branch.

Commit: pending (this Work Unit). 9/9 `NrwNoticeMapperTest` green, no
regression to the pre-existing 397 Opportunities tests.

## Work Unit 3 — `FetchNrwNoticesJob` and inertness check

**Dependency:** Work Units 1–2. **Finish boundary:** the job performs the
real fetch-and-map end to end against the fixture, is dispatchable, and is
provably absent from any automatic trigger. **Rollback boundary:** remove
the job and its test; no schema impact.

- [ ] RED — `Modules/Opportunities/tests/Feature/FetchNrwNoticesJobTest.php`:
  dispatching the job with a faked client/fixture results in the expected
  rows; the job does not appear on `schedule:list`; no
  provider/boot-time code dispatches it (same `File::get` string-search
  convention as `FetchTedNoticesJobTest`). Trace: N6.
- [ ] GREEN — `Modules/Opportunities/Jobs/FetchNrwNoticesJob.php`
  (`ShouldQueue`), orchestrating `NrwClient` + `NrwNoticeMapper`, per-entry
  try/catch + `Log::warning` on a malformed notice. Register nowhere
  automatic. Trace: N6, N7.
- [x] TRIANGULATE — run
  `php artisan test --testsuite=Modules --filter=Opportunities` serially;
  confirm `ModuleInertnessTest` passes unmodified (no new narrowing
  needed — `Jobs/` is already an allowed operational directory). Trace:
  N1–N8.
- [x] REFACTOR — update `handoff.md`/`docs/opportunities-foundation.md`
  with the connector's real verified scope (one portal, two formats, CPV
  client-side filter) and the explicit non-automatic-dispatch statement.

Commit: `8f928a8`. 3/3 `FetchNrwNoticesJobTest` green. Full Modules/Opportunities
regression: 405/405, no regressions (baseline 388/388 before this ticket).
CLA-441 implementation complete; pending technical GO to close in Linear.

## Acceptance Traceability Summary

| Work Unit | Coverage |
|---|---|
| 1 | N1 |
| 2 | N2, N3, N4, N5, N7 (mapper-level), N8 |
| 3 | N6, N7 (job-level), cross-slice N1–N8 |

## Explicit Non-authorization

This plan does not authorize a live call to `evergabe.nrw.de` from any
automated test, scheduler registration, or automatic job dispatch. Every
test runs against the recorded fixture ZIP only.

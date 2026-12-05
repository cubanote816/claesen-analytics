# CLA-426 — Implementation Task Plan (OPP-102)

Converts `design.md` into strict-TDD Work Units, chained. Running under
this session's standing autonomous-implementation authorization.

## Scope Guardrails

- Add exactly: `GermanyClient`, `GermanyRecordMapper`,
  `FetchGermanyNoticesJob`, the fixture, and focused tests.
- No modification to `TenderNedClient`/`TenderNedRecordMapper`/
  `TedCpvScope` — reused as-is.
- No schema change. No scheduler entry, no Filament resource, no
  automatic dispatch.
- No live network call in any automated test.

## Verification Command Policy

- `docker exec claesen_api_opportunities_module-laravel.test-1 php artisan test <path>`.
- After each Work Unit: `php artisan test --testsuite=Modules --filter=Opportunities`
  must stay green (baseline 415/415 after CLA-443).
- `./vendor/bin/pint --test` before each commit.

## Acceptance Keys

| Key | Requirement |
|---|---|
| G1 | Client fetches the real yearly bulk export with bounded backoff |
| G2 | CPV collected from `tender.items[]`, not the (absent) tender-level field |
| G3 | Buyer resolved via `identifier.id`, not the (unreliable) top-level `id` |
| G4 | Status: award+supplier -> Complete, else Unknown -- never Active |
| G5 | Submission deadline always null for this source, documented not silent |
| G6 | Idempotent ingestion, no raw payload |
| G7 | Job queued but never scheduled/auto-dispatched |
| G8 | A malformed record does not lose the rest of the batch |

## Work Unit 1 — `GermanyClient`

**Dependency:** none. **Rollback boundary:** remove the client and its
test; no schema impact.

- [x] RED — `GermanyClientTest`: success, 429-then-success retry, bounded
  failure, no-retry-on-other-4xx. Trace: G1.
- [x] GREEN — `GermanyClient.php`, same backoff as `TenderNedClient`.
  Trace: G1.
- [x] TRIANGULATE — assert the exact request URL matches the verified
  live OCP registry publication-136 URL.
- [x] REFACTOR — confirm the client contains no mapping logic.

## Work Unit 2 — `GermanyRecordMapper`

**Dependency:** Work Unit 1 (fixture added here). **Rollback boundary:**
remove the mapper, fixture, and tests; no schema impact.

- [x] RED — `GermanyRecordMapperTest` against the real 6-record fixture:
  correct CPV/buyer/status/deadline/evidence per design.md; idempotent
  re-processing; no raw payload column. Trace: G2–G6.
- [x] GREEN — `GermanyRecordMapper.php` per design.md. Trace: G2–G6.
- [x] TRIANGULATE — the CPV-suffix fixture record's codes are correctly
  normalized (`45210000-2` -> `45210000`).
- [x] REFACTOR — confirm `submissionDeadline()` carries the one-line
  comment explaining why it is always null for this source.

## Work Unit 3 — `FetchGermanyNoticesJob`

**Dependency:** Work Units 1–2. **Rollback boundary:** remove the job and
its test; no schema impact.

- [x] RED — `FetchGermanyNoticesJobTest`: dispatch ingests expected rows
  (in-scope only); not on `schedule:list`; no provider dispatch; a
  malformed record does not lose the batch. Trace: G7, G8.
- [x] GREEN — `FetchGermanyNoticesJob.php`, client-side CPV filter,
  per-record transaction. Trace: G7, G8.
- [x] TRIANGULATE — full `--filter=Opportunities` regression green.
- [x] REFACTOR — update `handoff.md`/`docs/opportunities-foundation.md`.

## Acceptance Traceability Summary

| Work Unit | Coverage |
|---|---|
| 1 | G1 |
| 2 | G2–G6 |
| 3 | G7, G8, cross-slice G1–G8 |

## Explicit Non-authorization

No live call to `data.open-contracting.org` is authorized by any
automated test.

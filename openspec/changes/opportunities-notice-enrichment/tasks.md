# CLA-540 — Implementation Task Plan (OPP-006a)

Converts the approved design into strict-TDD slices. This plan does **not**
authorize apply, code changes, command execution, commits, pull requests,
deployment, or Linear updates.

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | 150–250 across 1 migration, 2 mapper diffs, fixtures, tests |
| 400-line budget risk | Low |
| Chained PRs recommended | No — single work unit |
| Delivery strategy | ask-on-risk |

## Scope Guardrails

- Add exactly the three columns in `design.md`. No CPV catalogue, no country
  normalization table, no lot modelling.
- Do not touch any other CLA-410 column, any CLA-411/412 table, or the TED
  `expertQuery()`/search behavior.
- No live network call in any automated test; extend existing fixtures only.
- Do not touch `Modules/Cafca/**`, `Modules/Analytics/**`, root
  `composer.json`, lockfiles, `.env*`, or unrelated working-tree changes.

## Verification Command Policy

- Focused RED/GREEN loops: `docker exec <laravel.test> php artisan test <path>`
  on the isolated MySQL 8.4 test database, serial, output to a log file.
- Broader check: `php artisan test --testsuite=Modules --filter=Opportunities`.
- `composer test` only after explicit separate authorization.
- `./vendor/bin/pint --test` on touched files before commit.

## Acceptance Keys

| Key | Requirement |
|---|---|
| E1 | Columns additive, nullable, reversible |
| E2 | TED mapper populates all three |
| E3 | TenderNed mapper populates all three |
| E4 | Absent data stays null |
| E5 | No regression |

## Work Unit 1 — Migration and mapper enrichment

**Dependency:** CLA-412, CLA-413 (Done). **Finish boundary:** both mappers
populate the three columns from fixtures with the exact verified shapes;
absence stays null; full suite green. **Rollback boundary:** migration
`down()` + revert the two mapper diffs.

- [ ] **RED — migration and mapper contracts.** Extend
  `TedNoticeMapperTest` and `TenderNedRecordMapperTest` with the failing
  cases from `specs/notice-enrichment/spec.md` (E2–E4); extend
  `MigrationOwnershipTest` to the new migration count (E1). Trace: E1–E4.
  <!-- sdd-owner: implementation -->
- [ ] **GREEN — migration, `TedCpvScope::normalize()` extraction, mapper
  methods.** Add
  `database/migrations/2026_09_16_100000_add_enrichment_to_opportunities_notices.php`;
  extract `normalize()` in `TedCpvScope` (no behavior change to `matches()`);
  add `countryCode()`/`cpvCodes()`/`submissionDeadline()` to
  `TedNoticeMapper` and `TenderNedRecordMapper`; add the two deadline fields
  to `FetchTedNoticesJob::FIELDS`; extend fixtures. Trace: E1–E4.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — edge cases.** Multiple lots with different deadlines
  (earliest wins); a date entry with no paired time (defaults to that date's
  own offset at 00:00); duplicated CPV across lots (deduped); a 3-letter vs.
  2-letter country code stored as received, not normalized. Trace: E2, E3.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — cross-slice run + docs.** Run
  `php artisan test --testsuite=Modules --filter=Opportunities` serially;
  confirm `FetchTedNoticesJobTest`/`FetchTenderNedNoticesJobTest` and the
  rest of CLA-410/411/412/413 stay green. Update
  `docs/opportunities-foundation.md`, `docs/ai/context-map.md`, `handoff.md`
  with the verified scope and the alpha-3/alpha-2 country-format caveat.
  Trace: E5. <!-- sdd-owner: implementation -->

## Human-Controlled Gates (Not Implementation Tasks)

1. **Before apply:** explicit implementation authorization.
2. **Before commit:** present the focused diff and test evidence for human
   technical GO.
3. **Before full suite:** explicitly authorize `composer test`.
4. **After commit, if authorized:** report the hash and wait for explicit GO
   before any Linear transition.

## Acceptance Traceability Summary

| Work unit | Coverage |
|---|---|
| 1 | E1, E2, E3, E4, E5 |

## Explicit Non-authorization

No task is approved to start by the existence of this file. No tests,
database operations, commits, Linear writes, or application-code edits were
performed while creating this plan.

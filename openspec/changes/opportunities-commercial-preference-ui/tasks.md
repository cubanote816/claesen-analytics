# CLA-415 — Implementation Task Plan (OPP-009)

Converts the approved design into strict-TDD slices. This plan does **not**
authorize apply, code changes, command execution, commits, pull requests,
deployment, or Linear updates.

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~700–950 additions across 1 migration, 1 model edit, 1 service, 1 Filament resource + 3 pages, lang keys, ~3 new test files |
| 400-line budget risk | Medium — WU2 (Filament resource + pages + RBAC + routes-test update) is the largest single slice |
| Chained PRs recommended | Yes — three work units, one commit and GO each |
| Delivery strategy | ask-on-risk |
| Chain strategy | WU1 → WU2 → WU3, each independently revertible |

## Scope Guardrails

- Add only what `design.md` lists. No `procurement_category`/segment UI,
  no `ScoringParameter` UI, no hard delete, no scheduler/queue involvement.
- Do not modify `Modules/Opportunities/Scoring/**` — `EvaluationInput`'s
  read path stays exactly as-is; this ticket only adds a writer for the
  table it already reads.
- Do not modify `Modules/Opportunities/Filament/Resources/OpportunityResource.php`
  or its pages/RelationManagers — this is a second, independent resource.
- No live external call of any kind in any automated test.
- Do not touch `Modules/Cafca/**`, `Modules/Analytics/**`, root
  `composer.json`, lockfiles, `.env*`, or unrelated working-tree changes.

## Verification Command Policy

- Focused RED/GREEN loops: `docker exec <laravel.test> php artisan test <single-test-path>`
  on the isolated MySQL 8.4 test database, serial, output redirected to a log.
- Broader module check after each slice:
  `php artisan test --testsuite=Modules --filter=Opportunities`.
- `composer test` (full suite) only after explicit separate authorization.
- `./vendor/bin/pint --test` on touched files before each commit.

## Acceptance Keys

| Key | Requirement |
|---|---|
| P1 | Only super_admin/admin can access or edit preferences |
| P2 | Only the geography-country dimension is exposed |
| P3 | A preference is never hard-deleted |
| P4 | Every create or edit is audited |
| P5 | New rules are inactive by default and never fabricated |
| P6 | Invalid or duplicate declarations are rejected clearly |
| P7 | Declared rules stay separate from learned preferences |

## Work Unit 1 — Schema and Service (no UI yet)

**Dependency:** none. **Finish boundary:** audit columns exist and are
nullable; `CommercialPreferenceService` covers create/update/archive/
activate with validation ahead of the DB backstop, tested directly with no
Filament involved. **Rollback boundary:** drop the new migration, remove
the Service and its test.

- [ ] **RED — audit column contracts.** Add
  `Modules/Opportunities/tests/Feature/CommercialPreferenceAuditColumnsTest.php`:
  the four new columns exist and are nullable (raw insert without them
  still succeeds, matching existing `DeclarativeConfigurationTest`
  fixtures); `MigrationOwnershipTest`'s existing coverage is otherwise
  unaffected (no new table). Trace: P4. <!-- sdd-owner: implementation -->
- [ ] **RED — service contracts.** Add
  `Modules/Opportunities/tests/Feature/CommercialPreferenceServiceTest.php`:
  valid country creates a row with all four audit columns populated;
  lowercase/3-letter/non-alpha input raises `ValidationException` keyed to
  `declared_value`, zero rows created; declaring the same tuple twice
  (active, and again after archiving) raises `ValidationException`, never
  `QueryException`; `update()` changes only `updated_by_*`; `archive()`/
  `activate()` round-trip `is_active`/`archived_at` on the same row, never
  creating a second one; a non-BE/NL/DE EU country succeeds (no hardcoded
  whitelist). Trace: P3, P4, P5, P6. <!-- sdd-owner: implementation -->
- [ ] **GREEN — migration, model update, Service.** Add
  `database/migrations/2026_09_18_XXXXXX_add_audit_columns_to_opportunities_commercial_preferences.php`,
  update `Models/CommercialPreference.php` (fillable, casts, `createdBy()`/
  `updatedBy()` relations), add
  `Services/CommercialPreferenceService.php`. Trace: P3, P4, P5, P6.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — reversibility.** Extend `MigrationOwnershipTest`'s
  migration-file-count assertion; prove `down()` round-trips the four
  columns cleanly. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — pint; confirm `DeclarativeConfigurationTest`/
  `OpportunityEvaluatorTest` remain green unmodified** (no behavior change
  to existing rows/queries). <!-- sdd-owner: implementation -->

## Work Unit 2 — `CommercialPreferenceResource` (Filament, full CRUD)

**Dependency:** WU1. **Finish boundary:** the resource is visible to
`super_admin`/`admin` only, create/edit delegate to the Service, no delete
action exists, and the ticket's full acceptance list (P1–P6) is
demonstrably met through the actual UI. **Rollback boundary:** delete
`Filament/Resources/CommercialPreferenceResource.php` and its `Pages/`
directory, revert the `ModuleInertnessTest` routes-test edit; WU1's
Service keeps working standalone.

- [ ] **RED — RBAC matrix.** Add
  `Modules/Opportunities/tests/Feature/CommercialPreferenceResourceTest.php`:
  allow `super_admin`/`admin`; deny every other internal role and an
  unauthenticated guest, same `foreach` convention as
  `OpportunityResourceAuthorizationTest`; `canDelete()`/`canDeleteAny()`
  are `false`. Trace: P1, P3. <!-- sdd-owner: implementation -->
- [ ] **RED — form round-trip contracts.** Extend the same test file:
  a Livewire create-form submission with an invalid country shows a
  field-level error, creates zero rows; a valid submission creates one row
  with `dimension = geography_country`/`value_type = iso_country_code`
  fixed regardless of form input, audit columns populated from the acting
  admin, `is_active` defaulting false when not toggled; editing an
  existing row's `is_active` toggle round-trips `archived_at` correctly.
  Trace: P1, P2, P4, P5, P6. <!-- sdd-owner: implementation -->
- [ ] **GREEN — Resource, pages, lang keys.** Add
  `Filament/Resources/CommercialPreferenceResource.php`,
  `Filament/Resources/CommercialPreferences/Pages/{List,Create,Edit}CommercialPreference(s).php`,
  extend `lang/{en,nl}/resource.php`. Update
  `ModuleInertnessTest::test_opportunities_registers_no_routes_beyond_the_review_workspace_pages`
  (rename if needed) to include the three new page routes alongside the
  existing two — no new operational-directory narrowing needed (`Filament/`
  already allowed since CLA-418). Trace: P1, P2, P3, P4, P5, P6.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — end-to-end with the evaluator.** Add/extend a test
  creating an exclusion **through `CommercialPreferenceService`** (not a
  raw factory row) and asserting `OpportunityEvaluator` still eliminates a
  matching notice — proving the UI's write path and the evaluator's read
  path agree. Trace: P2, P6. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — pint; confirm no validation logic duplicated** between
  the Filament form and the Service. <!-- sdd-owner: implementation -->

## Work Unit 3 — Cross-slice verification and docs

**Dependency:** WU1, WU2. **Finish boundary:** full Opportunities suite
green; documentation reflects tested facts only. **Rollback boundary:**
revert doc edits only; WU1/WU2 remain functionally complete on their own.

- [ ] **TRIANGULATE — cross-slice run.** Full Opportunities suite serial;
  CLA-410/411/412/413/417/418/419/540 tests unchanged and green. Trace:
  P1–P7. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — docs with tested facts only.** Update
  `docs/opportunities-foundation.md`, `docs/ai/context-map.md`,
  `handoff.md`, `CLAUDE.md` (explicit non-goals: procurement_category UI,
  ScoringParameter UI, hard delete, Scoring/** changes).
  <!-- sdd-owner: implementation -->

## Human-Controlled Gates (Not Implementation Tasks)

1. **Before apply:** explicit implementation authorization for this
   document set; resolve the review-budget risk under `ask-on-risk`.
2. **Before each commit:** present the focused diff and test evidence for
   human technical GO.
3. **Before full suite:** explicitly authorize `composer test`.
4. **After commit, if authorized:** report the hash and wait for explicit
   GO before any Linear transition, before declaring any real business
   rule through the shipped UI against a real environment, and before any
   further ticket that would wire `ProcurementCategory`/`ScoringParameter`
   into a UI.

## Acceptance Traceability Summary

| Work unit | Coverage |
|---|---|
| 1 | P3 (Service), P4, P5, P6 (Service) |
| 2 | P1, P2, P3 (UI), P4 (UI), P5 (UI), P6 (UI) |
| 3 | Cross-slice P1–P7 |

## Explicit Non-authorization

No task is approved to start by the existence of this file. No tests,
database operations, model calls, commits, Linear writes beyond the ticket
state change already made, or application-code edits were performed while
creating this plan.

# CLA-418 — Implementation Task Plan (OPP-007)

Converts the approved design into strict-TDD slices. This plan does **not**
authorize apply, code changes, command execution, commits, pull requests,
deployment, or Linear updates.

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~900–1,300 additions across 2 migrations, 2 enums, 2 model edits, 1 read-model class, 1 service, 1 Filament Resource + pages + 3 RelationManagers, ~5 new test files |
| 400-line budget risk | Medium — WU3 (Filament Resource, pages, RBAC) is the largest single slice |
| Chained PRs recommended | Yes — four work units, one commit and GO each |
| Delivery strategy | ask-on-risk |
| Chain strategy | WU1 → WU2 → WU3 → WU4, each independently revertible |

## Scope Guardrails

- Add only what `design.md` lists. No exploration slots, no digest, no
  scheduler entry, no automatic dispatch, no new Composer dependency.
- Do not modify `PursuitState`, `CommercialOutcomeState`, or their existing
  tables' CHECK constraints.
- Do not modify `Modules/Analytics/Services/EventTracker.php`,
  `Jobs/RecordAppEventJob.php`, or `Http/Requests/StoreAppEventRequest.php` —
  add one `EventName` case only.
- Do not modify `Modules/Opportunities/Scoring/**` (CLA-417, closed) except
  to read from `OpportunityEvaluation`.
- Do not touch `Modules/Cafca/**`, `Modules/Analytics/**` beyond the one enum
  case, root `composer.json`, lockfiles, `.env*`, or unrelated working-tree
  changes.
- The feedback reason catalog is a fixed PHP enum per the confirmed decision
  — do not introduce a database-backed configuration table for it.
- No live external call of any kind in any automated test.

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
| W1 | Only super_admin/admin may access the resource |
| W2 | Relevance feedback is 3-value, append-only |
| W3 | Pursuit decisions and commercial outcomes stay independent of feedback |
| W4 | Won/Lost outcomes require evidence |
| W5 | Feedback links to a reused review-queue exposure |
| W6 | Discrepancies between reviewers are never silently resolved |
| W7 | Feedback events fire only after a successful commit |
| W8 | AI-generated evaluations are labelled as such |
| W9 | The resource displays the latest notice and evaluation |
| W10 | The resource writes only to the three feedback tables |
| W11 | Exploration slots are out of scope |

## Work Unit 1 — Schema: third relevance value and reason catalog

**Dependency:** none. **Finish boundary:** `RelevanceAssessment::NotSure`
exists and its CHECK accepts it; `reason_category` column exists with its
CHECK; every pre-existing feedback/pursuit/outcome test remains green,
unmodified in behavior. **Rollback boundary:** drop the 2 new migrations,
remove `FeedbackReasonCategory`, revert `RelevanceAssessment`.

- [ ] **RED — schema contracts.** Add
  `Modules/Opportunities/tests/Feature/RelevanceAssessmentNotSureTest.php`:
  the CHECK accepts `relevant`/`irrelevant`/`not_sure`, rejects a 4th bogus
  value via raw insert; `reason_category` accepts each of the 6 catalog
  values and `NULL`, rejects a 7th value via raw insert. Trace: W2.
  <!-- sdd-owner: implementation -->
- [ ] **GREEN — migrations and enum.** Add
  `database/migrations/2026_09_18_100000_add_not_sure_to_opportunities_feedback_assessment.php`
  (drop/re-add the assessment CHECK, `down()` guards against existing
  `not_sure` rows before restoring the 2-value CHECK) and
  `database/migrations/2026_09_18_100001_add_reason_category_to_opportunities_feedback.php`
  (nullable column + CHECK). Add `RelevanceAssessment::NotSure` case. Add
  `Enums/FeedbackReasonCategory.php` (6 cases). Update `Feedback::$fillable`
  and casts for `reason_category`. Trace: W2. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — reversibility.** Extend `MigrationOwnershipTest` to the
  new migration count (11→13); prove both `down()` methods round-trip
  correctly, including the not-sure-rows guard on migration 1. Trace: W2.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — confirm no behavior change to existing values.** Run
  `RelevanceFeedbackTest`, `CommercialHistorySeparationTest`,
  `ProvenanceAndMoneySemanticsTest` unmodified and green; pint clean.
  <!-- sdd-owner: implementation -->

## Work Unit 2 — Read model, relations, and Service (no UI yet)

**Dependency:** WU1. **Finish boundary:** `Opportunity` exposes the 5
`hasMany` + 2 `hasOne(latestOfMany)` relations; `OpportunityLatestState` and
`OpportunityFeedbackService` exist, fully covered by feature tests that call
them directly (no Filament involved), including the afterCommit
event-ordering test. **Rollback boundary:** remove the two new classes and
the `Opportunity` relation additions; nothing built yet depends on them.

- [ ] **RED — latest-state correctness.** Add
  `Modules/Opportunities/tests/Feature/OpportunityLatestStateTest.php`: with
  multiple notice revisions and multiple evaluations for one opportunity,
  `Opportunity::latestNotice`/`latestEvaluation` and
  `OpportunityLatestState::latest()`/`timeline()` all resolve the true latest
  row by domain timestamp, not by id or insertion order. Trace: W9.
  <!-- sdd-owner: implementation -->
- [ ] **RED — event ordering.** Add
  `Modules/Opportunities/tests/Feature/OpportunityFeedbackEventTrackingTest.php`:
  each `OpportunityFeedbackService` method dispatches exactly one
  `RecordAppEventJob` with `EventName::OpportunityFeedbackGiven`,
  `AppSource::Backoffice`, and the correct entity/properties, fired only
  after the transaction commits; forcing the transaction to fail asserts
  zero dispatches. Trace: W7. <!-- sdd-owner: implementation -->
- [ ] **RED — service write contracts.** Extend the same test file (or a
  sibling) covering: `recordRelevance` reuses one exposure across two calls
  for the same opportunity (W5); `recordCommercialOutcome` rejects
  won/lost without `outcome_at` or without any evidence field before
  touching the database (W4); `recordPursuitDecision`/`recordCommercialOutcome`
  never mutate existing `Feedback` rows and vice versa (W3); two conflicting
  `recordRelevance` calls both persist and both remain readable (W6).
  <!-- sdd-owner: implementation -->
- [ ] **GREEN — relations, read model, service.** Add the `Opportunity`
  relations, `Support/OpportunityLatestState.php`,
  `Services/OpportunityFeedbackService.php`. Add
  `EventName::OpportunityFeedbackGiven` to `Modules/Analytics/Enums/EventName.php`.
  Trace: W2–W7, W9. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — validation lives in the Service only.** Won/Lost
  cross-field validation stays in `OpportunityFeedbackService`, not
  duplicated anywhere else; pint clean. <!-- sdd-owner: implementation -->

## Work Unit 3 — `OpportunityResource`: table, infolist, RBAC, AI Act badge

**Dependency:** WU2. **Finish boundary:** the Resource is visible to
`super_admin`/`admin` only; the table and infolist show the latest
notice/evaluation via the eager-loaded relations; the AI Act badge is
present; `ModuleInertnessTest` no longer asserts zero Filament resources for
this module. **Rollback boundary:** delete `Modules/Opportunities/Filament/`
entirely and revert the `ModuleInertnessTest` edit — WU1/WU2 are unaffected.

- [ ] **RED — RBAC matrix.** Add
  `Modules/Opportunities/tests/Feature/OpportunityResourceAuthorizationTest.php`:
  allow `super_admin`/`admin` via `canAccess()` and a direct route hit; deny
  `viewer`/`financial_manager`/`hr_manager`/`project_manager`/`technician`/
  `client` and an unauthenticated guest, same `foreach` convention as
  `PanelAccessTest`. Trace: W1. <!-- sdd-owner: implementation -->
- [ ] **RED — display correctness.** A Filament table/infolist test asserting
  the listed columns render the latest-notice/evaluation fields for an
  opportunity with multiple revisions/evaluations, and that the AI Act badge
  is present whenever an evaluation exists. Trace: W8, W9, W10.
  <!-- sdd-owner: implementation -->
- [ ] **GREEN — Resource, pages.** Add `Filament/Resources/OpportunityResource.php`
  (`canAccess()`, `canCreate()`/`canEdit()` both false, table + infolist with
  eager-loaded `latestNotice`/`latestEvaluation`), `Pages/ListOpportunities.php`,
  `Pages/ViewOpportunity.php` (infolist + AI Act badge only — no header
  Actions yet, those are WU4). Update `ModuleInertnessTest`: remove
  `test_opportunities_contributes_no_filament_resources`, add a comment
  recording this as the second deliberate narrowing of the "zero operational
  surface" invariant (after CLA-412's `Jobs/` exception). Trace: W1, W8, W9,
  W10. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — resource count and observer safety.** Confirm
  `Filament::getPanel('admin')->getResources()` now contains exactly one new
  Opportunities resource, and that `TrackableModelObserver` attaching to
  `Opportunity::class` (automatic, generic mechanism) fires no event in a
  non-panel test context, since `canCreate()`/`canEdit()` are false.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — pint; no display logic duplicated** between the infolist
  and the table (share formatting via `OpportunityLatestState` if repeated).
  <!-- sdd-owner: implementation -->

## Work Unit 4 — The three feedback Actions, wired end to end

**Dependency:** WU3. **Finish boundary:** all three Actions work through the
full stack (Filament form → Service → transaction → afterCommit event); the
three read-only RelationManagers show latest + full history per axis; the
ticket's full acceptance list (W1–W11) is demonstrably met. **Rollback
boundary:** remove the three Actions and RelationManagers from
`ViewOpportunity`/`Filament/Resources/Opportunities/`; WU3's read-only
Resource keeps working standalone.

- [ ] **RED — action contracts.** Add
  `Modules/Opportunities/tests/Feature/OpportunityResourceFeedbackActionsTest.php`:
  each action's happy path (exactly one new row created, exposure
  `firstOrCreate` behavior verified across two submissions for Relevance,
  notification shown) and validation path (Won/Lost without evidence
  rejected before reaching the database; missing `outcome_at` rejected).
  Trace: W2–W5. <!-- sdd-owner: implementation -->
- [ ] **RED — end-to-end event firing.** A Livewire-level version of WU2's
  event-ordering test, this time through the actual Filament Action, proving
  the full wiring rather than the Service in isolation. Trace: W7.
  <!-- sdd-owner: implementation -->
- [ ] **GREEN — Actions and RelationManagers.** Add the three
  `Action::make(...)` blocks on `ViewOpportunity`, each delegating to
  `OpportunityFeedbackService`. Add `FeedbackHistoryRelationManager`,
  `PursuitHistoryRelationManager`, `CommercialOutcomeHistoryRelationManager`
  (read-only, `defaultSort` by domain timestamp descending). Trace: W2–W7,
  W10. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — cross-slice run.** Full Opportunities suite serial;
  CLA-410/411/412/413/417/540 tests unchanged and green. Trace: W1–W11.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — docs with tested facts only.** Update
  `docs/opportunities-foundation.md`, `docs/ai/context-map.md`, `handoff.md`
  (new section, commit list, explicit non-goals: exploration slots, digest,
  `CommercialPreference` UI, Contract DNA, unified timeline).
  <!-- sdd-owner: implementation -->

## Human-Controlled Gates (Not Implementation Tasks)

1. **Before apply:** explicit implementation authorization for this document
   set; resolve the review-budget risk under `ask-on-risk`.
2. **Before each commit:** present the focused diff and test evidence for
   human technical GO.
3. **Before full suite:** explicitly authorize `composer test`.
4. **After commit, if authorized:** report the hash and wait for explicit GO
   before any Linear transition, before any manual smoke test against real
   accounts, and before any scheduler/UI follow-on ticket is opened.

## Acceptance Traceability Summary

| Work unit | Coverage |
|---|---|
| 1 | W2 (schema) |
| 2 | W2–W7, W9 |
| 3 | W1, W8, W9, W10 |
| 4 | W2–W7, W10, plus cross-slice W1–W11 |

## Explicit Non-authorization

No task is approved to start by the existence of this file. No tests,
database operations, model calls, commits, Linear writes beyond the ticket
state change already made, or application-code edits were performed while
creating this plan.

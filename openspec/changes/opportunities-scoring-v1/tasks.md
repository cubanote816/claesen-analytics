# CLA-417 — Implementation Task Plan (OPP-006)

Converts the approved design into strict-TDD slices. This plan does **not**
authorize apply, code changes, command execution, commits, pull requests,
deployment, or Linear updates.

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | 1,800–2,200 additions across 3 migrations, 4 models, 5 enums, ~14 scoring classes, 1 job, 1 seeder, fixtures, tests |
| 400-line budget risk | High |
| Chained PRs recommended | Yes — four work units, one commit and GO each |
| Delivery strategy | ask-on-risk |
| Chain strategy | WU1 → WU2 → WU3 → WU4, each independently revertible |

## Scope Guardrails

- Prerequisite: **CLA-540 merged locally first** (`country_code`,
  `cpv_codes`, `submission_deadline_at`). Do not start WU3 without it.
- Add only what `design.md` lists. No UI, no digest, no scheduler entry, no
  automatic dispatch, no new Composer dependency (`laravel/ai`,
  `pest-plugin-evals` excluded).
- Do not modify `Modules/Intelligence/Services/GeminiService.php`; reuse
  `GoogleServiceAccountAuthService` and `config('services.gemini')` only.
- Do not modify CLA-410/411/412/413 tables or mappers (CLA-540 owns the
  notice columns).
- No live Gemini call in any automated test; fixtures only.
- Do not touch `Modules/Cafca/**`, `Modules/Analytics/**`, root
  `composer.json` (unless a PSR-4 mapping is separately authorized),
  lockfiles, `.env*`, or unrelated working-tree changes.
- Weights and rubric values are seeded as a labelled management hypothesis;
  never auto-tune them.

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
| S1 | Parameters editable, versioned, audited |
| S2 | Costs only as explicit evidenced input |
| S3 | Categorical claims with verbatim evidence; cache by hash |
| S4 | AI error never satisfactory |
| S5 | Elimination only with explicit evidence + rule |
| S6 | Unknown never zero or guarantee |
| S7 | Explicit relevance primary; no_bid/lost neutral |
| S8 | Deterministic and idempotent |
| S9 | Parameters snapshot; append-only evaluations |
| S10 | Queued, not scheduled |
| S11 | No live model in tests |

## Work Unit 1 — Scoring configuration: parameters and cost assessments

**Dependency:** none (CLA-540 not required). **Finish boundary:** parameters
seeded and readable with a snapshot; cost assessments validated and
append-only. **Rollback boundary:** drop migration 1, remove models, enums,
seeder, tests.

- [ ] **RED — parameter contracts.** Add
  `Modules/Opportunities/tests/Feature/ScoringParameterTest.php`: seeder is
  idempotent and unregistered (no `DatabaseSeeder`/provider/migration
  reference); each key rejects a malformed value (weights not summing to 100,
  negative margin, unknown category, coverage outside 0–1); `current()`
  returns the latest row per key; `snapshot()` returns row ids; backoffice
  row without actor snapshot is rejected; update/delete raise
  `LogicException`. Trace: S1, S9. <!-- sdd-owner: implementation -->
- [ ] **RED — cost assessment contracts.** Add
  `Modules/Opportunities/tests/Feature/CostAssessmentTest.php`: valid lines
  persist; duplicate category, unknown category, `applies` without
  amount/currency, `not_applicable` without note, bad currency are rejected;
  append-only guard. Trace: S2. <!-- sdd-owner: implementation -->
- [ ] **GREEN — migration 1, models, enums, seeder, read model.** Add
  `database/migrations/2026_09_15_100000_create_opportunities_scoring_configuration_tables.php`,
  `Enums/ScoringParameterKey.php`, `Enums/CostCategory.php`,
  `Models/ScoringParameter.php`, `Models/CostAssessment.php`,
  `Scoring/ScoringParameters.php`,
  `database/seeders/OpportunityScoringParameterSeeder.php` with the initial
  values from `proposal.md`. Trace: S1, S2, S9. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — reversibility.** Extend `MigrationOwnershipTest` to the
  new migration count and prove `down()` drops both tables. Trace: S1.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — validation lives in one place.** Per-key value validation
  in `ScoringParameter`, line validation in `CostAssessment`; pint clean.
  <!-- sdd-owner: implementation -->

## Work Unit 2 — Evidence extraction with Gemini

**Dependency:** WU1 (none functionally; sequencing only). **Finish boundary:**
extractions recorded, validated, cached; failure paths explicit; no live
call. **Rollback boundary:** drop migration 2 (`opportunities_notice_extractions`),
remove extraction classes, fixtures, tests.

- [ ] **RED — extraction contracts.** Add
  `Modules/Opportunities/tests/Feature/NoticeEvidenceExtractionTest.php`
  with recorded fixtures under `tests/Fixtures/gemini/`: succeeded response ⇒
  claims stored and every quote verified; fabricated quote dropped and
  counted; `site_type` without evidence coerced to `unknown`; invalid country
  / deadline values dropped; request carries `responseSchema`,
  `responseMimeType = application/json`, `temperature = 0`, `seed`; HTTP 500
  after bounded retries ⇒ `failed` with `error_summary`; empty text / bad JSON
  ⇒ `failed`; missing token ⇒ `unavailable` and no request; same input hash ⇒
  `Http::assertSentCount(1)`; append-only guard. Trace: S3, S4, S11.
  <!-- sdd-owner: implementation -->
- [ ] **GREEN — extraction slice.** Add
  `database/migrations/2026_09_15_100001_create_opportunities_notice_extractions_table.php`,
  `Enums/ExtractionStatus.php`, `Models/NoticeExtraction.php`,
  `Scoring/Extraction/{NoticeEvidenceExtractor, ExtractionResult, ClaimsSchema,
  ClaimsValidator, RequirementKeyMap, GeminiStructuredClient,
  GeminiNoticeEvidenceExtractor}.php`. Bind the interface to the Gemini
  implementation in `OpportunitiesServiceProvider::register()` (a binding, not
  a dispatch). Trace: S3, S4. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — multilingual requirement mapping.** Fixture cases in
  NL/FR/DE/EN for `RequirementKeyMap` (VCA, turnover, references, insurance)
  and an unmapped requirement. Trace: S3, S5. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — client stays transport-only.** No claim logic in
  `GeminiStructuredClient`; prompt and schema versioned in `ClaimsSchema`.
  <!-- sdd-owner: implementation -->

## Work Unit 3 — Deterministic evaluator

**Dependency:** WU1, WU2, **CLA-540**. **Finish boundary:** evaluations
persisted with hard filter, axes, score, tier, profitability, snapshot and
hash; the ticket's acceptance list passes. **Rollback boundary:** drop
migration 3 (`opportunities_evaluations`), remove rules, axes, evaluator, tests.

- [ ] **RED — hard filter and axes.** Add `HardFilterTest` and
  `AxisScorerTest` as fixed-case tables: excluded country eliminates with
  evidence, null country does not; `NOT_AVAILABLE` eliminates, `UNKNOWN` /
  `PARTIALLY_VERIFIED` / unmapped flag only; technical rubric components
  incl. unknown CPV; economic paths (`value_unknown`, `foreign_currency`,
  `value_below_threshold`, complete assessment above/below threshold,
  incomplete assessment ⇒ unknown); temporal paths (null, passed, short,
  comfortable). Trace: S5, S6. <!-- sdd-owner: implementation -->
- [ ] **RED — evaluator acceptance list.** Add `OpportunityEvaluatorTest`:
  sports + brand without costs ⇒ no margin, `unknown_needs_review`;
  unfavourable complete costs ⇒ `below_threshold` + `economic_risk`;
  `lost`/`no_bid` change nothing (identical rows apart from context flags);
  identical inputs ⇒ one row; failed AI ⇒ `incomplete`, null score; new
  `min_margin` row ⇒ next evaluation uses it, previous untouched; irrelevant
  feedback ⇒ `deprioritized` with score kept; relevant feedback ⇒ override;
  no known axis ⇒ `needs_review`; mutation raises `LogicException`.
  Trace: S4, S6, S7, S8, S9. <!-- sdd-owner: implementation -->
- [ ] **GREEN — evaluator slice.** Add
  `database/migrations/2026_09_15_100002_create_opportunities_evaluations_table.php`, `Enums/{EvaluationTier,
  ProfitabilityStatus}.php`, `Models/OpportunityEvaluation.php`,
  `Scoring/EvaluationInput.php`, `Scoring/Rules/*`, `Scoring/Axes/*`,
  `Scoring/OpportunityEvaluator.php`. Trace: S5–S9. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — offline eval set.** Add `tests/Fixtures/scoring/eval-set/`
  (≥10 labelled notices in NL/FR/DE/EN with expected tier, flags and
  profitability) and `ScoringOfflineEvalTest` running validator + rubric with
  no HTTP. Trace: S6, S11. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — reason codes closed.** All `basis`/`flags` codes come from
  one enum-like constant list; schema CHECKs match the enums; pint clean.
  <!-- sdd-owner: implementation -->

## Work Unit 4 — Job, cross-slice verification and docs

**Dependency:** WU1–WU3. **Finish boundary:** the job evaluates end to end
against fixtures, is provably not automatic; documentation reflects tested
facts. **Rollback boundary:** remove the job and its test; revert doc edits.

- [ ] **RED — job contracts.** Add `EvaluateOpportunityJobTest`: dispatching
  for an opportunity with a faked model ingests one evaluation for the latest
  notice revision; absent from `schedule:list`; no `::dispatch` /
  job reference in the provider. Trace: S10. <!-- sdd-owner: implementation -->
- [ ] **GREEN — `Jobs/EvaluateOpportunityJob.php`.** `ShouldQueue`,
  transaction around extraction lookup + evaluation. Trace: S10.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — cross-slice run.** Full Opportunities suite serial;
  CLA-410/411/412/413/540 tests unchanged and green. Trace: S1–S11.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — docs with tested facts only.** Update
  `docs/opportunities-foundation.md`, `docs/ai/context-map.md`, `handoff.md`
  (new section, commit list, explicit non-goals: listwise, weight stability,
  immediate alert, UI, digest). <!-- sdd-owner: implementation -->

## Human-Controlled Gates (Not Implementation Tasks)

1. **Before apply:** explicit implementation authorization; confirm CLA-540
   is done before WU3; resolve the review-budget risk under `ask-on-risk`.
2. **Before each commit:** present the focused diff and test evidence for
   human technical GO.
3. **Before full suite:** explicitly authorize `composer test`.
4. **After commit, if authorized:** report the hash and wait for explicit GO
   before any Linear transition, before any manual job dispatch against real
   data, before any live provider comparison, and before any scheduler
   registration.

## Acceptance Traceability Summary

| Work unit | Coverage |
|---|---|
| 1 | S1, S2, S9 |
| 2 | S3, S4, S11 |
| 3 | S4, S5, S6, S7, S8, S9, S11 |
| 4 | S10, plus cross-slice S1–S11 |

## Explicit Non-authorization

No task is approved to start by the existence of this file. No tests,
database operations, model calls, commits, Linear writes beyond the ticket
state change already made, or application-code edits were performed while
creating this plan.

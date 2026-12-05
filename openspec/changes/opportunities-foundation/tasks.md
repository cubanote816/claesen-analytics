# CLA-410 Opportunities Foundation — Implementation Task Plan

This plan converts the approved design into strict-TDD implementation slices. It does **not** authorize apply, code changes, command execution, commits, pull requests, deployment, or Linear updates.

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | 2,800–4,000 additions + deletions across roughly 55–65 files |
| 400-line budget risk | High |
| Chained PRs recommended | Yes |
| Suggested split | Candidate PR 1 module registration → PR 2 source/process/buyer → PR 3 notices/lots/revisions → PR 4 exposure/feedback → PR 5 pursuit/outcomes → PR 6 declarative configuration → PR 7 rollback/docs hardening |
| Delivery strategy | ask-on-risk |
| Chain strategy | pending |

Decision needed before apply: Yes
Chained PRs recommended: Yes
Chain strategy: pending
400-line budget risk: High

The candidate boundaries are one honest slicing pass, not a selected chain strategy. Before apply, a human must choose `stacked-to-main` or `feature-branch-chain`, or explicitly accept `size:exception`; this plan selects none. If a cohesive slice still exceeds 400 changed lines, report its actual additions plus deletions rather than compressing code or separating tests from production behavior.

## Scope Guardrails

- Implement exactly the 13 approved models/tables, ten backed enums, six dependency-ordered migrations, one append-only concern, factories, module registration, Core compatibility expectation, and focused tests defined by `design.md`.
- Keep the module inert: no route, API, config, view, Filament, policy, service, command, job, queue, mail, notification, scheduler, connector, AI, analytics, or seed surface.
- Do not add `Contact`, a generic evidence entity, EAV, a rules engine, score/evaluator/history tables, source payload storage, cross-source merging, or any other domain entity or requirement.
- Do not touch `Modules/Cafca/**`, `Modules/Analytics/**`, root `composer.json`, root `composer.lock`, dependency lockfiles, `.env*`, or unrelated working-tree changes.
- Use the default local MySQL connection only. No SQL Server availability, relationship, or write is allowed.
- Keep each test, migration, model, enum, concern, and factory in the same work unit as the behavior it proves.

## Verification Command Policy

- **Focused commands planned for RED/GREEN loops:** `php artisan test <single-test-path>` or one single-process `php artisan test --filter='<bounded regex>'`. These do not invoke the Composer script's `config:clear`; DB-backed tests still require the isolated MySQL 8.4 test database and must not run concurrently.
- **DDL-focused command:** only the dedicated `MigrationOwnershipTest.php`, whose test code applies and reverses the Opportunities migration path and restores schema in `finally`. It must use an isolated test database and preserve unrelated sentinel schema/data.
- **Broader module command after slices:** `php artisan test --testsuite=Modules --filter=Opportunities`, run serially on MySQL 8.4.
- **Full-suite command, only after explicit approval:** `composer test`. The root script runs `php artisan config:clear` before `php artisan test`, so it mutates the configuration cache. Record cache state and authorization before using it; do not use it casually as a focused loop.
- No command in this document has been run during planning.

## Acceptance Keys

| Key | Approved requirement |
|---|---|
| R1 | Operationally inert module discovery |
| R2 | Separate process, notice, and lot identities |
| R3 | Source-scoped opaque identity and no inferred merging |
| R4 | Buyer provenance without fabricated identity |
| R5 | Provenance, evidence, and distinct timestamps |
| R6 | Unknown, pending, zero, incomplete-money, and non-affirmative semantics |
| R7 | Attributed relevance feedback and exposure context |
| R8 | Independent pursuit decisions |
| R9 | Independent evidence-backed outcomes and non-cascading histories |
| R10 | Declarative capability registry |
| R11 | Bounded declarative commercial preferences |
| R12 | Inactive/unconfirmed digest recipients with no delivery behavior |
| R13 | Local schema ownership and CAFCA isolation |
| R14 | Reversible owned migrations |
| R15 | Representative safe factories and foundation acceptance coverage |

## Candidate Work Unit 1 — Inert Module Registration

**Dependency:** approved artifacts only. **Finish boundary:** Opportunities is enabled/discovered and contributes migrations only. **Rollback boundary:** remove its status/metadata/provider/Core expectation without touching domain data because no domain migration exists in this unit.

- [ ] **RED — discovery and inertness.** Add failing expectations in `Modules/Core/tests/Feature/Laravel13ModulesCompatibilityTest.php` and new `Modules/Opportunities/tests/Feature/ModuleInertnessTest.php` for Opportunities in the complete enabled-module list and for zero Opportunities routes, Filament resources, commands, schedules, jobs, mailables, notifications, connectors, seeders, or external-service registrations; capture failure as missing module rather than weakening the prior-module assertions. Focused verification: `php artisan test --filter='(Laravel13ModulesCompatibilityTest|ModuleInertnessTest)'`. Depends on: none. Trace: R1, R13, R15. <!-- sdd-owner: implementation -->
- [ ] **GREEN — minimal provider and module metadata.** Create only `Modules/Opportunities/module.json`, `Modules/Opportunities/composer.json`, and `Modules/Opportunities/Providers/OpportunitiesServiceProvider.php`; make `boot()` load `Modules/Opportunities/database/migrations`, keep `register()`/`provides()` empty, add no generated providers or operational directories, register `Opportunities: true` in `modules_statuses.json`, and add it to `Laravel13ModulesCompatibilityTest::EXPECTED_MODULES`. Focused verification: rerun `php artisan test --filter='(Laravel13ModulesCompatibilityTest|ModuleInertnessTest)'` and retain the GREEN result. Depends on: Work Unit 1 RED. Trace: R1, R13. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — prove enablement is inert.** Extend `Modules/Opportunities/tests/Feature/ModuleInertnessTest.php` with positive provider/migration-path discovery and negative namespace/file-surface assertions while preserving every previously expected Core module; use framework fakes or container inspection only and make no real HTTP, mail, queue, scheduler, connector, AI, or Cafca call. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/ModuleInertnessTest.php`. Depends on: Work Unit 1 GREEN. Trace: R1, R12, R13, R15. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — remove scaffold overgrowth.** Review only `Modules/Opportunities/module.json`, `Modules/Opportunities/composer.json`, `Modules/Opportunities/Providers/OpportunitiesServiceProvider.php`, `modules_statuses.json`, and the two registration tests; delete any generated route/event/config/view/command/seeder references and confirm root dependency manifests are unchanged. Focused verification: `php artisan test --filter='(Laravel13ModulesCompatibilityTest|ModuleInertnessTest)'`. Depends on: Work Unit 1 TRIANGULATE. Trace: R1, R13. <!-- sdd-owner: implementation -->

## Candidate Work Unit 2 — Source, Process, and Buyer Identity

**Dependency:** Work Unit 1. **Finish boundary:** three local identity models have source-consistent, case-sensitive constraints and safe factories. **Rollback boundary:** reverse migration 2 then migration 1; registration remains valid and inert.

- [ ] **RED — identity/schema contracts.** Create `Modules/Opportunities/tests/Feature/SourceIdentityTest.php` with failing cases for source namespace uniqueness, same external process/buyer IDs across sources, duplicate IDs within one source, binary case/punctuation/leading-zero distinctions, nullable process ID/real OCID, duplicate display names, observation ordering, unknown buyer, local connection, and identity immutability. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/SourceIdentityTest.php`. Depends on: Work Unit 1. Trace: R3, R4, R5, R6, R13, R15. <!-- sdd-owner: implementation -->
- [ ] **GREEN — first two migrations and identity models.** Add dependency-ordered `Modules/Opportunities/database/migrations/*_create_opportunities_sources_table.php` and `*_create_opportunities_processes_and_buyers_tables.php`; add `Modules/Opportunities/Models/{OpportunitySource,Opportunity,Buyer}.php` and matching `Modules/Opportunities/database/factories/{OpportunitySourceFactory,OpportunityFactory,BuyerFactory}.php` with exact design columns, binary collations, checks, composite support keys/FKs, archive fields, explicit tables, local `newFactory()`, casts, relationships, and insertion-only source identity semantics. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/SourceIdentityTest.php`. Depends on: Work Unit 2 RED. Trace: R3, R4, R5, R6, R13, R15. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — distinguish identity edge cases.** Extend `SourceIdentityTest.php` to prove `ABC`, `abc`, `001`, and `1` remain distinct, `NULL` process IDs can coexist, duplicate titles/names never merge, source-inconsistent relationships fail at the DB boundary, and archive/configuration updates do not permit namespace/external-ID mutation. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/SourceIdentityTest.php`. Depends on: Work Unit 2 GREEN. Trace: R3, R4, R6, R13. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — keep identity behavior explicit.** Refine only the three identity models/factories and first two migrations; centralize identity guarding only if repeated behavior is proven without introducing a new entity or generic repository, retain named constraints under MySQL limits, and keep factory defaults non-affirmative. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/SourceIdentityTest.php`. Depends on: Work Unit 2 TRIANGULATE. Trace: R3, R4, R15. <!-- sdd-owner: implementation -->

## Candidate Work Unit 3 — Notices, Lots, Revisions, and Provenance

**Dependency:** Work Unit 2. **Finish boundary:** immutable source revisions preserve identity, evidence, timestamps, and money semantics. **Rollback boundary:** reverse migrations 4 and 3, leaving source/process/buyer tables intact.

- [ ] **RED — procurement structure and provenance.** Create `Modules/Opportunities/tests/Feature/ProcurementStructureTest.php` and `Modules/Opportunities/tests/Feature/ProvenanceAndMoneySemanticsTest.php` with failing cases for multiple notices/lots, nullable revision identity uniqueness, lot snapshots tied to the same opportunity/notice, duplicate titles, earlier-evidence preservation, bounded/sanitized locators and SHA-256, distinct source/application times, absent payload columns, and immutable historical rows. Focused verification: `php artisan test --filter='(ProcurementStructureTest|ProvenanceAndMoneySemanticsTest)'`. Depends on: Work Unit 2. Trace: R2, R3, R5, R6, R13, R15. <!-- sdd-owner: implementation -->
- [ ] **GREEN — notice/lot schema, enums, models, and factories.** Add `*_create_opportunities_notices_and_lots_tables.php` and the lot-revision portion of `*_create_opportunities_lot_revisions_and_exposures_tables.php`; create `Modules/Opportunities/Enums/OpportunityStatus.php`, models `Modules/Opportunities/Models/{OpportunityNotice,OpportunityLot,OpportunityLotRevision}.php`, and their factories with generated `revision_scope_key`, exact composite FKs/unique keys/checks, decimal-string and immutable-datetime casts, no `updated_at` on snapshots, and only bounded locator/hash provenance. Focused verification: `php artisan test --filter='(ProcurementStructureTest|ProvenanceAndMoneySemanticsTest)'`. Depends on: Work Unit 3 RED. Trace: R2, R3, R5, R6, R13, R15. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — money, revision, and FK edge cases.** Add factory states and tests for unknown, known-zero, known-positive, and amount-without-currency values; prove a later revision coexists, duplicate same notice/revision context fails, same ID in another source succeeds, buyer/source and lot/notice/opportunity mismatches fail, and no synthetic OCID or full payload is stored. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/ProvenanceAndMoneySemanticsTest.php`. Depends on: Work Unit 3 GREEN. Trace: R2, R3, R4, R5, R6, R15. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — establish append-only behavior after duplication is proven.** Create `Modules/Opportunities/Models/Concerns/GuardsAppendOnlyRecords.php`, apply it to `OpportunityNotice` and `OpportunityLotRevision`, verify Eloquent update/delete throws `LogicException`, and avoid a polymorphic history base or generic evidence model. Focused verification: `php artisan test --filter='(ProcurementStructureTest|ProvenanceAndMoneySemanticsTest)'`. Depends on: Work Unit 3 TRIANGULATE. Trace: R2, R5, R14. <!-- sdd-owner: implementation -->

## Candidate Work Unit 4 — Exposure and Relevance Feedback

**Dependency:** Work Unit 3. **Finish boundary:** exposure context and attributed feedback are append-only and cannot create commercial state. **Rollback boundary:** remove feedback first, then exposure; prior procurement history remains.

- [ ] **RED — exposure/feedback contracts.** Create `Modules/Opportunities/tests/Feature/RelevanceFeedbackTest.php` with failing cases for closed digest/review-queue contexts, one-based or null rank, optional same-opportunity notice/lot context, repeated feedback history, required actor snapshot/time, nullable reason, absent-feedback semantics, and no pursuit/outcome side effects. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/RelevanceFeedbackTest.php`. Depends on: Work Unit 3. Trace: R6, R7, R9, R15. <!-- sdd-owner: implementation -->
- [ ] **GREEN — exposure and feedback persistence.** Complete exposure creation in `*_create_opportunities_lot_revisions_and_exposures_tables.php`, add exposure/feedback tables in `*_create_opportunities_feedback_decisions_and_outcomes_tables.php`, create enums `Modules/Opportunities/Enums/{ExposureContextType,RelevanceAssessment}.php`, models `Modules/Opportunities/Models/{OpportunityExposure,Feedback}.php`, and matching factories with exact composite FKs, Core-user snapshot attribution, no `updated_at`, and the append-only concern. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/RelevanceFeedbackTest.php`. Depends on: Work Unit 4 RED. Trace: R2, R6, R7, R9, R13, R15. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — reject context and implication errors.** Extend `RelevanceFeedbackTest.php` to reject rank zero, cross-opportunity notice/lot/exposure links, and unsupported context values; prove irrelevant feedback leaves pursuit/outcome tables empty, deleting a Core user nulls only the live FK while retaining the snapshot, and no real named person is introduced. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/RelevanceFeedbackTest.php`. Depends on: Work Unit 4 GREEN. Trace: R6, R7, R9, R12, R13. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — retain the minimal exposure shape.** Review only the exposure/feedback migration sections, enums, models, factories, concern usage, and test; remove arbitrary metadata, recipient/query/score/user-agent fields, polymorphic subjects, and duplicated append-only logic. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/RelevanceFeedbackTest.php`. Depends on: Work Unit 4 TRIANGULATE. Trace: R7, R9. <!-- sdd-owner: implementation -->

## Candidate Work Unit 5 — Pursuit and Commercial Outcome Histories

**Dependency:** Work Unit 4. **Finish boundary:** pursuit and outcome histories are separately attributable, append-only, and evidence constrained. **Rollback boundary:** drop outcomes and pursuit rows without touching feedback/exposures or source history.

- [ ] **RED — independent commercial histories.** Create `Modules/Opportunities/tests/Feature/CommercialHistorySeparationTest.php` with failing cases for no row versus explicit unknown, pending versus No Bid, Bid/No Bid attribution, Won/Lost evidence and outcome time, notice/opportunity consistency, retained actor snapshots, and non-cascading feedback/pursuit/outcome behavior. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/CommercialHistorySeparationTest.php`. Depends on: Work Unit 4. Trace: R6, R8, R9, R15. <!-- sdd-owner: implementation -->
- [ ] **GREEN — pursuit/outcome schema, enums, models, and factories.** Complete `*_create_opportunities_feedback_decisions_and_outcomes_tables.php`; create `Modules/Opportunities/Enums/{PursuitState,CommercialOutcomeState}.php`, models `Modules/Opportunities/Models/{PursuitDecision,CommercialOutcome}.php`, and matching factories with exact evidence fields/checks, Core-user live/snapshot attribution, domain timestamps, composite evidence-notice FKs, no `updated_at`, and append-only guards. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/CommercialHistorySeparationTest.php`. Depends on: Work Unit 5 RED. Trace: R5, R6, R8, R9, R13, R15. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — prove non-cascading negative and affirmative cases.** Add tests showing pending is neither unknown nor No Bid, No Bid creates no Lost row, irrelevant creates no pursuit row, Won/Lost without both outcome time and qualifying evidence fails, unknown/not-yet-known remain non-affirmative, and later outcomes never rewrite prior feedback or pursuit records. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/CommercialHistorySeparationTest.php`. Depends on: Work Unit 5 GREEN. Trace: R6, R8, R9. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — share conventions without generic history.** Consolidate only repeated append-only guard use and naming conventions across `Feedback`, `PursuitDecision`, and `CommercialOutcome`; retain separate tables/models/enums and concrete relationships, and add no current-state service/cache or polymorphic subject. Focused verification: `php artisan test --filter='(RelevanceFeedbackTest|CommercialHistorySeparationTest)'`. Depends on: Work Unit 5 TRIANGULATE. Trace: R7, R8, R9. <!-- sdd-owner: implementation -->

## Candidate Work Unit 6 — Declarative Configuration and Recipient Safety

**Dependency:** Work Unit 5. **Finish boundary:** capabilities/preferences/recipients persist safely with no evaluator, seed, or delivery behavior. **Rollback boundary:** drop only configuration tables; all procurement/history tables remain.

- [ ] **RED — bounded configuration contracts.** Create `Modules/Opportunities/tests/Feature/DeclarativeConfigurationTest.php` with failing cases for unique capability keys, draft defaults, exact preference scope/dimension/type/value/disposition pairing, null-safe global duplicate rejection, invalid expression/JSON/threshold rejection, inactive preference default, encrypted recipient round-trip, confirmation/activation checks, zero seeded/active recipients, and no delivery side effect. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/DeclarativeConfigurationTest.php`. Depends on: Work Unit 5. Trace: R10, R11, R12, R15. <!-- sdd-owner: implementation -->
- [ ] **GREEN — configuration migration, enums, models, and factories.** Add `*_create_opportunities_configuration_tables.php`; create enums `Modules/Opportunities/Enums/{CapabilityStatus,CommercialPreferenceScope,CommercialPreferenceDimension,CommercialPreferenceValueType,CommercialPreferenceDisposition}.php`, models `Modules/Opportunities/Models/{CapabilityRegistryEntry,CommercialPreference,DigestRecipient}.php`, and matching factories with generated `scope_source_key`, allow-listed scalar validation, exact DB checks/uniques, encrypted recipient casts, inactive/unconfirmed unnamed defaults, and no seeders or Mailing relationship. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/DeclarativeConfigurationTest.php`. Depends on: Work Unit 6 RED. Trace: R10, R11, R12, R13, R15. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — reject overbroad rules and unsafe recipients.** Extend `DeclarativeConfigurationTest.php` for global/source coexistence, exact duplicate rejection, lowercase/invalid country codes, invalid category slugs, arbitrary formulas/SQL/serialized/JSON values, active-but-unconfirmed recipients, and factory defaults containing none of Bert Bertels, Bert Kenis, Orelvys, or any real person; assert no mail, notification, queue, command, schedule, or external call. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/DeclarativeConfigurationTest.php`. Depends on: Work Unit 6 GREEN. Trace: R10, R11, R12. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — preserve declarative boundaries.** Review only the configuration migration, five enums, three models/factories, and test; remove operators, weights, scores, thresholds, formulas, evaluator methods, effective dates, history/versioning, delivery methods, searchable plaintext personal data, and unrelated configuration abstractions. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/DeclarativeConfigurationTest.php`. Depends on: Work Unit 6 TRIANGULATE. Trace: R10, R11, R12. <!-- sdd-owner: implementation -->

## Candidate Work Unit 7 — Cross-slice Migration, Rollback, Documentation, and Review Readiness

**Dependency:** Work Units 1–6. **Finish boundary:** all approved contracts pass together, rollback preserves unrelated data, and project handoff accurately describes an inert foundation. **Rollback boundary:** documentation is independently revertible; application rollback disables module registration and reverses only the six owned migrations in reverse order after approved data preservation.

- [ ] **RED — migration ownership sentinel.** Create `Modules/Opportunities/tests/Feature/MigrationOwnershipTest.php` that first demonstrates the missing end-to-end guarantee: establish unrelated local sentinel schema/data, apply only the six Opportunities migration files, inspect tables/FKs/connections, reverse only those files, and restore schema in `finally`; expected RED must identify an owned migration/order/constraint gap without running another DB process. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/MigrationOwnershipTest.php` on isolated MySQL 8.4 only. Depends on: Work Units 1–6. Trace: R13, R14, R15. <!-- sdd-owner: implementation -->
- [ ] **GREEN — make the six-migration lifecycle reversible.** Correct only `Modules/Opportunities/database/migrations/*` and directly affected Opportunities models/tests so parent-before-child creation and exact reverse drops pass, all index names fit MySQL limits, no foreign-key checks are globally disabled, no `users`/other-module table is altered, and no SQL Server connection is needed. Focused verification: `php artisan test Modules/Opportunities/tests/Feature/MigrationOwnershipTest.php`. Depends on: Work Unit 7 RED. Trace: R13, R14. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — run the serial cross-slice acceptance set.** Execute, only after apply authorization, `php artisan test --testsuite=Modules --filter=Opportunities` and the focused Core compatibility test in one process; capture test/assertion counts and prove all 13 tables/models, ten enums, 13 factories, append-only behavior, same-ID/different-source success, same-context duplicate rejection, inertness, zero recipients, CAFCA isolation, and sentinel survival. Do not substitute concurrent path runs or `composer test`. Depends on: Work Unit 7 GREEN. Trace: R1–R15. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — cross-slice consistency without scope growth.** Review `Modules/Opportunities/{Enums,Models,Models/Concerns,Providers,database/factories,database/migrations,tests}/**`, module metadata, `modules_statuses.json`, and the Core expectation for exact design naming, concrete relationship types, safe casts/defaults, duplicated logic, FK/index clarity, and absence of prohibited operational/Cafca/Analytics/root-dependency surfaces; rerun `php artisan test --testsuite=Modules --filter=Opportunities`. Depends on: Work Unit 7 TRIANGULATE. Trace: R1–R15. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — update protocol documentation with tested facts only.** After implementation verification, update `handoff.md` with CLA-410 status/branch/test evidence and next gate, add the Opportunities module/provider/local-only boundary to `docs/ai/context-map.md`, update `CLAUDE.md` only if the macro module state truly changed, and create or update `docs/opportunities-foundation.md` as the module handoff with the 13-model boundary, inertness, rollback, and explicit non-goals; do not claim Done, deployment, recipient authorization, or operational capability. Focused verification: review these four Markdown paths against `proposal.md`, `specs/foundation/spec.md`, `design.md`, and recorded test output; no documentation command is required. Depends on: Work Unit 7 cross-slice REFACTOR. Trace: R1–R15. <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — final rollback and no-side-effect verification.** On isolated MySQL 8.4, use `MigrationOwnershipTest.php` to verify six-migration apply/reverse/apply order, unrelated sentinel survival, zero seeded recipients, no SQL Server query, and no registered Opportunities route/resource/command/job/mail/notification/schedule/connector; then rerun the focused Opportunities and Core module tests and document the rollback boundary. `composer test` remains optional and separately gated because it clears config cache. Depends on: all prior tasks. Trace: R1, R12, R13, R14, R15. <!-- sdd-owner: implementation -->

## Human-Controlled Gates (Not Implementation Tasks)

1. **Before apply:** obtain explicit implementation authorization and resolve the High review-budget risk under `ask-on-risk`; chain strategy remains `pending`, and no `size:exception` is inferred.
2. **Before each candidate PR/commit:** confirm the chosen delivery strategy, inspect actual changed-line count and unrelated changes, keep tests with production files, and verify the work-unit start/finish/rollback boundary.
3. **Before full suite:** explicitly authorize `composer test` with awareness that it executes `php artisan config:clear`; record pre/post cache handling and do not run it concurrently with DB tests.
4. **Before commit:** present the focused diff and Test Gate evidence for human technical GO. A dedicated CLA-410 commit is never automatic.
5. **After commit, if authorized:** report the hash and wait for explicit technical GO before any Linear `Done` transition. No Linear write, push, merge, deploy, migration, or service operation is authorized by this plan.

## Acceptance Traceability Summary

| Work unit | Primary acceptance coverage |
|---|---|
| 1 | R1, R13, R15 |
| 2 | R3–R6, R13, R15 |
| 3 | R2–R6, R13–R15 |
| 4 | R6, R7, R9, R12, R13, R15 |
| 5 | R5, R6, R8, R9, R13, R15 |
| 6 | R10–R13, R15 |
| 7 | R1–R15, including cross-slice rollback and inertness |

## Explicit Non-authorization

No task is approved to start by the existence of this file. No tests, database operations, services, installs, commits, Linear writes, subagents, or application-code edits were performed while creating this plan.

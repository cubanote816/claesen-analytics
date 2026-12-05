# CLA-418 — Review workspace: OpportunityResource + feedback events — OPP-007

## Proposal

Add a read-only `OpportunityResource` to the Filament admin panel, restricted
to `super_admin`/`admin`, showing every ingested opportunity with its latest
notice data and its latest `OpportunityEvaluation` (CLA-417, Done). Add three
one-click actions on the opportunity's view page — relevance feedback,
Bid/No-Bid decision, Won/Lost outcome — each inserting a new row into the
existing append-only `Feedback`/`PursuitDecision`/`CommercialOutcome` tables
(CLA-410). Fire a new Analytics event on every action. Show an AI Act Art. 50
disclosure badge next to the AI-generated evaluation.

## Problem

CLA-417 computes an explainable score for every evaluated opportunity, but
nothing today can display it or capture a human reaction to it —
`Modules/Opportunities` is still Filament-invisible by deliberate design
(`ModuleInertnessTest::test_opportunities_contributes_no_filament_resources`).
Two named business reviewers (Bert Bertels, Bert Kenis) are expected to
review opportunities and record relevance/pursuit/outcome feedback from the
first use, but there is no surface to do that. Without this, the module's
own append-only feedback tables (already schema-complete since CLA-410)
never receive a single real row.

## Research (verified 2026-09-17/18)

- `app/Providers/Filament/AdminPanelProvider.php:167-177` discovers Filament
  resources per enabled module directory automatically
  (`discoverResources(in: module_path($name,'Filament/Resources'), for: "Modules\\{$name}\\Filament\\Resources")`)
  — adding the directory is sufficient, no provider edit required.
- `Modules/FieldOps/Filament/Resources/FoClientResource.php:30-33` is the
  exact `canAccess(): bool { return auth()->user()?->hasAnyRole(['super_admin','admin']) ?? false; }`
  pattern to copy, already used by 10 other resources in this repo. This
  composes independently of `User::hasPanelAccess()`/`EnsurePanelAccess`
  (project `CLAUDE.md` rule #5) — the coarse "can enter the panel at all"
  gate is separate from `canAccess()`'s per-resource gate.
- `Modules/Opportunities/database/migrations/2026_09_11_100004_create_opportunities_feedback_decisions_and_outcomes_tables.php:36-39`
  proves the `opportunities_feedback.assessment` CHECK is hand-written SQL
  (`CHECK (assessment IN ('relevant', 'irrelevant'))`), not generated from the
  `RelevanceAssessment` PHP enum — adding a third value requires a real
  migration, not just a new enum case.
- The same migration's lines 101-108 show `opportunities_commercial_outcomes`
  already enforces "Won/Lost requires `outcome_at` + at least one evidence
  field" at the DB level
  (`CHECK (state NOT IN ('won','lost') OR (outcome_at IS NOT NULL AND (evidence_notice_id IS NOT NULL OR evidence_locator IS NOT NULL OR evidence_sha256 IS NOT NULL)))`)
  — the new Won/Lost action's form must collect this, not invent a separate
  rule.
- `Modules/Opportunities/Models/OpportunityExposure.php` and its
  `Enums/ExposureContextType.php` already ship a `ReviewQueue` case
  (`context_key`, `ranking_position`) from CLA-410 — position/context capture
  for this exact review-workspace use case already exists; this ticket
  reuses it, it does not invent new position-tracking infrastructure.
- `Modules/Analytics/Services/EventTracker.php` has one public method,
  `track()`, which calls `RecordAppEventJob::dispatch([...])` with no
  `->afterCommit()` chained (`Modules/Analytics/Jobs/RecordAppEventJob.php`
  does not implement `ShouldQueueAfterCommit` either) — a manual call from
  inside a DB transaction can race an uncommitted row; this will be the first
  manual (non-observer) call site of `EventTracker` in the repo, so the
  ordering must be handled explicitly rather than copied from precedent.
- `Modules/Opportunities/tests/Feature/RelevanceFeedbackTest.php` and
  `CommercialHistorySeparationTest.php` already lock in: feedback/pursuit/
  outcome are three independent append-only histories that never imply or
  mutate one another; multiple feedback rows on the same exposure are
  retained as history, never overwritten. This proposal's discrepancy-display
  requirement follows directly from these existing invariants — it needs no
  new mechanism, only a read view.

## Objectives

- Give `super_admin`/`admin` a working view of every ingested opportunity and
  its evaluation.
- Capture relevance / pursuit / commercial-outcome feedback from the first
  use, append-only, attributable to an actor and a review-queue exposure.
- Make every feedback action observable via the existing Analytics event
  catalog, without adding a second telemetry mechanism.
- Disclose the AI-generated nature of the evaluation per AI Act Art. 50.

## Scope

### Relevance scale (schema change, confirmed with the user)

Extend `RelevanceAssessment` from 2 to 3 values by adding `NotSure`. Requires
a migration that drops and re-adds the `opportunities_feedback_assessment_allowed`
CHECK constraint (see Research). `down()` restores the 2-value CHECK.

### Feedback reason catalog (confirmed with the user: plain enum, not a
DB-backed versioned table)

New `Modules\Opportunities\Enums\FeedbackReasonCategory` (service fit,
cost/margin, travel, temporal capacity, deadline, other) + one nullable
`reason_category` column on `opportunities_feedback` with its own CHECK.
Free text stays in the existing `reason` column, required only when the
category is "other". This mirrors the existing style of
`RelevanceAssessment`/`PursuitState`/`CommercialOutcomeState` (enum + CHECK),
not the heavier `ScoringParameter` pattern (DB-backed, versioned,
actor-audited) — rejected because nothing can edit this catalog from the
backoffice yet and no ticket exists to add that.

### `OpportunityResource` (`Modules/Opportunities/Filament/Resources/`)

Read-only list + view (no create/edit through Filament's own CRUD). Table
and infolist show the opportunity's latest notice (title, description,
value, country, CPV, deadline) and latest evaluation (tier, fit_score,
evidence coverage, profitability), both resolved via new
`Opportunity::latestNotice()`/`latestEvaluation()` `hasOne(...)->latestOfMany(...)`
relations, eager-loaded to avoid N+1. AI Act Art. 50 badge ("Generado por
IA") next to the evaluation display.

### Three feedback actions

Each a `Filament\Actions\Action` on the view page, delegating to a new
`Modules\Opportunities\Services\OpportunityFeedbackService` method (never
writing Eloquent directly from the Filament closure, per the existing
`MaintenanceRequestService` convention):

1. **Relevance** → `Feedback` (3-value assessment, optional reason category +
   free text), linked to an `OpportunityExposure` (`context_type =
   ReviewQueue`, reused per opportunity via `firstOrCreate`, not created
   per click).
2. **Bid/No-Bid** → `PursuitDecision` (existing 4-value enum, unchanged).
3. **Won/Lost** → `CommercialOutcome` (existing 4-value enum, unchanged),
   collecting `outcome_at` + at least one evidence field when the state is
   won/lost, validated in the Service ahead of the DB CHECK.

Each action fires `EventName::OpportunityFeedbackGiven` (new catalog case)
via `EventTracker::track()` after its transaction commits.

### Discrepancy visibility

Three independent read-only history views (RelationManagers), one per axis,
never merged into a single interleaved feed — consistent with
`CommercialHistorySeparationTest`'s existing invariant that these three
histories must not imply or mutate one another. A conflicting second
`Feedback` row from a different reviewer is simply the next row in that
axis's history; nothing overwrites it.

## Non-goals

- **Exploration slots** (selective-labels bias mitigation, reserved
  low-score ranking positions) — deferred. It depends on a ranking/digest
  mechanism (CLA-419) that does not exist yet; building it now means
  designing that mechanism prematurely. Tracked as a future ticket dependent
  on CLA-419.
- The digest itself (CLA-419, Backlog).
- Any UI to edit `CommercialPreference` (CLA-415, Backlog).
- Contract DNA field mapping (CLA-416, Backlog).
- Any change to `PursuitState` or `CommercialOutcomeState` — both stay as-is.
- A unified cross-axis timeline merging feedback/pursuit/outcome into one
  feed.
- Making the feedback reason catalog editable from the backoffice (would
  require the DB-backed pattern explicitly rejected above).
- Any change to `RecordAppEventJob`, `StoreAppEventRequest`, or the public
  `/api/v1/events` ingestion endpoint.
- Assigning roles to the two named reviewers' accounts, or sending
  invitations — out of scope for this technical ticket.

## Acceptance outcomes

- `super_admin`/`admin` can open `OpportunityResource`, see every ingested
  opportunity (not only a selected subset) with its latest notice and
  evaluation data.
- All other roles (`viewer`, `financial_manager`, `hr_manager`,
  `project_manager`, `technician`, `client`) and unauthenticated users are
  denied both navigation and direct URL access.
- Each of the 3 actions inserts exactly one new row, never edits an existing
  one; a rejected Won/Lost submission (no evidence) never reaches the
  database.
- Two conflicting feedback rows from different reviewers both persist and
  are both visible; neither silently wins.
- Every successful action dispatches exactly one `RecordAppEventJob` with
  `EventName::OpportunityFeedbackGiven`, and zero dispatches occur if the
  underlying transaction fails.
- The AI Act badge is present wherever the evaluation score/reasoning is
  shown.

## Measurable success

Existing Opportunities suite (417 tests as of CLA-417's close) stays green;
this ticket's new tests (RBAC matrix, three actions, event-ordering,
migration reversibility) all pass; `pint --test` clean on touched files.

## Dependencies

- CLA-417 (Scoring v1) — Done. `OpportunityEvaluation` is the data this
  resource displays.
- CLA-410/411/412/413/540 — Done. Provide the underlying append-only tables
  and enriched notice fields this resource reads/writes.
- Not dependent on CLA-419 (digest) — explicitly deferred, see Non-goals.

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| Manual `EventTracker` call races an uncommitted DB row (first such call site in the repo) | Fire only after `DB::transaction()` returns; dedicated `OpportunityFeedbackEventTrackingTest` asserts zero dispatches on rollback |
| `OpportunityExposure`'s unique index `(context_type, context_key, opportunity_id)` rejects a naive repeated `create()` on a second feedback click | Service uses `firstOrCreate`, one exposure per opportunity's review-queue lifetime |
| `ModuleInertnessTest` regression risk — the module's "zero Filament resources" invariant is being deliberately broken | Remove only the one now-false assertion; document as the second precedent-setting narrowing (after CLA-412's `Jobs/` exception) so future contributors have a paper trail |
| Reason-catalog scope creep into a full configuration system | Explicitly rejected in Scope; plain enum, revisit only if a real editing need appears |

## Rollback

Each Work Unit is independently revertible (see `tasks.md`). Worst case:
drop `Modules/Opportunities/Filament/` entirely, drop the 2 new migrations,
remove the 2 new classes (`OpportunityLatestState`, `OpportunityFeedbackService`)
and the `Opportunity` relation additions, remove the `EventName` case. No
other module is touched.

## Alternatives considered

- **DB-backed versioned reason catalog** (mirroring `ScoringParameter`) —
  rejected: no backoffice UI exists yet to edit it, so the configurability
  buys nothing today; ~150-250 extra lines for a fixed 6-item list.
- **Unified cross-axis timeline** — rejected for this ticket: better UX
  arguably, but risks implying causality between three deliberately
  independent histories; not requested by the ticket's confirmed scope.
- **Including exploration slots now** — rejected: no ranking/digest exists
  to reserve slots within; would require designing that mechanism as an
  unplanned side effect of this ticket.
- **A single `latestOfMany` relation is skipped in favor of raw queries** —
  rejected: `hasOne(...)->latestOfMany(...)` is the native, sortable/
  searchable-in-Filament-tables tool for exactly this "one row, several
  fields" need; a manual query class would duplicate what Eloquent already
  does correctly.

## Delivery and review gate

Same as CLA-417: chained Work Units (see `tasks.md`), one commit and one
human GO per unit; `composer test` (full suite) only after separate explicit
authorization; no push, no PR, no deploy, no Linear transition without a
further explicit GO.

## References

- Linear: CLA-418 (OPP-007), CLA-417 (OPP-006, Done), CLA-410 (OPP-001,
  Done), CLA-540 (OPP-006a, Done).
- `openspec/changes/opportunities-scoring-v1/` — document shape and Work
  Unit convention this proposal follows.
- `docs/opportunities-foundation.md`, `handoff.md` — module history.

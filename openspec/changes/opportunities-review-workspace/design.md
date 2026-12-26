# CLA-418 — Design: Review workspace (OpportunityResource + feedback events)

## Context

`Modules/Opportunities` has no Filament surface (`ModuleInertnessTest`
enforces this). CLA-417 populates `opportunities_evaluations` but nothing
reads it. `opportunities_feedback`/`opportunities_pursuit_decisions`/
`opportunities_commercial_outcomes` (CLA-410) are schema-complete, tested,
and empty. This change adds the first write surface for those three tables
and the first read surface for evaluations, gated to `super_admin`/`admin`.

## Architecture (one resource, three independent append-only writes, one
shared exposure)

```
                     ┌────────────────────────────┐
                     │   OpportunityResource       │
                     │   (canAccess: super_admin/  │
                     │    admin only)              │
                     └──────────────┬───────────────┘
                                    │ reads (eager-loaded)
                 ┌──────────────────┼──────────────────┐
                 ▼                  ▼                  ▼
        latestNotice()      latestEvaluation()   feedback()/pursuitDecisions()/
        (hasOne,            (hasOne,             commercialOutcomes() (hasMany,
         latestOfMany)       latestOfMany)        history views)
                 │                  │                       ▲
                 └────────┬─────────┘                       │
                          │ display only                     │ append-only insert
                          ▼                                  │
                 ┌────────────────────┐   delegates    ┌─────┴──────────────────┐
                 │  ViewOpportunity   │ ─────────────▶ │ OpportunityFeedback     │
                 │  page: 3 header    │                │ Service (DB::transaction│
                 │  Actions           │                │  per method)            │
                 └────────────────────┘                └─────┬──────────────────┘
                                                               │ after commit
                                                               ▼
                                                    EventTracker::track(
                                                      OpportunityFeedbackGiven)
```

`OpportunityExposure` (already exists, CLA-410) sits between the Feedback
action and the `Feedback` row: one exposure row per opportunity's
review-queue lifetime (`context_type = ReviewQueue`), reused via
`firstOrCreate`, linked from every `Feedback` row created against that
opportunity from this resource.

## Schema

### `..._add_not_sure_to_opportunities_feedback_assessment.php`

| Change | Detail |
|---|---|
| Drop constraint | `opportunities_feedback_assessment_allowed` |
| Add constraint | `CHECK (assessment IN ('relevant', 'irrelevant', 'not_sure'))` |
| `down()` | Refuse (throw) if any `assessment = 'not_sure'` row exists, then restore the 2-value CHECK — same "real, tested rollback" standard as every other migration in this module |

No column changes — `assessment` is already `varchar(16)`, `'not_sure'` fits.

### `..._add_reason_category_to_opportunities_feedback.php`

| Column | Type | Notes |
|---|---|---|
| `reason_category` | `VARCHAR(32) NULL` | New, additive |

CHECK: `reason_category IN ('service_fit','cost_margin','travel','temporal_capacity','deadline','other') OR reason_category IS NULL`.
`down()` drops the CHECK then the column.

No FK, no new table — `MigrationOwnershipTest::OPPORTUNITIES_TABLES` needs no
new entry; only its migration-file count assertion changes (+2).

## Code layout (all under `Modules/Opportunities`, plus one enum case in
`Modules/Analytics`)

```
Enums/
  RelevanceAssessment.php          (+1 case: NotSure)
  FeedbackReasonCategory.php       (new: 6 cases)
Models/
  Opportunity.php                  (+5 hasMany, +2 hasOne latestOfMany)
  Feedback.php                     (+reason_category fillable/cast)
Support/
  OpportunityLatestState.php       (new: latest-per-axis + timeline read model)
Services/
  OpportunityFeedbackService.php   (new: 3 methods, transaction + afterCommit event)
Filament/
  Resources/
    OpportunityResource.php
    Opportunities/
      Pages/
        ListOpportunities.php
        ViewOpportunity.php        (3 header Actions + infolist + AI Act badge)
      RelationManagers/
        FeedbackHistoryRelationManager.php
        PursuitHistoryRelationManager.php
        CommercialOutcomeHistoryRelationManager.php
database/migrations/
  2026_09_18_100000_add_not_sure_to_opportunities_feedback_assessment.php
  2026_09_18_100001_add_reason_category_to_opportunities_feedback.php
tests/Feature/
  RelevanceAssessmentNotSureTest.php
  OpportunityLatestStateTest.php
  OpportunityFeedbackEventTrackingTest.php
  OpportunityResourceAuthorizationTest.php
  OpportunityResourceFeedbackActionsTest.php

Modules/Analytics/Enums/EventName.php  (+1 case: OpportunityFeedbackGiven)
```

## `Opportunity` relations (currently has none of these)

- `notices(): HasMany` — already exists.
- `feedback(): HasMany`, `pursuitDecisions(): HasMany`,
  `commercialOutcomes(): HasMany`, `evaluations(): HasMany` — plain, for the
  RelationManagers and `OpportunityLatestState`'s timeline.
- `latestNotice(): HasOne` = `$this->hasOne(OpportunityNotice::class)->latestOfMany('observed_at')`.
- `latestEvaluation(): HasOne` = `$this->hasOne(OpportunityEvaluation::class)->latestOfMany('evaluated_at')`.

`latestOfMany()` is chosen over a hand-rolled correlated subquery or the
`EvaluationInput::build()` manual-query idiom because the table needs
*several* fields from the same latest row (title, value, country, CPV,
deadline for the notice; tier, fit_score, evidence, profitability for the
evaluation) rendered as independently sortable/searchable Filament columns —
one eager-loaded relation covers all of them; five separate correlated
subqueries would not.

`OpportunityResource::table()`/`infolist()` eager-load both:
`->modifyQueryUsing(fn ($query) => $query->with(['latestNotice', 'latestEvaluation']))`.

## `OpportunityLatestState` (read model for the discrepancy view)

One class, `Modules/Opportunities/Support/OpportunityLatestState.php`, two
responsibilities per axis (feedback / pursuit / commercial outcome):

- `latest(Opportunity $opportunity): array` — the most recent row of each
  axis (by the axis's own domain timestamp: `assessed_at`, `decided_at`,
  `recorded_at`), or `null` per axis if none exists yet.
- `timeline(Opportunity $opportunity): array` — every row of each axis,
  newest first, for the three RelationManagers.

Deliberately **not** a merged/interleaved structure across axes — each axis
stays its own list, matching `CommercialHistorySeparationTest`'s standing
invariant that these histories must not imply or mutate one another. This
class only reads; it must never call `create()`/`update()`.

## `OpportunityFeedbackService`

```php
final class OpportunityFeedbackService
{
    public function recordRelevance(Opportunity $opportunity, User $actor, array $data): Feedback;
    public function recordPursuitDecision(Opportunity $opportunity, User $actor, array $data): PursuitDecision;
    public function recordCommercialOutcome(Opportunity $opportunity, User $actor, array $data): CommercialOutcome;
}
```

- Each method wraps its write in `DB::transaction()`, sets
  `actor_user_id`/`actor_user_id_snapshot` from `$actor`, and returns the
  created row.
- `recordRelevance` first resolves the exposure:
  `OpportunityExposure::firstOrCreate(['context_type' => ExposureContextType::ReviewQueue, 'context_key' => "review_queue:{$opportunity->id}", 'opportunity_id' => $opportunity->id], ['exposed_at' => now()])`
  — reused across repeated clicks on the same opportunity (the exposure
  table's unique index is `(context_type, context_key, opportunity_id)`, so a
  second click must not attempt a second `create()`).
- `recordCommercialOutcome` validates, before insert, that a `won`/`lost`
  state carries `outcome_at` plus at least one of
  `evidence_locator`/`evidence_sha256`/`evidence_notice_id` — throwing a
  `ValidationException` keyed to the offending field(s) so Filament renders
  it as a form error. The DB CHECK
  (`opportunities_outcome_affirmative_evidence`) remains the actual backstop;
  this is a pre-flight UX improvement, not a replacement for it.
- **Event firing happens after the transaction, never inside it**:
  ```php
  $row = DB::transaction(fn () => Feedback::create([...]));
  app(EventTracker::class)->track(
      EventName::OpportunityFeedbackGiven,
      AppSource::Backoffice,
      session()->getId(),
      $actor,
      entityType: 'Opportunity',
      entityId: (string) $opportunity->id,
      properties: ['feedback_type' => 'relevance', 'assessment' => $row->assessment->value],
  );
  return $row;
  ```
  `EventTracker::track()` is resolved via `app(EventTracker::class)` (no
  facade/binding exists for it — it's a plain autowired class, confirmed by
  inspecting `Modules/Analytics/Providers/AnalyticsServiceProvider.php`,
  which registers no binding for it).

## Filament Actions (form fields per action)

**Relevance** (`Action::make('recordRelevance')`)
- `Select::make('assessment')` — `RelevanceAssessment` cases (now 3), required.
- `Select::make('reason_category')` — `FeedbackReasonCategory` cases, nullable.
- `Textarea::make('reason')` — required only when `reason_category === 'other'`.

**Bid/No-Bid** (`Action::make('recordPursuitDecision')`)
- `Select::make('state')` — `PursuitState` cases (unchanged), required.
- `Textarea::make('rationale')` — optional.

**Won/Lost** (`Action::make('recordCommercialOutcome')`)
- `Select::make('state')` — `CommercialOutcomeState` cases (unchanged), required.
- `DateTimePicker::make('outcome_at')` — required when state is `won`/`lost`.
- `TextInput::make('evidence_locator')`, `TextInput::make('evidence_sha256')`,
  `Select::make('evidence_notice_id')` (options scoped to
  `->where('opportunity_id', $opportunity->id)`) — at least one required when
  state is `won`/`lost`, enforced in the Service (see above), not via
  Filament's per-field `required()` (the rule is "at least one of three", not
  "all three").
- `Textarea::make('rationale')` — optional.

All three: `Action::make(...)->schema([...])->action(function (array $data) { app(OpportunityFeedbackService::class)->recordX($this->record, auth()->user(), $data); Notification::make()->success()->send(); })`
— the closure never touches Eloquent directly, following
`ViewMaintenanceRequest`'s existing convention.

## Discrepancy visibility

`ViewOpportunity`'s infolist shows `OpportunityLatestState::latest()` as a
compact "current state" section (one line per axis). Below it, three
`RelationManager`s (one per axis), each read-only (`canCreate()`/no bulk
actions), `defaultSort` by the axis's domain timestamp descending, modeled on
`Modules/Mailing/.../MessagesRelationManager.php`. Two admins disagreeing on
relevance simply show as two rows in the Feedback tab — nothing merges or
picks a winner.

## AI Act Art. 50 badge

A static `TextEntry`/badge ("Generado por IA") in the evaluation infolist
section, always visible whenever `latestEvaluation` is not null. No logic —
this is a disclosure label, not a computed value.

## Testing

- **Migration reversibility**: extend `MigrationOwnershipTest` (file count
  11→13; `down()` round-trip for both new migrations, including the
  not-sure-rows guard on migration 1's `down()`).
- **`RelevanceAssessmentNotSureTest`**: CHECK now accepts `not_sure`, still
  rejects a bogus 4th value; `reason_category` accepts each of the 6 values
  and `NULL`, rejects a 7th value. Does not re-test what
  `RelevanceFeedbackTest`/`CommercialHistorySeparationTest` already cover.
- **`OpportunityLatestStateTest`**: with multiple notice revisions and
  multiple evaluations, `latestNotice`/`latestEvaluation`/`latest()`/
  `timeline()` all pick the true latest by domain timestamp, not by
  insertion order or id.
- **`OpportunityFeedbackEventTrackingTest`**: calling each Service method
  dispatches exactly one `RecordAppEventJob` with the correct `EventName`/
  `AppSource`/entity/properties, fired only after commit; forcing the
  transaction to fail asserts **zero** dispatches.
- **`OpportunityResourceAuthorizationTest`**: role-matrix `foreach` (same
  convention as `PanelAccessTest`) — allow `super_admin`/`admin`; deny
  `viewer`/`financial_manager`/`hr_manager`/`project_manager`/`technician`/
  `client` + an unauthenticated guest, both via `canAccess()` and via a
  direct route hit.
- **`OpportunityResourceFeedbackActionsTest`**: each action's happy path
  (exactly one new row, exposure `firstOrCreate` behaviour verified across
  two clicks, notification shown) and validation path (Won/Lost without
  evidence rejected before the DB CHECK; missing `outcome_at` rejected).
- **Full-module regression**: `php artisan test --testsuite=Modules --filter=Opportunities`
  green at the end, including every pre-existing CLA-410/411/412/413/417/540
  test unmodified in behavior.

## Tradeoffs

| Decision | Alternative | Why chosen |
|---|---|---|
| Plain enum for reason catalog | DB-backed versioned table (`ScoringParameter` pattern) | No backoffice UI exists yet to edit it; matches this module's existing enum+CHECK style for closed categorical fields |
| Three separate RelationManagers | One unified interleaved timeline | Avoids implying causality across three deliberately independent histories; matches `CommercialHistorySeparationTest` |
| `hasOne(...)->latestOfMany(...)` for display | Manual correlated-subquery read model (like `EvaluationInput`) | Need several fields from one latest row, sortable/searchable as Filament columns — the native relation covers this in one eager-load |
| Validate Won/Lost evidence in the Service, not only the DB CHECK | Rely solely on the DB CHECK and show a generic error | Lets Filament render a specific, field-keyed validation error instead of a raw `QueryException` |
| Event fired after `DB::transaction()` returns | Fire inside the transaction closure | `RecordAppEventJob` doesn't chain `->afterCommit()`; firing before commit risks a queue worker reading an uncommitted row |
| Exposure `firstOrCreate` keyed per opportunity | A new exposure row per click | The exposure table's unique index forbids a second blind `create()`; one review-queue exposure per opportunity is the correct cardinality |

## Rollout and rollback

No push, PR, deploy, or Linear transition without explicit GO (same policy
as every prior ticket in this module). Each Work Unit (`tasks.md`)
independently revertible; worst case removes `Modules/Opportunities/Filament/`
entirely with zero effect on CLA-410/411/412/413/417/540.

## Acceptance traceability

| Requirement | Mechanism |
|---|---|
| W1 (RBAC) | `OpportunityResource::canAccess()`, `OpportunityResourceAuthorizationTest` |
| W2 (relevance feedback, 3-value, append-only) | Migration 1, `Feedback` model, `OpportunityFeedbackService::recordRelevance` |
| W3 (pursuit decision independent history) | `PursuitDecision` unchanged, Service delegation, `CommercialHistorySeparationTest` untouched |
| W4 (won/lost evidence required) | DB CHECK (pre-existing) + Service pre-flight validation |
| W5 (exposure reuse) | `firstOrCreate` in `recordRelevance` |
| W6 (discrepancies never silently resolved) | Append-only writes, three separate RelationManagers, `OpportunityLatestState` |
| W7 (event after commit, never on rollback) | `OpportunityFeedbackEventTrackingTest` |
| W8 (AI Act badge) | Static infolist entry |
| W9 (latest notice/evaluation display) | `latestNotice()`/`latestEvaluation()` relations |
| W10 (zero write surface beyond the 3 append-only tables) | `canCreate()`/`canEdit()` false on `OpportunityResource`; RelationManagers read-only |
| W11 (exploration slots out of scope) | Non-goals section; no ranking code added |

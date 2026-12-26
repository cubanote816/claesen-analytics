# CLA-415 — CommercialPreference backoffice UI — OPP-009

## Proposal

Add a Filament resource so `super_admin`/`admin` can declare and edit
geography-country business rules (preferred/excluded countries, global or
per-source) without touching code or a seeder. Scoped strictly to
`CommercialPreferenceDimension::GeographyCountry` — the only dimension
`Scoring/EvaluationInput.php` actually reads today.

## Problem

`CommercialPreference` (CLA-410) is mutable, fully constrained at the DB
level, and already read live by `EvaluationInput::build()`
(`Scoring/EvaluationInput.php:65-74`) to exclude countries from evaluation —
but zero rows exist, no seeder exists, and no UI exists. The only way to
declare a business rule today is a raw `DB::table()->insert()` in a test.

## Research (verified 2026-09-18)

- `CommercialPreference` is **mutable** (no `GuardsAppendOnlyRecords`,
  no `booted()` guard) — unlike almost everything else in this module.
  All validation lives in DB CHECK constraints
  (`opportunities_commercial_preferences_*`, migration
  `2026_09_11_100005_create_opportunities_configuration_tables.php:52-80`):
  scope/source pairing, dimension/value_type pairing, disposition/scope
  allow-lists, and a regex-shaped `declared_value` CHECK
  (`^[A-Z]{2}$` for country codes, `^[A-Za-z0-9_-]{1,64}$` for category
  codes) that blocks any SQL/expression content. A composite unique index
  (`opportunities_preferences_declaration_unique` on
  `scope_source_key, dimension, value_type, declared_value, disposition`)
  prevents duplicate declarations — including between an archived and a
  new row, since the index does not consider `is_active`/`archived_at`.
  **A UI must edit the existing row back to active, never insert a second
  one for the same declaration.**
- **`CommercialPreference` has zero audit columns today** —no
  `created_by`/`updated_by` of any kind, only Laravel's own
  `created_at`/`updated_at` timestamps. The ticket's acceptance criterion
  #2 ("edición... auditada") cannot be satisfied by the current schema —
  this proposal adds actor-tracking columns (see Scope).
- **Only `GeographyCountry` + `Excluded` is read anywhere in application
  code.** `EvaluationInput::build()` plucks active,
  global-or-matching-source, `GeographyCountry`+`Excluded` rows into
  `excludedCountries`. `ProcurementCategory`/`Preferred` are **never
  queried by any Scoring class** —
  `Scoring/Axes/TechnicalFitScorer.php:11-18`'s own doc-comment states
  `preferred_category` is "intentionally not scored... notices carry no
  internal category code yet." The "Musco/Philips" preference mentioned
  in the ticket's older notes is a **hardcoded PHP constant**
  (`TechnicalFitScorer::PREFERRED_BRANDS`, line 22), entirely independent
  of `CommercialPreference`.
- **Confirmed with the user**: this ticket's UI exposes only
  `GeographyCountry` — the one dimension with a live consumer. Exposing
  `ProcurementCategory` now would let admins declare rules with zero
  observable effect, contradicting the module's own
  never-fabricate-capability ethos. Wiring `TechnicalFitScorer` to read
  `CommercialPreference` for categories is out of scope (would touch
  `Scoring/**`, a boundary this and prior tickets have consistently kept
  closed).
- **Confirmed with the user**: `ScoringParameter::MinMargin` (CLA-417,
  a different, append-only model/table, zero existing Filament coverage)
  is **out of scope**. The ticket's oldest notes mentioned an editable
  minimum margin, but the current, controlling "Aclaración vigente" block
  discusses only `CommercialPreference`. A `ScoringParameter` edit UI is a
  separate, future ticket.
- No seeder exists for `CommercialPreference`, and none is added by this
  proposal — the entire point is that rules are declared through the UI,
  never fabricated by a seed script (matches acceptance #3: "no valores
  empresariales prefijados por IA").

## Objectives

- Let `super_admin`/`admin` declare, edit, and archive geography-country
  preference/exclusion rules from the backoffice, global or per-source.
- Make every create/edit attributable to an actor and a timestamp.
- Never hard-delete a declaration — archiving preserves history and keeps
  the composite-unique declaration reusable.
- Surface DB-level rejections (bad country shape, duplicate declaration)
  as clear form errors, never a raw `QueryException`.

## Scope

### Audit columns (new, additive migration)

`created_by_user_id`/`created_by_user_id_snapshot` (set once) and
`updated_by_user_id`/`updated_by_user_id_snapshot` (set on every save) —
same FK-plus-permanent-snapshot pattern used everywhere else in this
module (e.g. `Feedback.actor_user_id`/`actor_user_id_snapshot`), so the
audit trail survives a user being deleted later.

### `CommercialPreferenceService` (business logic, testable without Filament)

`create()`/`update()`/`archive()`/`activate()` methods. Validates the
country-code shape and checks for an existing declaration (any activity
state) before writing, raising a field-keyed `ValidationException` ahead
of the DB CHECK/unique-index backstop — same pattern as
`OpportunityFeedbackService::recordCommercialOutcome()` (CLA-418).
`archive()` sets `is_active = false` + `archived_at = now()`; `activate()`
clears `archived_at` and sets `is_active = true` on the **same** row
(never a new one, per the unique-index finding above).

### `CommercialPreferenceResource` (Filament, second resource in the module)

List + Create + Edit pages (no dedicated View page — the edit form doubles
as detail, matching a small config resource, not a history/read-only one
like `OpportunityResource`). `canAccess()` → `super_admin`/`admin` only,
same pattern as `OpportunityResource`. Form: `scope` (global/source, with
a conditional source picker), `declared_value` (2-letter code, uppercased,
regex-validated client-side), `disposition` (preferred/excluded),
`is_active` toggle wired to `archived_at` through the Service.
`value_type`/`dimension` are fixed to `IsoCountryCode`/`GeographyCountry`
by the Service, never exposed as form fields (only dimension this ticket
supports). **No hard-delete action** — `canDelete()`/`canDeleteAny()` are
`false`; deactivating is the only removal path, done through the Edit
form's `is_active` toggle.

## Non-goals

- `ProcurementCategory`/segment rules through this UI — no live consumer;
  deferred until `TechnicalFitScorer` (or a successor) actually reads
  `CommercialPreference` for categories.
- Any edit UI for `ScoringParameter` (margin, weights, rubric) — separate,
  future ticket.
- Hard delete of any `CommercialPreference` row.
- Any change to `Scoring/**` (`EvaluationInput`, `ExcludedCountryRule`,
  `TechnicalFitScorer`) — this ticket only adds a writer for a table
  that class already reads.
- AI-"learned" preference suggestions (OPP-301, unimplemented, a
  deliberately separate future concept per the ticket's own acceptance
  criterion #1).
- A seeder for `CommercialPreference` — rules are declared through the UI
  only.

## Acceptance outcomes

- `super_admin`/`admin` can create a global or source-scoped
  preferred/excluded country rule from the backoffice; every other role
  and an anonymous user are denied both navigation and direct URL access.
- A malformed country code (lowercase, 3 letters, non-alpha) is rejected
  with a clear field error before any database write.
- Declaring the same rule twice (even across an archive/reactivate cycle)
  is rejected with a clear message, never a raw exception.
- Archiving a rule never deletes the row; reactivating it edits the same
  row back to active.
- Every created or edited row records who made the change and when.
- Excluding a country through the UI is observably reflected in a
  subsequent `OpportunityEvaluator` run (end-to-end, matching the existing
  `OpportunityEvaluatorTest::test_excluded_country_eliminates_end_to_end`
  pattern) — proving the UI writes to the same table the evaluator reads,
  not a parallel structure.

## Measurable success

Existing Opportunities suite (369 tests as of CLA-419's close) stays
green; new tests (audit columns, Service validation, RBAC, form
round-trip, archive/reactivate, end-to-end evaluator effect) all pass;
`pint --test` clean on touched files.

## Dependencies

- CLA-410 — Done. Provides `CommercialPreference` and its DB constraints.
- CLA-417 — Done. `EvaluationInput`/`OpportunityEvaluator` already read
  this table live.
- CLA-418 — Done. Provides the `OpportunityResource`/`canAccess()`
  pattern and the `growth_acquisition` nav group this resource joins.
- Not dependent on CLA-419.

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| A UI edit inserts a second row for an already-declared tuple instead of reactivating the existing one | `CommercialPreferenceService` checks for an existing row (any activity state) before create, raises a clear error pointing at reactivation instead |
| A raw `QueryException` from the DB CHECK/unique index leaks to the user as a 500 | Service pre-validates shape and duplication ahead of the DB backstop, same pattern as CLA-418's `recordCommercialOutcome` |
| Audit columns silently stay null because Filament's own save flow doesn't call the Service | Service is the only write path — Filament's Create/Edit pages delegate to it in `mutateFormDataBeforeCreate`/an explicit save hook, never `Model::create()`/`->save()` directly |
| Exposing `ProcurementCategory` gives a false impression of a working feature | Explicitly out of scope; confirmed with the user |

## Rollback

Each Work Unit independently revertible (see `tasks.md`). Worst case:
drop the new migration (audit columns), remove
`Filament/Resources/CommercialPreferenceResource.php` and its pages,
remove `Services/CommercialPreferenceService.php`. `EvaluationInput`'s
existing read path is untouched throughout.

## Alternatives considered

- **Exposing all four dimensions/value-types generically** — rejected:
  `ProcurementCategory` has no live consumer (see Research); a generic
  form would let admins configure something inert.
- **Hard delete instead of archive** — rejected: the composite unique
  index does not exempt archived rows, so deletion isn't even needed to
  "free up" a declaration for reuse, and losing the row loses the audit
  trail the ticket explicitly requires.
- **Editing `Model::save()` directly from Filament hooks** — rejected:
  moves validation and audit-column logic into the Filament layer,
  untestable independent of it; a `Service` matches this module's
  established architecture (`OpportunityFeedbackService`, CLA-418).

## Delivery and review gate

Same as CLA-417/418/419: chained Work Units (see `tasks.md`), one commit
and one human GO per unit; `composer test` (full suite) only after
separate explicit authorization; no push, no PR, no deploy, no Linear
transition without a further explicit GO.

## References

- Linear: CLA-415 (OPP-009), CLA-410/417/418 (Done).
- `openspec/changes/opportunities-review-workspace/` — prior document
  shape and Work Unit convention this proposal follows.
- `docs/opportunities-foundation.md`, `handoff.md` — module history.

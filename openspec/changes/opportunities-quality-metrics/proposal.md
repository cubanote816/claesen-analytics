# CLA-443 — Pipeline Quality Metrics (OPP-013)

## Proposal

Add a read-only metrics service, `PipelineQualityMetrics`, that computes
precision, a proxy for recall, noise/rejection rates, review coverage, and
per-source breakdowns directly from data the module already persists
(`Feedback`, `OpportunityExposure`, `OpportunityEvaluation`). No new
ingestion, no UI, no digest content change — purely a queryable
measurement layer, matching the ticket's own framing ("instrumentación",
not a report or dashboard).

## Problem

CLA-410/417/418 already capture everything these metrics need
(human relevance feedback, exposure/position, deterministic tier), but
nothing computes them. The ticket's own governing clarification
(2026-09-10 GO) is explicit that this must be built now, on real captured
data, with carefully-defined denominators — not reconstructed later from
data that was never shaped for it.

## Research (verified against the current schema and models, 2026-09-19)

- `OpportunityExposure` (`opportunities_exposures`) already records
  `context_type` (`digest`/`review_queue`), `ranking_position`, and
  `exposed_at` — position/exposure tracking (flagged as a future need in
  CLA-418's own research) already exists; nothing to add here.
- `Feedback` (`opportunities_feedback`) is append-only, keyed to one
  `OpportunityExposure`, with `assessment` (`relevant`/`irrelevant`/
  `not_sure`, extended by CLA-418 WU1) and `assessed_at`. Multiple
  `Feedback` rows can exist per exposure (multiple reviewers, or the same
  reviewer revising) — never edited, never deleted.
- `OpportunityEvaluation` (`opportunities_evaluations`) is append-only,
  keyed to `(opportunity_notice_id, input_hash)`, with `tier`
  (`EvaluationTier`: `Eliminated`/`Incomplete`/`NeedsReview`/`Scored`/
  `Deprioritized`) and `fit_score`. Multiple evaluations can exist per
  notice over time (re-evaluation on evidence change); the one that
  matters for these metrics is the evaluation whose `evaluated_at` was
  current *at the moment a given exposure/feedback happened*, not
  necessarily the latest one today (see design.md).
- `PursuitDecision`/`CommercialOutcome` are separate append-only histories
  (Bid/No-Bid, Won/Lost) — the ticket's own governing clarification is
  explicit these must never substitute or auto-derive relevance.
- No existing "high score" numeric threshold is defined anywhere in the
  codebase (`ScoringParameters`/`EvaluationTier` never expose a fit_score
  cutoff as a business constant). Per the ticket's own acceptance
  ("targets y consolidación requieren definición, no números
  inventados"), this proposal does **not** invent one: "high-scored"
  is defined as `tier === Scored`, the system's own existing closed
  decision boundary (an opportunity that passed every hard filter and
  received a real score), not a new arbitrary fit_score cutoff.
- `Modules/Analytics`'s `POST /api/v1/events` endpoint is intentionally
  public/anonymous (`app_events`, CLAUDE.md's own documented rule) — the
  ticket's acceptance explicitly forbids feeding ground truth from it.
  This proposal never reads `app_events`.

## Objectives

- Compute, for a given date window and an optional `OpportunitySource`
  filter:
  - **Review coverage**: fraction of exposures in the window that
    received at least one `Feedback`.
  - **Precision**: among exposures whose opportunity was `tier === Scored`
    at evaluation time **and** received feedback, the fraction assessed
    `Relevant`. Exposures without feedback are excluded from this
    denominator entirely — never counted as negative.
  - **Proxy recall**: among `Feedback` rows assessing `Relevant` in the
    window, the fraction whose opportunity was `tier === Scored` at
    evaluation time. Labeled a proxy everywhere it is surfaced (in code
    naming, in tests, in any future consumer) — true recall over notices
    never ingested is explicitly inobservable (ticket's own words).
  - **Noise rate among reviewed**: fraction of `Feedback` in the window
    assessed `Irrelevant`, denominator = all `Feedback` in the window
    (`Relevant` + `Irrelevant` + `NotSure`).
  - **Rejection rate among all shown**: fraction of exposures in the
    window whose feedback (if any) was `Irrelevant`, denominator = all
    exposures in the window — a deliberately different, smaller-looking
    number than noise rate, always reported alongside review coverage so
    neither is misread in isolation.
  - **Unique new relevant per period/source**: count of distinct
    `Opportunity` rows with at least one `Relevant` feedback in the
    window, whose `first_observed_at` also falls in the window (a
    genuinely *new* opportunity, not a re-review of an old one),
    grouped by `OpportunitySource`.
  - **Reviewer disagreement**: count of exposures with two or more
    `Feedback` rows whose `assessment` values differ — reported as a raw
    diagnostic count only. No consolidation rule (majority vote, latest
    wins, etc.) is implemented — the ticket's own governing clarification
    explicitly defers "regla de consolidación" to a future SDD.
  - Per-`OpportunitySource` breakdown of every metric above.
- Handle every denominator-zero case by returning `null` for that metric
  (never `0`, `NaN`, or a division-by-zero exception) with the raw
  numerator/denominator counts still available for inspection.
- Never double-count: an `Opportunity` with multiple exposures across
  contexts/weeks, or multiple `Feedback` rows on the same exposure,
  contributes once per metric's actual defined unit (exposures for
  coverage/rejection, feedback rows for noise/precision/recall,
  opportunities for the unique-new-relevant count) — see design.md for
  the exact aggregation queries.

## Scope

### `PipelineQualityMetrics` (`Modules/Opportunities/Services/PipelineQualityMetrics.php`)

- One public method, `compute(CarbonInterface $windowStart, CarbonInterface $windowEnd, ?OpportunitySource $source = null): PipelineQualityReport`.
- Pure read queries only — no writes, no side effects, no job/command
  wiring in this ticket (a future console command or digest integration
  is a separate, explicit follow-up, not implied by "instrumentación").

### `PipelineQualityReport` (`Modules/Opportunities/Support/PipelineQualityReport.php`)

- A plain, immutable value object holding every metric above plus its
  raw numerator/denominator, and a `bySource(): array<string, self>`
  breakdown keyed by `OpportunitySource::namespace`. Chosen over an
  Eloquent model because this is a computed, non-persisted read — nothing
  here is stored, matching the ticket's own "instrumentación" framing
  (measurement, not a new data table).

### Fixtures (factories, not recorded HTTP fixtures — this ticket has no external I/O)

Five scenarios required explicitly by the ticket's acceptance, each
exercised as its own test:

1. **Zero feedback** — exposures exist, no `Feedback` at all. Every
   feedback-dependent metric is `null` (not zero), coverage is `0.0`
   (a real, computable ratio: `0 / N`).
2. **Partial feedback** — some exposures reviewed, some not. Coverage is
   a real fraction between 0 and 1; precision/recall/noise use only the
   reviewed subset as their denominator.
3. **Duplicates** — the same `Opportunity` exposed twice (e.g. once in
   `review_queue`, once in a later `digest`), and/or the same reviewer
   giving feedback twice on the same exposure over time. Coverage/
   rejection count exposures once each (two distinct exposures still
   count as two); the unique-new-relevant count counts the opportunity
   once regardless of how many exposures/feedback rows it has.
4. **Disagreement** — two `Feedback` rows on the same exposure with
   different `assessment` values. Counted by the disagreement diagnostic;
   precision/recall still include both rows as separate feedback events
   (no silent dedup or majority-vote resolution — deferred, per above).
5. **Relevant + Lost** — an opportunity marked `Relevant` by feedback
   whose later `CommercialOutcome` is `Lost`. Precision/recall must be
   computed from the `Feedback` row alone; the `Lost` outcome must have
   zero effect on any metric in this ticket (the ticket's own governing
   clarification: "Bid/Won NO sustituyen automáticamente esa valoración").

## Non-goals

- Any change to `WeeklyPipelineDigestMail`/`opportunities:send-weekly-digest`
  (CLA-419) — surfacing these metrics in the digest is a plausible fast
  follow, not this ticket's scope (the governing clarification says the
  digest must *allow* evaluating utility, not that this ticket must edit
  it).
- Any Filament UI/dashboard.
- A numeric fit_score threshold for "high score" beyond the existing
  `EvaluationTier::Scored` boundary.
- A reviewer-disagreement consolidation rule (majority, latest-wins, or
  otherwise) — explicitly deferred to a future SDD per the ticket.
- Reading `Modules/Analytics`'s `app_events`/anonymous event endpoint for
  any ground truth.
- Any change to `Feedback`/`OpportunityExposure`/`OpportunityEvaluation`
  schema — every field this ticket needs already exists.

## Acceptance outcomes

- All 5 required fixture scenarios pass with the exact denominators
  described above (verified by dedicated tests, not just "runs without
  error").
- No division-by-zero: every ratio metric is `null` when its denominator
  is `0`, verified by the zero-feedback scenario.
- No double counting: verified by the duplicates scenario asserting exact
  counts, not just "greater than zero".
- `app_events`/Analytics is never queried by `PipelineQualityMetrics`
  (verified by a test asserting no reference to the `Analytics` module).
- Per-source breakdown sums/matches the aggregate in a mixed-source
  fixture.

## Dependencies

- `Modules\Opportunities\Models\{Feedback,OpportunityExposure,OpportunityEvaluation,Opportunity,OpportunitySource}`
  — all CLA-410/417/418 foundation, unchanged.

## Risks and mitigations

- **Silent misinterpretation of a ratio without its denominator context**
  (the ticket's central concern — "cifras engañosas"): mitigated by the
  report object always exposing the raw numerator/denominator alongside
  every ratio, and by noise-rate/rejection-rate being two distinctly
  named metrics rather than one ambiguous "rejection %".
- **Which evaluation is "the" tier for an exposure that happened before a
  re-evaluation**: mitigated by resolving the evaluation whose
  `evaluated_at <= ` the exposure's own `exposed_at` (the most recent one
  known *at the time*, not today's latest) — see design.md.

## Rollback

Delete `PipelineQualityMetrics.php`, `PipelineQualityReport.php`, and
their tests. No schema change, no other file touched.

## Delivery and review gate

Chained Work Units (RED → GREEN → TRIANGULATE → REFACTOR), one commit per
Work Unit, under this session's standing autonomous-implementation
authorization (Linear-tracked ticket, no per-step GO required).

# CLA-422 — Buyer Intelligence v1 (OPP-105)

## Proposal

Add a read-only aggregation service, `BuyerIntelligence`, computing
historical-tender-count, typical CPV codes, typical contract value (per
currency, never blended across currencies), and raw source-status
breakdown for one `Buyer` — purely from `OpportunityNotice` rows the
module already persists. No schema change, no UI, no new infrastructure.

## Problem

Fase 0's foundation captures `Buyer` and links every `OpportunityNotice`
to one, but nothing aggregates across a buyer's history yet. The base
ticket's own scope is explicit: "solo con lo que ya está en base de
datos, sin research externo nuevo."

## Scope decision: cross-source deduplication is out of scope for this pass

The ticket's own "AÑADIDO" section requires cross-source buyer
deduplication (Splink probabilistic matching + an LLM arbiter for the
gray zone) before these aggregations are fully trustworthy — the same
municipality can appear as separate `Buyer` rows across TED/TenderNed/
NRW/Germany. That dedup pipeline requires a new Python dependency
(Splink has no PHP equivalent) and a batch-job LLM-arbiter cost/latency
budget — the same category of new-infrastructure decision as CLA-421/424,
which the user explicitly asked not to be decided unilaterally this
session (2026-09-19).

**This ticket therefore ships the aggregation layer only, operating on
`Buyer` exactly as currently identified (one row per source), and
documents the limitation explicitly rather than silently presenting
numbers as if they were deduplicated.** Cross-source buyer deduplication
(Splink) remains a separate, explicitly deferred future ticket requiring
its own infrastructure sign-off.

## Objectives

- `noticeCount`: total `OpportunityNotice` rows for a `Buyer`.
- `topCpvCodes`: most frequent CPV codes across that buyer's notices
  (flattening each notice's `cpv_codes` array), with their counts —
  never silently dropping a partial/absent `cpv_codes` value.
- `typicalValueByCurrency`: for each currency actually observed among the
  buyer's notices with a known `value_amount`, the median value in that
  currency — **grouped by currency, never averaged/blended across
  currencies** (a buyer with both EUR and, rarely, another currency must
  never produce one meaningless mixed-currency number).
- `sourceStatusBreakdown`: counts of each raw `source_status` string
  observed (TED's form-type, TenderNed's noticeType, NRW's German
  procedure label) — explicitly documented as a **raw, source-specific**
  proxy for "preferred procedure", not a normalized cross-source
  taxonomy, since no such normalized field exists in the foundation
  schema and inventing a cross-vocabulary mapping without verified
  correspondence between four different sources' vocabularies would
  fabricate a taxonomy that isn't there.

## Scope

### `Opportunities\Models\Buyer::notices(): HasMany`

- One missing, obviously-natural inverse relation added to the existing
  model (`OpportunityNotice::buyer()` already exists; `Buyer` had no
  inverse). No migration, no behavior change to any existing code path.

### `BuyerIntelligence` (`Modules/Opportunities/Services/BuyerIntelligence.php`)

- `summarize(Buyer $buyer): BuyerIntelligenceSummary`, a single read
  query (`$buyer->notices`) aggregated in PHP (dataset size per buyer is
  small; no need for SQL-level aggregation at this scale).

### `BuyerIntelligenceSummary` (`Modules/Opportunities/Support/BuyerIntelligenceSummary.php`)

- Immutable value object, same pattern as `PipelineQualityReport`
  (CLA-443): `noticeCount: int`, `topCpvCodes: array<string, int>` (code
  => count, sorted descending), `typicalValueByCurrency: array<string,
  string>` (ISO currency => decimal-string median), `sourceStatusBreakdown:
  array<string, int>`.

## Non-goals

- Cross-source buyer deduplication (Splink + LLM arbiter) — separate
  future ticket, requires its own infrastructure authorization.
- Any UI/Filament surface for these numbers.
- A normalized cross-source "procedure type" taxonomy — not fabricated;
  `sourceStatusBreakdown` stays raw and per-source-vocabulary.
- Blocking/matching logic of any kind.

## Acceptance outcomes

- A buyer with no notices produces a summary with `noticeCount = 0` and
  empty breakdowns, never an exception.
- CPV counting flattens correctly across multiple notices, each
  potentially with multiple CPV codes, without double-counting a code
  more than once per notice it actually appears in.
- A buyer with notices in two different currencies produces two separate
  `typicalValueByCurrency` entries, never one blended number.
- A notice with a `null` `value_amount` is excluded from the value
  calculation entirely (not treated as zero).

## Rollback

Delete `BuyerIntelligence.php`, `BuyerIntelligenceSummary.php`, the
`notices()` relation, and the tests. No schema change.

## Delivery and review gate

Single Work Unit (RED → GREEN → TRIANGULATE → REFACTOR), under this
session's standing autonomous-implementation authorization, explicitly
scoped down from the ticket's full ask per the user's own direction to
avoid unilateral infrastructure decisions.

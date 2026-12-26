# CLA-423 — Competitor Intelligence v1 (OPP-106)

## Proposal

Add a read-only aggregation service, `CompetitorIntelligence`, computing
historical-win-count, typical CPV codes, and typical contract value (per
currency, never blended across currencies) for one competitor — identified
by the raw winner name TenderNed's OCDS award data already carries. No new
entity, no cross-source identity, no UI, no automatic job.

## Problem

CLA-410's foundation captures `Buyer` but never modeled a winner/competitor
concept at all. Investigated before designing: **every existing connector
mapper (TED, TenderNed, NRW, Germany) reads `award.suppliers[]` only to
decide whether a value counts as a real award — none of them ever persists
the supplier/winner name anywhere.** The ticket's framing ("mismo ejercicio
que OPP-105 usando el campo 'ganador' que TenderNed ya trae") undersells
this: OPP-105 (CLA-422) could piggyback on `Buyer`, an entity CLA-410
already built and populated. No equivalent exists for winners — this
ticket must first capture the data before it can aggregate anything.

## Scope decision: raw string column, not a new Competitor entity

Two ways to close that gap, put to the user directly since it is a real
architecture fork:

1. **Raw `winner_name` string column** on `opportunities_notices`,
   populated only from TenderNed (the connector the ticket names) — no
   cross-notice identity, no dedup, no evidence trail.
2. **New `Competitor` entity** mirroring `Buyer` (source-scoped identity,
   evidence columns, its own migration/model/factory), notices gain a
   `winner_id` FK with the same two-FK consistency pattern CLA-422 found
   on `buyer_id`.

**User selected option 1** (2026-09-19): matches the ticket's "básica"/
"primer paso" framing, ships the minimum needed to unblock the
aggregation, and does not commit future Competitor Intelligence work to
an identity model before its real requirements (cross-source dedup,
consortium handling, etc.) are known. Same category of decision as
CLA-422's Splink scope cut — deferred, not decided unilaterally.

## Scope

### Work Unit 1 — capture winner name on notices (TenderNed only)

- Migration: `opportunities_notices` gains `winner_name` (nullable
  `VARCHAR(255)`, no CHECK — free text, same treatment as `title`). Added
  via `Schema::table()`, same append-column pattern as CLA-540's
  enrichment migration; reversible.
- `Buyer::$fillable`-equivalent: add `winner_name` to
  `OpportunityNotice::$fillable`.
- `TenderNedRecordMapper`: read `award.suppliers[0]['name']` from the
  **same award** already chosen for `value_amount`/`value_currency`
  (`resolveValue()` renamed `resolveAward()`, now returns all three
  together so they can never point at different awards). A consortium
  award with multiple suppliers keeps only the first name — same
  "básica" scope as everything else in this ticket, documented as a
  known limitation, not fabricated as a full consortium list.
- TED/NRW/Germany mappers are explicitly **not** touched — the ticket
  names TenderNed only; widening capture to the other three connectors
  is a separate future ticket once Competitor Intelligence's real needs
  are clearer.

### Work Unit 2 — `CompetitorIntelligence` aggregation service

- `CompetitorIntelligence::summarize(string $winnerName):
  CompetitorIntelligenceSummary`, querying
  `OpportunityNotice::where('winner_name', $winnerName)` — same
  aggregation shape as `BuyerIntelligence` (CLA-422): `winCount`,
  `topCpvCodes` (flattened, descending), `typicalValueByCurrency`
  (median, never blended across currencies).
- `CompetitorIntelligenceSummary`: immutable value object, same pattern
  as `BuyerIntelligenceSummary`.
- No `sourceStatusBreakdown` equivalent — a notice with a `winner_name`
  is by definition already awarded/complete; the raw source-status axis
  that mattered for buyers (which procedure stage a notice is in) is not
  a meaningful competitor-intelligence dimension.

## Non-goals

- Cross-source competitor identity/deduplication (a `Competitor` entity)
  — deferred future ticket, requires its own infrastructure sign-off,
  same reasoning as CLA-422's Splink deferral.
- Widening winner capture to TED/NRW/Germany — future ticket.
- Consortium/multi-supplier award handling beyond "first supplier name".
- Any UI/Filament surface.

## Acceptance outcomes

- A winner name with no notices produces a summary with `winCount = 0`
  and empty breakdowns, never an exception.
- CPV counting flattens correctly across multiple notices, matching the
  already-verified `BuyerIntelligence` behavior.
- A competitor with wins in two different currencies produces two
  separate `typicalValueByCurrency` entries, never one blended number.
- `TenderNedRecordMapper`'s existing 9/9 tests keep passing; a new test
  confirms `winner_name` is populated from a real award and stays `null`
  when there is no award.

## Rollback

Work Unit 1: drop `winner_name` column, revert `TenderNedRecordMapper`
diff, revert `OpportunityNotice::$fillable`. Work Unit 2: delete
`CompetitorIntelligence.php`, `CompetitorIntelligenceSummary.php`, and
the tests. No cross-dependency between the two work units' rollbacks.

## Delivery and review gate

Two Work Units (each RED → GREEN → REFACTOR), under this session's
standing autonomous-implementation authorization. The entity-vs-column
architecture fork was raised to the user before implementation per the
same standard applied to CLA-422's dedup scope cut.

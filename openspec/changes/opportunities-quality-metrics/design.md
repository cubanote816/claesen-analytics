# CLA-443 — Design: Pipeline Quality Metrics

## Context

Every input this service needs already exists in the CLA-410/417/418
foundation. This is purely an aggregation layer — no schema change, no new
persisted state. The central design problem is not what data to read, but
how to define denominators precisely enough that a ratio never lies by
omission (the ticket's own explicit concern).

## Tier resolution: `Opportunity::latestEvaluation` (reused, not new)

`Opportunity::latestEvaluation(): HasOne` (added in CLA-418 WU2,
`hasOne(OpportunityEvaluation::class)->latestOfMany('evaluated_at')`)
already resolves "the" current evaluation for an opportunity. This design
uses `latestEvaluation->tier === EvaluationTier::Scored` as the "high
score" test for every metric, evaluated as of *query time*, not
point-in-time at each historical exposure. A notice can be re-evaluated
after an exposure happened; this design deliberately does not attempt to
reconstruct "what tier did the system show at the moment of exposure" —
that is meaningfully more complex (temporal join against evaluation
history) and nothing in the ticket's acceptance criteria asks for it. If a
future ticket needs point-in-time historical tier reconstruction (e.g. to
audit *why* a specific past digest ranked something a certain way), that
is a new, separate, explicitly-scoped ticket.

## Query shape (Eloquent, aggregated in PHP over a bounded window — no raw SQL needed at this data volume)

```php
$exposures = OpportunityExposure::query()
    ->whereBetween('exposed_at', [$windowStart, $windowEnd])
    ->when($source, fn ($q) => $q->whereHas('opportunity', fn ($q) => $q->where('opportunity_source_id', $source->id)))
    ->with(['opportunity.latestEvaluation', 'feedback'])
    ->get();
```

- **Review coverage** = `count($exposures->filter->feedback->isNotEmpty()) / count($exposures)`.
- **Rejection rate among all shown** = `count(exposures whose feedback contains an Irrelevant) / count($exposures)`.
  An exposure with mixed feedback (disagreement) counts toward rejection
  if *any* of its feedback rows is `Irrelevant` — this is a deliberately
  conservative/inclusive definition (a real management member did flag it
  as not-relevant at least once), not a consolidation rule; disagreement
  itself is still reported separately as its own diagnostic.
- **Noise rate among reviewed** operates on the flattened
  `Feedback` collection for the window (via a direct
  `Feedback::whereBetween('assessed_at', ...)` query joined to
  `OpportunityExposure`/`Opportunity` for the source filter — not the
  per-exposure collection above, since this metric's unit is a feedback
  event, not an exposure): `count(assessment = Irrelevant) / count(all)`.
- **Precision** operates on the same `Feedback` window, but only rows
  whose `exposure->opportunity->latestEvaluation->tier === Scored`:
  `count(those rows where assessment = Relevant) / count(those rows)`.
- **Proxy recall** operates on `Feedback` rows in the window whose
  `assessment === Relevant`: `count(those whose opportunity's
  latestEvaluation->tier === Scored) / count(those rows)`.
- **Unique new relevant per source** = distinct `Opportunity` ids (not
  feedback rows) with `Relevant` feedback in the window AND
  `first_observed_at` inside the same window, grouped by
  `opportunity_source_id`.
- **Disagreement** = count of `OpportunityExposure` whose `feedback`
  collection has more than one distinct `assessment` value present.

Every ratio is computed as `$numerator === 0 && $denominator === 0 ? null : ($denominator === 0 ? null : $numerator / $denominator)` —
concretely: **a `null` denominator or a `0` denominator always yields a
`null` metric**, never a `0.0`, never a `NAN`, never a thrown
`DivisionByZeroError`. `0.0` is reserved for a genuine, meaningful "zero
out of a real non-zero population" (e.g. coverage `0/50` when nothing has
been reviewed yet — that `0.0` is real information, unlike `0/0`, which
has none).

## `PipelineQualityReport` shape

```php
final class PipelineQualityReport
{
    public function __construct(
        public readonly ?float $reviewCoverage,
        public readonly ?float $precision,
        public readonly ?float $proxyRecall,
        public readonly ?float $noiseRateAmongReviewed,
        public readonly ?float $rejectionRateAmongShown,
        public readonly int $uniqueNewRelevantCount,
        public readonly int $disagreementCount,
        public readonly array $rawCounts, // numerator/denominator per metric, for audit/display
        public readonly array $bySource,  // array<string namespace, self>
    ) {}
}
```

`$bySource` is computed by re-running the same aggregation once per
distinct `OpportunitySource` present in the window's exposures (not a
separate SQL strategy) — guarantees the per-source breakdown uses
*exactly* the same definitions as the aggregate, so they are provably
consistent with each other (a real risk the "sums/matches" acceptance
outcome exists specifically to catch).

## Never double-counting (explicit per unit of measure)

| Metric | Unit counted | Why this avoids double-counting |
|---|---|---|
| Review coverage, rejection rate | one `OpportunityExposure` row | An opportunity exposed twice (digest + review_queue, or two different weeks) is two real, distinct exposure *events* — correctly counted twice, because coverage/rejection are about how many *showings* got reviewed, not how many opportunities exist. |
| Noise rate, precision, proxy recall | one `Feedback` row | Two reviewers (or one reviewer twice) on the same exposure are two real feedback *events* — both count, since these metrics measure feedback-event-level agreement with the score, not opportunity-level truth. This is also why disagreement is tracked separately rather than silently resolved. |
| Unique new relevant | one `Opportunity` id (`distinct()`) | This metric is explicitly named "unique" — the one place a duplicate really would be double-counting, since the business question is "how many distinct new opportunities were worth showing", not "how many feedback events touched a new opportunity". |

## Testing

Five fixture-scenario tests (factories, not recorded HTTP responses — no
external I/O in this ticket) matching proposal.md's acceptance list
exactly, plus: a mixed-source test asserting `$bySource` values sum/match
the aggregate's raw counts; a test asserting no reference to
`Modules\Analytics` anywhere in `PipelineQualityMetrics.php`'s source
(same string-search convention as `FetchTedNoticesJobTest`'s provider-code
check); a test asserting a completely empty window (no exposures at all)
returns a report with every ratio `null` and every count `0`, not an
exception.

## Rollout and rollback

Additive only: two new files, one new test file. No migration, no config,
no scheduler entry, no UI. Rollback is a straight file deletion.

## Acceptance traceability

| Proposal acceptance outcome | Verified by |
|---|---|
| 5 required fixture scenarios | `PipelineQualityMetricsTest`, one test method per scenario |
| No division-by-zero | zero-feedback scenario + dedicated empty-window test |
| No double counting | duplicates scenario, exact-count assertions |
| Never reads `app_events`/Analytics | source-string-search test |
| Per-source breakdown consistency | mixed-source test |

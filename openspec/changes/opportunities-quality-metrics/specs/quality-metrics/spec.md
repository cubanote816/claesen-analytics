# Pipeline Quality Metrics (CLA-443 / OPP-013)

This specification defines a read-only aggregation service that computes
precision, a proxy for recall, noise/rejection rates, review coverage, and
per-source breakdowns from data the Opportunities module already persists.
It adds no schema, no UI, and no automatic job.

## Requirements

### Requirement: Ratios never divide by zero

Every ratio metric MUST be `null`, never `0`, `NaN`, or a thrown error,
when its denominator is zero.

#### Scenario: Zero feedback in the window

- GIVEN a window with exposures but no `Feedback` at all
- WHEN the report is computed
- THEN `precision`, `proxyRecall`, `noiseRateAmongReviewed` SHALL be `null`
- AND `reviewCoverage` SHALL be `0.0` (a real ratio over a real non-zero denominator)

#### Scenario: Completely empty window

- GIVEN a window with no exposures at all
- WHEN the report is computed
- THEN every ratio metric SHALL be `null`
- AND `uniqueNewRelevantCount`/`disagreementCount` SHALL be `0`
- AND no exception SHALL be raised

### Requirement: Precision and recall exclude non-feedback, never treat it as negative

`precision` MUST only consider exposures/feedback where a human assessment
exists. An exposure with no feedback MUST NOT be counted as `irrelevant`
in any metric.

#### Scenario: Partial feedback does not penalize unreviewed exposures

- GIVEN a window where half of the exposures received feedback and half did not
- WHEN the report is computed
- THEN `precision`'s denominator SHALL equal only the reviewed, Scored-tier feedback count
- AND `reviewCoverage` SHALL reflect the real reviewed fraction

### Requirement: Noise rate and rejection rate are distinct metrics with distinct denominators

The system MUST report `noiseRateAmongReviewed` (denominator: feedback
events) and `rejectionRateAmongShown` (denominator: all exposures) as two
separate values, never conflated into one number.

#### Scenario: Low coverage produces a low rejection rate independent of noise rate

- GIVEN a window where reviewed feedback is 100% `Irrelevant` but only 10% of exposures were reviewed
- WHEN the report is computed
- THEN `noiseRateAmongReviewed` SHALL be `1.0`
- AND `rejectionRateAmongShown` SHALL be `0.1`
- AND `reviewCoverage` SHALL be `0.1`

### Requirement: No double counting

Duplicate exposures of the same opportunity, or multiple feedback rows on
the same exposure, MUST each be counted according to their own metric's
defined unit (see design.md), never collapsed or inflated.

#### Scenario: The same opportunity exposed twice counts once for unique-new-relevant

- GIVEN an opportunity exposed twice in the window (e.g. `review_queue` then `digest`) with `Relevant` feedback on one of the exposures
- WHEN the report is computed
- THEN `uniqueNewRelevantCount` SHALL count that opportunity exactly once

#### Scenario: The same opportunity exposed twice counts twice for coverage

- GIVEN the same duplicated exposure as above
- WHEN the report is computed
- THEN `reviewCoverage`'s denominator SHALL include both exposure rows separately

### Requirement: Reviewer disagreement is reported, never silently consolidated

Two or more `Feedback` rows on the same exposure with different
`assessment` values MUST be counted by `disagreementCount`. No majority,
latest-wins, or other consolidation rule MUST be applied anywhere in this
service.

#### Scenario: Disagreement is counted but does not block precision/recall from using every row

- GIVEN one exposure with two `Feedback` rows, one `Relevant` and one `Irrelevant`
- WHEN the report is computed
- THEN `disagreementCount` SHALL be at least `1`
- AND both feedback rows SHALL still individually contribute to `noiseRateAmongReviewed`'s counts

### Requirement: Commercial outcomes never substitute relevance feedback

A `CommercialOutcome` of `Lost` (or `Won`) on an opportunity that received
`Relevant` feedback MUST have no effect on any metric in this service.

#### Scenario: A Relevant-but-Lost opportunity keeps its Relevant classification

- GIVEN an opportunity with `Relevant` feedback and a later `CommercialOutcome` of `Lost`
- WHEN the report is computed
- THEN that feedback SHALL still count as `Relevant` in every metric that uses it

### Requirement: Analytics/app_events is never a data source

This service MUST NOT query `Modules\Analytics`'s event store for any
metric.

#### Scenario: No Analytics reference exists in the service source

- GIVEN the source file of `PipelineQualityMetrics`
- WHEN inspected
- THEN it SHALL NOT reference `Modules\Analytics` or `app_events`

### Requirement: Per-source breakdown is consistent with the aggregate

`bySource` MUST use the exact same metric definitions as the top-level
report, computed over the same window restricted to each source.

#### Scenario: Mixed-source window sums/matches correctly

- GIVEN a window with exposures from two different `OpportunitySource` records
- WHEN the report is computed
- THEN each source's entry in `bySource` SHALL reflect only that source's exposures/feedback
- AND the raw counts across all `bySource` entries SHALL sum to the aggregate's raw counts

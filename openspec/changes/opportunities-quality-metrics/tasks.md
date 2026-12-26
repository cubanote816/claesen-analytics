# CLA-443 — Implementation Task Plan (OPP-013)

Converts `design.md` into strict-TDD Work Units. Running under this
session's standing autonomous-implementation authorization (no per-Work-Unit
GO required) — scope strictly limited to what proposal.md authorizes.

## Scope Guardrails

- Add exactly: `PipelineQualityReport`, `PipelineQualityMetrics`, and their
  tests.
- No schema/migration change — every field needed already exists.
- No change to `WeeklyPipelineDigestMail`, `opportunities:send-weekly-digest`,
  or any Filament resource.
- No numeric fit_score threshold invented; no disagreement consolidation
  rule invented.
- Never query `Modules\Analytics`/`app_events`.
- Factories only for fixtures — no recorded HTTP responses needed (no
  external I/O in this ticket).

## Verification Command Policy

- Focused RED/GREEN loop:
  `docker exec claesen_api_opportunities_module-laravel.test-1 php artisan test <path>`.
- After the Work Unit:
  `php artisan test --testsuite=Modules --filter=Opportunities` must stay
  green with no regression (baseline 405/405 after CLA-441).
- `./vendor/bin/pint --test` on touched files before commit.

## Acceptance Keys

| Key | Requirement |
|---|---|
| Q1 | Review coverage: fraction of exposures with any feedback |
| Q2 | Precision: among Scored-tier + reviewed, fraction Relevant |
| Q3 | Proxy recall: among Relevant feedback, fraction Scored-tier |
| Q4 | Noise rate among reviewed vs. rejection rate among all shown are distinct metrics |
| Q5 | Unique new relevant per source, counted once per opportunity |
| Q6 | Reviewer disagreement reported as a diagnostic, never consolidated |
| Q7 | Every ratio is null (never 0/NaN/exception) when its denominator is zero |
| Q8 | Never reads Analytics/app_events |
| Q9 | Per-source breakdown consistent with the aggregate |

## Work Unit 1 — `PipelineQualityReport` + `PipelineQualityMetrics`

**Dependency:** none (all inputs already exist). **Finish boundary:** all 5
required fixture scenarios pass, plus the empty-window, mixed-source, and
Analytics-isolation tests. **Rollback boundary:** remove both new files and
the test file; no schema impact.

- [x] RED — `Modules/Opportunities/tests/Feature/PipelineQualityMetricsTest.php`:
  one test per required scenario (zero feedback, partial feedback,
  duplicates, disagreement, relevant+Lost), plus: empty window returns all
  nulls/zeros without raising; mixed-source `bySource` sums/matches the
  aggregate's raw counts; source file of `PipelineQualityMetrics.php`
  contains no reference to `Analytics`/`app_events`. Trace: Q1–Q9.
- [x] GREEN — `Modules/Opportunities/Support/PipelineQualityReport.php`
  (plain immutable value object) and
  `Modules/Opportunities/Services/PipelineQualityMetrics.php` per
  design.md's query shape and null-on-zero-denominator rule.
  Trace: Q1–Q9.
- [x] TRIANGULATE — a sixth scenario not explicitly required by the
  ticket but a real edge case the design surfaces: an opportunity with
  `Relevant` feedback whose `latestEvaluation` is `null` (never evaluated
  — e.g. hard-filtered before scoring, or evaluation pending) must be
  excluded from precision's denominator (no evaluation means no "Scored"
  claim to test) but still counts toward proxy recall's denominator as a
  real Relevant-but-not-Scored case (recall's whole point is measuring
  what the score missed). Trace: Q2, Q3.
- [x] REFACTOR — confirm `PipelineQualityMetrics` performs no writes, no
  Analytics/queue/mail dependency; confirm `PipelineQualityReport` is
  truly immutable (readonly properties, no setters).

Commit: `901c52d`. 10/10 `PipelineQualityMetricsTest` green. Full
Modules/Opportunities regression: 415/415, no regressions (baseline
405/405 after CLA-441). CLA-443 implementation complete.

## Acceptance Traceability Summary

| Work Unit | Coverage |
|---|---|
| 1 | Q1–Q9 |

## Explicit Non-authorization

This plan does not authorize modifying the weekly digest, adding a
Filament widget, or inventing a disagreement-consolidation rule. Those
remain separate, future, explicitly-scoped tickets.

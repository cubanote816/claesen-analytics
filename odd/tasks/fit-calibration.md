# CLA-747 — Fit calibration (OPP-036)

This makes the fit ranking put real lighting work first: CPV specificity in the technical axis, a deadline that no longer subtracts, and lists sorted by fit. It affects every source. Branch `feature/opportunities`; no push, no deploy.

## Specs

- **S1** — CPV specificity, the user's choice verbatim: "Sin depender del orden (Recomendado)".
  - In `TechnicalFitScorer`, the `cpv_in_scope` points depend on which scope codes the notice carries, regardless of order:
    - any **core** code → the full `cpv_in_scope` rubric points (60);
    - only **adjacent** codes → half (30);
    - no scope code → 0.
  - Core: `34928500 34928510 34928520 34928530 31527200 31500000 45316000 45316100 45316110 50232100`.
  - Adjacent: `45212200 45212210 45212220 45212221 45212230 45310000 45311000 31214500 45314120`.
  - Core ∪ adjacent must equal `TedCpvScope::CODES` exactly, and a test pins that.
  - The `basis` records which tier applied.
- **S2** — Weights, the user's choice verbatim: "60 / 40 (Recomendado)" and "No resta: desempate + alerta (Recomendado)".
  - Append a new `axis_weights` ScoringParameter row: technical 60, economic 40, temporal 0.
  - The temporal axis is still computed, and its `short_preparation` flag is still raised.
  - The scoring version goes from `v1` to `v2`.
- **S3** — Ordering, the user's choice verbatim: "No resta: desempate + alerta".
  - The review workspace (`OpportunityResource`) and the weekly digest are ordered by latest `fit_score` descending, then `submission_deadline_at` ascending, with nulls last.
- **S4** — No title keywords, the user's choice verbatim: "No, por ahora solo CPV (Recomendado)". This respects CLA-608.
- **S5** — GO, the user's choice verbatim: "Sí, T1–T4".
  - T4 re-evaluates the open BOSA competitions in dev (`opportunities:evaluate --source=bosa --force`, within the limit).
  - T4 also updates `docs/reports/belgica-mercado-publico-2026-11.md` with the new order.

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T1 ✅ CPV specificity tiers in `TechnicalFitScorer` (+ core/adjacent lists) | S1, S4 | inline | `a093c60a` |
| T2 ✅ axis_weights 60/40/0 row + scoring version v2 | S2 | inline | `fe0dcc90`, `8abe4c17` |
| T3 ✅ Sort review workspace and digest by fit desc, deadline asc | S3 | inline | `f802b0c3` |
| T4 ✅ Re-evaluate open BOSA in dev + update the report | S5 | inline | see the closing commit |

## Log

- **L1** (2026-11-29) — User: "si", accepting the parent's offer to plan the next Belgium step (reading the estimated value).
  - The measurement refuted that plan: only 2 of 52 open BOSA competitions carry a value in the XML, and value alone does not leave `needs_review`.
  - The user then chose "A — Orden por encaje en BOSA (Recomendado)".
- **L2** (2026-11-29) — Diagnosis in dev over 76 BOSA evaluations:
  - 37 of 76 score exactly 85 on technical fit, because any in-scope code gives 60.
  - Jubelpark and a housing lot have the same technical 85. Only the deadline separates them (temporal 20 vs 100), which gives fits of 66.43 vs 89.29.
  - The simulation with S1 + S2 + S3 puts 5 real lighting jobs on top.
- **L3** (2026-11-29) — The explorer found that the "main CPV = first element" premise is reliable only for BOSA and TenderNed (TED, Germany and NRW concatenate per lot), so the user picked the order-independent rule.
  - It also found that weight 0 is valid (`assertAxisWeights`: ints ≥ 0, sum 100).
  - `ScoringParameter` is append-only.
  - The evaluation hash includes `scoring_version` and the evaluation day, while `--only-pending` ignores the version.
  - Neither `OpportunityResource` nor the digest orders by anything today.
- **L4** (2026-11-29) — The worker for T1–T3 stalled right after starting and changed nothing, so it was not retried; T1–T3 were done inline, RED-first.
  - **T1:** RED was `60 ≠ 30` and an undefined `CORE`. An earlier `QueryException` came from a test DB left dirty by a run killed at 180 s, not from the rule.
  - **T2:** RED on all 4 tests. Two corrections were made to the tests themselves, not to the rule:
    - `ScoringParameters::current()` is an instance method that takes a key;
    - MySQL JSON reorders object keys, so array comparisons use `assertEquals`.
  - **T2 design constraint:** the pinned invariant "enabling the module seeds nothing", so the migration appends only to an already-seeded environment.
  - **T3:** RED was insertion order. `OpportunityRanking` is shared by the workspace and the digest.
  - Focused tests: T1 33/33, T2 101/101, T3 36/36.
- **L5** (2026-11-29) — Full Opportunities suite: 776/777.
  - The single failure was `MigrationOwnershipTest` pinning 25 migration files; the new data migration is the 26th. The guard was updated deliberately in `aea77bcf` and passes (24/24 with ScoringParameterTest).
  - A diagnostic run stopped mid-test had left the sentinel table in the testing DB; it was already gone at the next check.
- **L6** (2026-11-29) — T4 in dev:
  - `migrate` appended the 60/40/0 row (id 7) after the 50/30/20 row (id 2), so history is kept.
  - The 51 open BOSA competitions were re-evaluated by id: 51/51 in v2, all `needs_review`, with no new Gemini calls (cached extractions).
  - The `OpportunityRanking` order puts the two core lighting notices first (Fluvius *Standaard lichtmasten*, Kaaitheater), then the adjacent group by deadline.
  - Accepted limit: lighting work without a core CPV code (ULiège B20) stays in the middle group.
  - The management report was updated (sections 2 and 5).

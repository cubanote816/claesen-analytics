# CLA-750 — Required erkenning from BOSA (OPP-038)

This stores and shows the Belgian erkenning (contractor accreditation: category plus class) that a BOSA publication requires. Comparing it against Claesen's own erkenning waits for management. Branch `feature/opportunities`; no push, no deploy.

## Specs

- **S1** — Scope, user's choice verbatim: "T1 + T2 ahora; T3 con los datos de gerencia (Recomendado)".
- **S2** — For the later T3, user's choice verbatim: "Marca una alerta, no descarta (Recomendado)".
  - When Claesen lacks a required category or class, raise a flag `erkenning_insufficient`. Never eliminate.
- **S3** — Source of the data: BOSA publication `dossier.accreditations`, a map of category code to required class.
  - Real examples: `{"P1": 3}`, `{"P2": 7}`, and several categories in one publication.
  - Store one row per (notice, category) with the class as an integer.
  - Store it in a separate table, because notices are append-only (precedent: `WorksAward`, CLA-612).
  - Write it idempotently, for new and already-existing notices, so that re-running the BOSA fetch backfills.
  - A publication without accreditations stores nothing.
- **S4** — Display: the review workspace (*Kansen*) shows the required erkenning (e.g. "P1 · klasse 3") in a list column and on the record view.
  - Labels in nl/en/fr/de with key parity (`ModuleTranslationsTest`).
  - Show the "none required or not declared" state explicitly, not as an empty cell.

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T1 ✅ Accreditations table + model + write from `FetchBosaNoticesJob` (idempotent, also for existing notices) | S3 | worker | `aad55f52` |
| T2 ✅ Show the required erkenning in `OpportunityResource` (column + infolist, 4 languages) | S4 | worker | `65b1f098` |
| T3 Compare against Claesen's erkenning → flag `erkenning_insufficient` | S2 | — | blocked: management data |

## Log

- **L1** (2026-11-30) — Diagnosis of `unrecognized_requirement`:
  - It is not on every evaluation: 30 of 65 v2 evaluations have none.
  - Gemini's `mandatory_requirements` returns scope, execution conditions and norms. Only 2 of 62 texts are real requirements, and both are erkenning.
  - The user chose "B — Erkenning estructurada desde BOSA".
- **L2** (2026-11-30) — Measured over the last 60 days of BOSA in Claesen's CPV scope (291 publications):
  - 65 of 160 competitions carry `dossier.accreditations`; 32 of 131 awards do.
  - Categories: P1 52, P2 17, N1 9, several D codes. Classes run 1–7.
  - 17 publications list more than one category. Whether those are cumulative or alternatives is unknown.
- **L3** (2026-11-30) — User answers S1, S2, and GO "Sí".
- **L4** (2026-11-30) — T1 and T2 done by the worker.
  - RED: T1 10/10. T2's 7 tests failed for the rule. The backfill test's RED came from a test-helper bug (a second `Http::fake()` does not replace the first), so that path is verified GREEN only.
  - Full Opportunities suite: 794/794; pint clean.
  - Choices: `GuardsAppendOnlyRecords` and `restrictOnDelete`, mirroring `WorksAward`. CHECK `REGEXP_LIKE(category, '^[A-Z0-9]+$', 'c')` (case-sensitive under the ci collation) and class 1–8.
  - The FK is named explicitly, because the generated name exceeded MySQL's 64-character limit.
- **L5** (2026-11-30) — Dev backfill: a BOSA re-fetch since 2026-01-01 read 1,538 publications with 0 failed.
  - 648 accreditation rows on 461 of 1,528 BOSA notices.
  - 60 competitions open on 2026-11-30, 23 of them requiring an erkenning, mostly P1.
  - T3 stays blocked on management providing Claesen's categories and classes.

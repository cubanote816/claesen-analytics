# BOSA demo connector (CLA-727 / OPP-035)

Manual connector for Belgium's public procurement portal (publicprocurement.be SPA API), built to show management measured value before asking for the email route (CLA-414). Viability spike: CLA-716. Branch `feature/opportunities`. No push, no deploy.

## Specs

- **S1** — Purpose, verbatim: "en una primera etapa debemos scrapear la SPA para demostrarle valor a agerencia y que esta confie en el sistema para que no exista frixion al solicitar conectarlo con el email". Scope: "optimizarlo solo para belgica por ahora con el objetivo de poder proporcionar resultado de valor a la gerencia."
- **S2** — Secret, user's choice verbatim: "Leer env.config.js en cada corrida (Recomendado)". The client secret is never stored in the repository, `.env` or config.
- **S3** — TED overlap, user's choice verbatim: "Saltar si coincide exacto con TED (Recomendado)". Skip a BOSA publication only when one of its `publicationReferenceNumbersTED` exactly matches an existing TED `Opportunity`. Otherwise ingest it.
- **S4** — Implementation scope, user's choice verbatim: "T1–T5: demo completa (Recomendado)".
- **S5** — Access conditions, from the measurement authorization the user approved (CLA-716, option A: "Usar el token público, solo para medir"):
  - Low rate: at least 1 s between calls.
  - Internal use only.
  - No redistribution.
  - Manual, never scheduled.

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T1 ✅ `BosaClient` (token from env.config.js, BelGov-Trace-Id + Accept-Language, pagination, backoff, rate) + real fixtures | S2, S5 | worker | `611bec92`, `d0376893` |
| T2 ✅ `BosaPublicationMapper` + `FetchBosaNoticesJob` + `--source=bosa --since` | S1, S3, S5 | worker | `eaa9dc1e`, `d0376893` |
| T3 ✅ `opportunities:evaluate` manual command | S1, S4 | worker | `9ea433e8` |
| T4 ✅ Award winners via the detail's `versions[].notice.xmlContent` (eForms) + `TedWinnerContactParser` | S1, S4 | worker | `3651e6db` |
| T5 ✅ Measured Belgium report for management (`docs/reports/belgica-mercado-publico-2026-11.md`) | S1, S4 | inline | see the report commit |

## Log

- **L1** (2026-11-19) — Original request: "audita lo que hemos hecho presenta un informe y crea una ruta para obtimizarlo solo para belgica por ahora con el objetivo de poder proporcionar resultado de valor a la gerencia."
- **L2** (2026-11-19) — "en una primera etapa debemos scrapear la SPA para demostrarle valor a agerencia y que esta confie en el sistema para que no exista frixion al solicitar conectarlo con el email. esta pregunta creo que ya te la habia hecho si a la gerencia le llegan los email que venta representa que la app los procese si la gerencia recibe las alertas que desea directamente"
- **L3** (2026-11-20) — CLA-716 spike measured, window 2026-01-01 to 2026-09-30, `TedCpvScope`:
  - BOSA has 1,289 in-scope publications against 351 on TED for BE.
  - At least 73% of BOSA is not reachable via TED.
  - `tedPublished` is unreliable for measuring overlap.
  - Requests need the `BelGov-Trace-Id` and `Accept-Language` headers, or they get HTTP 400.
- **L4** (2026-11-20) — User answers: S2, S3 and S4 above. GO for implementation.
- **L5** (2026-11-20) — Fixture capture findings. Real, redacted fixtures are in `Modules/Opportunities/tests/Fixtures/bosa/`; `env.config.js` and `token.json` are synthetic.
  - `publicationReferenceNumbersTED` holds **BOSA references** (e.g. `IB230926_pub01`), not TED publication numbers.
  - The TED publication number is in the detail `GET /api/dos/publication-workspaces/{id}`, at `versions[].notice.publicationId` (e.g. `657097-2026`). S3 is therefore implemented by fetching the detail only for publications whose TED references are non-empty.
  - The `/notices` zip contains PDFs, not XML.
  - The detail also carries the eForms XML at `versions[].notice.xmlContent`. On a national E4 award, `TedWinnerContactParser` parses it unchanged: APK INFRA GROUP WEST, Dendermonde, for *Ledverlichting voor 4 voetballocaties*.
  - Public page URL: `https://www.publicprocurement.be/publication-workspaces/{id}/general`, inferred from the SPA router and not browser-verified.
  - Tests run through Sail; host `php artisan` cannot resolve `mysql`.
- **L6** (2026-11-20) — Independent verification, escalated as item 2 (security). Verdicts: S2 FAIL, S3 PASS, S5 PARTIAL. All findings were fixed RED-first in `d0376893`:
  - pinned HTTPS origin for the token, and no redirects;
  - sanitized errors that never include response bodies;
  - an enforced 1 s minimum plus a cache lock against overlapping runs;
  - absolute `--since` required for bosa.
  - Suite 705/705 (3043 assertions); pint clean.
  - Real dev run `--since=20260901 --limit=20`: 20 fetched, 20 ingested, 0 failed.
  - Incident: this worktree's own Sail MySQL (port 3311) was empty, so it was migrated (128 tables). The main checkout's stack (`claesen_api_web_oficial`) was not touched.
- **L7** (2026-11-20) — T3 done in `9ea433e8`, with RED observed: 15 tests failed with CommandNotFound before the command existed.
  - Focused tests: 30/30.
  - Real dev run `--source=bosa --limit=3`, Gemini on europe-west1: the first attempt failed 3/3 because the module seeders were missing. After seeding `OpportunityScoringParameterSeeder` and `OpportunityCapabilityRegistrySeeder`, 3 were evaluated, all `needs_review` with fit 28–48. They are noise (an HV cabin, lifts, insulation), as expected.
  - Defect fixed inline, RED-first: the command exited 0 even when every evaluation failed. It now exits non-zero when `failed > 0`.
- **L8** (2026-11-20) — T4 implemented, RED observed (6 failed in the job test, 2 in the mapper test).
  - Award subtypes (E4, 29–37) fetch the detail, reusing the S3 one when there is one, and parse the latest version's `xmlContent` with an unchanged `TedWinnerContactParser`.
  - Only `winner_name` and `winner_identifier` are stored. Contacts are never stored.
  - **Deviation, accepted:** only the first winner is stored, matching TED and TenderNed, because Competitor Intelligence matches `winner_name` exactly. Consequence for T5: "did Claesen win" must inspect every winner, not just `winner_name`.
  - Focused tests: Bosa 75/75, TedWinnerContactParserTest 7/7, pint clean.
  - Full suite 741/741 (3155 assertions). Committed in `3651e6db`; runbook follow-up in `71a407d8`.
- **L9** (2026-11-20) — T5 data, measured in dev:
  - BOSA load 2026-01-01 → 2026-11-20: 1,505 fetched, 1,495 ingested, 10 skipped as TED duplicates, 0 failed (15 min 38 s).
  - 726 awards (672 with a winner, 567 distinct winners). 75 competitions open.
  - All 75 open competitions were evaluated with Gemini on europe-west1: AI succeeded on all 75, all `needs_review`, because `value_unknown` (BOSA search gives no value) leaves profitability unknown.
  - The fit score is miscalibrated for BOSA: *Openbare verlichting in het Jubelpark* gets 66 while a housing lot gets 89.
  - An all-winners scan of the 726 awards (read-only) found 4 Claesen wins, KBO 0413.993.228. 2 of them are BOSA-only (Wevelgem, Heuvelland); TED `winner-name~Claesen` in BE for 2026 returns only the other 2.
  - Operational slip: one evaluation run was launched over the whole source instead of the 75 open ones. It was stopped after 1 extra evaluation.
- **L10** (2026-11-20) — Second independent verification (Risk item 2, range `10abb5cb..8ecaaef5`): **FAIL**.
  - The EU guard accepted any `europe-*` region (London and Zurich are not EU) and plain http.
  - `FetchBosaNoticesJob` logged `getMessage()` in two catches.
  - The lock TTL was 1 h.
  - An empty `--since-days=` was ignored.
  - One fixture still held a fax number.
  - All were fixed RED-first in `2bd8dccb`: the guard is now exactly `https://europe-west1-aiplatform.googleapis.com` (rule 12), logs carry the workspace id and exception class only, the TTL is 6 h, and the fixtures are fully synthetic. Suite 746/746.
  - Out of scope, in shared `Modules/Intelligence` code that predates this feature, now ticketed as **CLA-732**: raw token and Gemini logs, Bearer POST following redirects, and `GeminiEuResidencyTest` accepting `europe-*`.
- **L11** (2026-11-20) — Third independent verification (of `2bd8dccb`): the four security points are **FIXED** and no new item-2 exposure was found.
  - Remaining: a LOW CLI gap (a bare `--since-days` flag was still ignored) and doc drift. Both were fixed inline, RED-first, in the closing commit.
  - Per the bounded-verification rule, there is no fourth verifier run.

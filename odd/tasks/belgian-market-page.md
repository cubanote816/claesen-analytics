# CLA-753 — "Mercado belga" page for management (OPP-039)

This adds a read-only page in the back-office panel so management sees the Belgian procurement value live in the web app before any request is made to them. The production pilot is planned separately. Branch `feature/opportunities`; no push, no deploy.

## Specs

- **S1** — Goal, the user's words verbatim: "creo que primero debemos de mostrarle valor a la gerencia desde la web y una ves que vean que si es util hacerles los pedidos".
- **S2** — The user chose a read-only page ("Sí, página de solo lectura (Recomendado)"). It shows:
  - the contracts won by Claesen (KBO 0413.993.228), marking the ones only on BOSA;
  - BOSA vs TED volume in scope;
  - open competitions in `OpportunityRanking` order, with the required erkenning and the deadline;
  - the most frequent competitors.

  The data comes from the database, with no live calls. The page is BETA, visible to `super_admin`/`admin` only, in nl/en/fr/de, and follows `DESIGN.md`.
- **S3** — Where management sees it, the user's choice verbatim: "En producción, como piloto". That is a separate ticket and plan, not part of this feature.
- **S4** — GO, the user's choice verbatim: "Sí, empezando por el boceto (T0–T2) (Recomendado)".
- **S5** — Declared limit: the page shows what is in the database. The report's 1,289 vs 351 came from direct API counts.

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T0 ✅ Design-system sync + artboards on the canvas (gentle-design) | S2, S4 | worker + parent fixes | `f5540a9f` |
| T1a ✅ Persist the TED publication numbers found in the BOSA detail (side table, idempotent, a re-fetch backfills) | S2 | inline | `5a7311ba` |
| T1b ✅ `BelgianMarketSnapshot` read model | S2, S5 | inline | `69146142` |
| T2 ✅ Filament V5 page (read-only, BETA, roles, 4 languages, DESIGN.md) | S2 | inline | `5803c6c6` |
| T3 ✅ Replace the misleading BOSA/TED ratio with "not on TED according to BOSA" + route guard | S2, S5 | inline | `90f16e74` |

## Log

- **L1** (2026-11-30) — The user's direction is S1. Decisions S2, S3 and S4 above.
- **L2** (2026-11-30) — Context:
  - The Opportunities module has no dashboard page; it has the Kansen, Werf-opdrachten and Commercial preferences resources.
  - The branch is 204 commits ahead of `origin/main`, and nothing is deployed.
  - `gentle_design list` reports five design sources and no `design/system.md`, so a sync is required first.
- **L3** (2026-11-30) — T0 (S2, S4): design-system sync written to `design/system.md` + `design/system.html`; artboards in `design/belgian-market-page/` (`01-executive-summary.html`, `02-action-list-first.html`, manifest `design.json`). No artboard chosen yet; both are alternatives.
- **L4** (2026-11-30) — The parent corrected the artboards before showing them:
  - The invented sidebar items (Projecten, Facturen, Terreinen…) were replaced by the panel's real groups (*Groei & Acquisitie*: Kansen, Werf-opdrachten, Werf-leads, Bedrijfsregels).
  - The NL translation "allemaal winnaars" was fixed to "telkens alle winnaars".
  - The unmeasured "fit 55 of lager" claim was removed.
  - The Masterplan OK row was filled from dev data (AZ Sint-Jan Brugge AV, 07-12-2026, P1 · klasse 5) and placed in deadline order within fit 55.
  - Canvas opened.
- **L5** (2026-11-30) — User's choice, verbatim: "01 — Resumen ejecutivo (Recomendado para gerencia)".
  - Chosen artboard: `design/belgian-market-page/01-executive-summary.html`. `02-action-list-first.html` stays as an alternative.
  - Next: record the handoff with `gentle_design implement`, then T1 `BelgianMarketSnapshot`, then T2 the Filament page.
- **L6** (2026-11-30) — Handoff recorded: `gentle_design implement belgian-market-page/01-executive-summary.html`.
  - Data gap found: the BOSA connector uses the detail's TED `publicationId` only for dedupe and never stores it, so the page could not mark "Enkel op BOSA".
  - T1 therefore splits into:
    - **T1a:** persist the TED publication numbers in a side table, mirroring the CLA-750 accreditations;
    - **T1b:** the read model.
  - Semantics: a BOSA notice is "only on BOSA" when the BOSA detail names no TED publication. The flag `tedPublished` is unreliable (CLA-716).
- **L7** (2026-12-01) — The worker for T1 failed (process cleanup, capacity quarantined) without changes, so T1a, T1b and T2 were done inline, RED-first.
  - RED: T1a 6/6 (missing table), T1b 9/9 (missing classes), T2 4/4 (missing page).
  - GREEN: T1a 55/55, T1b 9/9, T2 14/14 (including translation parity and BETA).
- **L8** (2026-12-01) — Dev re-fetch since 2026-01-01: 1,541 read, 0 failed.
  - The real snapshot shows exactly the 4 known Claesen wins. The 2 marked "only on BOSA" (Wevelgem, Heuvelland) are the two verified absent from TED; the other two carry 379893-2026 and 381782-2026, matching the November verification.
  - 67 open tenders, 2 core (Kaaitheater, RA Clavinoise).
  - Competitors: APK Infra West 4, Niagara 4, Jacops 3, Varda 3.
- **L9** (2026-12-01) — The BOSA/TED ratio KPI showed **120.5×** in dev against the measured 3.7×. Dev TED holds only 250 open competitions and no BE awards, and TED serves only ~90 days, so the ratio is structurally wrong from the database.
  - User's choice, verbatim: "Reemplazarlo por \"solo en BOSA\" (Recomendado)".
  - T3 replaced it with the share of BE BOSA publications that BOSA itself does not link to TED, with a caveat that BOSA underestimates the overlap. Real dev value: 626 of 723 (87%).
  - Route guard updated deliberately (`ModuleInertnessTest`).
- **L10** (2026-12-01) — Full Opportunities suite: 813/814.
  - The one failure was a flaky pre-existing test (`winner detail calls go through the one second throttle`): the client measures elapsed time with the real clock while Sleep is faked, so it failed alone and passed with its class.
  - Fixed in the test with `freezeTime()` (`97bb22c2`), the pattern `BosaClientTest` already uses. It now passes alone and the class gives 33/33.
- **L11** (2026-12-01) — Canvas handoff marked implemented. Preview: `http://localhost:8011/belgian-market` (login required).
  - The page was not compared visually with the artboard; only Livewire render tests ran.
  - The production pilot is a separate ticket.
- **L12** (2026-12-01) — User feedback on the live page, verbatim: "la ui la podemos mejorar ... de donde optines la confirmacion que dices que claesen gano algunos contratos? nada es clicleable para ver sus detalles".
  - Answered where the wins come from: BOSA award notices whose winner company number matches KBO 0413.993.228; 2 of the 4 are also confirmed independently on TED (winner-name "Claesen NV"); not cross-checked against the ERP.
  - User GO: "Sí, enlaces + arreglos de diseño".
  - T4: links to Kansen, BOSA and TED; fixed column widths; short-preparation under the date; dash for "none".
  - RED 3/3, GREEN 23/23. Assets rebuilt.
  - The BOSA URL pattern comes from the SPA router and was not opened in a browser.

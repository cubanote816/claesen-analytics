# Bertels backoffice redesign (KNX-87 A, MAG-17 B, MAG-18 C)

Branch `feat/bertels-redesign` from `main`. The approved specification is the local, untracked `odd/tasks/bertels-redesign/PROMPT.md` (with `prototype.reference.html` and `*.png`): it holds internal data and is excluded from Git on purpose (`.git/info/exclude`) — never commit that folder. Every worker reads it there.

## Specs

- S1 — User, verbatim: "Lee odd/tasks/bertels-redesign/PROMPT.md e impleméntalo tal cual."
- S2 — Ticket A (KNX-87): PROMPT.md sections A1–A5 (palette, dark tokens in `content-theme.blade.php`, collapsible sidebar, «Content & Website» group, tests).
- S3 — Ticket B (MAG-17): PROMPT.md sections B1–B6 (common table pattern, sort by every column with empties last, New Products, Stock, Archive, tests).
- S4 — Ticket C (MAG-18): PROMPT.md section C (CAFCA sync page as a Filament table with summary and next sync, tests).
- S5 — PROMPT.md "Límites", "Cierre de cada ticket" and "Está terminado cuando" apply to every ticket.

## Tasks

- T1 — A (S2, S5). Route: worker. Commit: KNX-87 commit (see git log), after the user's GO ("go"). Evidence: BertelsSidebarTest RED 9 failed → 21 passed; closing set 209 passed; Modules/Magazijn 366 passed; DESIGN.md lint 0 errors; screenshots reviewed (local dev).
- T2 — B (S3, S5). Route: worker, after T1 (uses A's styles). Commit: pending (after the user's GO). Evidence: BertelsTableSortTest RED 26 failed/4 passed → 30/30; BertelsTablePatternTest 24/24; closing set 587 passed (Modules/Magazijn, BertelsSidebarTest, documentation coverage, ClaesenBaseline); DESIGN.md lint 0 errors; local browser checks and screenshots.
- T3 — C (S4, S5). Route: worker, after T2 (same worktree and test database). Commit: pending.

## Log

- L1 — Request (2026-12-24) and plan GO: one branch, three commits A → B → C; diff, tests and screenshots before each commit, then the user's GO. Browser checks run locally (dev backoffice with the dev login), not on backoffice.claesen.local.
- L2 — T1 (A) implemented (2026-12-24), not committed: palette, collapsible nested sidebar, «Content & Website», content theme, tests (BertelsSidebarTest 21/21), local browser checks (1500/390, open/collapsed, dark/light, panel switch without reload), DESIGN.md/CLAUDE.md/handoff.md/Website guide. Awaiting the user's GO on diff, tests and screenshots.
- L3 — T2 (B) implemented (2026-12-24), not committed: common table pattern (`Support/BertelsTable`, `BertelsTablePage`, `TableSort`), tabs, filters in sight, no group by, icon row actions with sticky column, empties last on every column in SQL, New products / Stock / Archive columns per B3–B5, Warehouse `navigationSort` 1–4 (Stock, CAFCA sync, New products, Archive). Tests: `BertelsTableSortTest` (30), `BertelsTablePatternTest` (24), `CandidatePanelTest`/`MagazijnStockScreenTest` moved to `activeTab`. Browser (local dev, 1500/390, dark/light, Bertels ⇄ Claesen without reload: Claesen computed styles identical): New products shows the 4 rows added through the API, Stock real data, Archive empty in the dev DB (rows not browser-verified). Deviations: bulk action sits in the search/filter row while rows are selected (Filament renders it in the toolbar, not in the selection bar); «Sorted by…» is a line under the pagination (the pagination sizes itself with a container query); photo and «Matches a product» sort with/without (without first when ascending). Docs: DESIGN.md «Bertels table pattern», Magazijn guide en/nl, CLAUDE.md, handoff.md. Awaiting the user's GO on diff, tests and screenshots.
- L4 — T2 (B) review fix (2026-12-24), not committed: user decision «GO, arreglando antes el badge (recomendado)». Badges in Bertels tables no longer wrap (`white-space: nowrap`, never cut) and the columns are sized per locale for the longest label: New products status 180px nl («Aangemaakt in CAFCA») / 154px en («Created in CAFCA»), Archive block 130px nl / 138px en; Description and «Looks like…» absorb it (86px each at 1500px nl). Tests: `BertelsTablePatternTest` +3 (nowrap rule, widths nl/en); with `CandidatePanelTest` and `BertelsSidebarTest` 68 passed. Browser: single-line badges (24–26px), no horizontal overflow at 1500, scroll inside the card at 390.
- L5 — Review of the one-line badge (180px) squeezed Description to 86px and clipped words; user choice "Columna de 136 px (recomendado)": status 136px / block 138px for every locale, badges wrap only between words, long words in text cells wrap (overflow-wrap: anywhere).

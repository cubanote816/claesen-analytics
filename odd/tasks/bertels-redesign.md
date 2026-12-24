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
- T2 — B (S3, S5). Route: worker, after T1 (uses A's styles). Commit: pending.
- T3 — C (S4, S5). Route: worker, after T2 (same worktree and test database). Commit: pending.

## Log

- L1 — Request (2026-12-24) and plan GO: one branch, three commits A → B → C; diff, tests and screenshots before each commit, then the user's GO. Browser checks run locally (dev backoffice with the dev login), not on backoffice.claesen.local.
- L2 — T1 (A) implemented (2026-12-24), not committed: palette, collapsible nested sidebar, «Content & Website», content theme, tests (BertelsSidebarTest 21/21), local browser checks (1500/390, open/collapsed, dark/light, panel switch without reload), DESIGN.md/CLAUDE.md/handoff.md/Website guide. Awaiting the user's GO on diff, tests and screenshots.

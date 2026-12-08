# CLA-804 — Evaluate new TED tenders daily; skip expired ones before calling Gemini

- **Ticket:** CLA-804 (related: CLA-773 pilot, CLA-794 BOSA schedule, CLA-779 extraction usage). **Branch:** `feat/cla-804-daily-evaluation` from `origin/main` 02cebe44. **Worktree:** `/home/totti/claesen_api_opportunities_module` (own Sail stack; run tests with `docker exec -u sail -w /var/www/html -e APP_LOCALE=en claesen_api_opportunities_module-laravel.test-1 php artisan test …`).
- **Why:** in production TED loads open tenders daily at 06:00, but `opportunities:evaluate` is not scheduled (not in code, no server cron — verified 2026-12-07), so new tenders stay unscored. And `evaluate` calls Gemini for tenders whose deadline already passed (BOSA is loaded by publication date), paying ≈0.0024 USD each for a result the evaluator then marks `deadline_passed`.

## Specs

User, verbatim (2026-12-08): "adelante abrelo e implementalo" (on the proposal: "Programar evaluate todos los días después de las cargas … --only-pending, con un --limit acotado … Saltear las licitaciones vencidas antes de llamar a Gemini … Lo mismo para BOSA cuando se programe (CLA-794)").

- **S1** — The scheduler runs `opportunities:evaluate --source=ted --limit=100 --only-pending` daily at 07:30 Europe/Brussels (after TED 06:00, TED works 06:30, works leads 07:15), `withoutOverlapping`. Registered where the TED fetch entries are registered (Opportunities service provider). The ClaesenBaseline `schedule.txt` snapshot gains exactly this line. BOSA evaluation is added by CLA-794, not here.
- **S2** — Before any extraction or Gemini call, an opportunity whose latest notice has a structured `submission_deadline_at` earlier than today (Europe/Brussels date) is skipped: no Gemini call, no evaluation row, no `ai_usage_events` row, and it does not consume `--limit`. A notice with a null `submission_deadline_at` is still evaluated (the deadline may be in free text). A deadline of today is still evaluated. The notice/opportunity data is kept (market view).
- **S3** — `--force` keeps its meaning (re-evaluate even if already evaluated) but still skips expired tenders.
- **S4** — The final output line reports the expired count, e.g. `Evaluation of [ted] finished — evaluated: X, skipped: Y, expired: Z, failed: W` (`skipped` keeps meaning "already evaluated").
- **S5** — Docs: the Opportunities user guide (`Modules/Opportunities/docs/user-guide/en.md` and `nl.md`) says new TED tenders are evaluated automatically every morning and expired tenders are not evaluated; the technical docs (`docs/ai/module-contracts.md` Opportunities section, `docs/ai/commands-runbook.md` if it documents `opportunities:evaluate`) are updated.

## Tasks

| ID | Specs | Route | Status | Commit |
|---|---|---|---|---|
| T1 | S1–S4 | worker — tests first, then code | done (L2–L3) | — |
| T2 | S5 | parent — docs | done (L4) | — |
| T3 | all | parent — tests, handoff row, commit, PR, merge (user OK) | commit and PR done (L5); merge pending user OK | — |

## Log

- **L1** (2026-12-08): costs measured in production after CLA-779: 199 extraction calls, 62,266 input + 183,056 output tokens, 0.476 USD (≈0.0024 USD per evaluation). A 100/day cap bounds the scheduled cost to ≈0.24 USD/day.
- **L4** (2026-12-08, parent, S5): this reverses part of a recorded contract. `docs/ai/module-contracts.md` said "`opportunities:evaluate` es el único disparador … manual, nunca programado" (CLA-727, T3); the user's approval of the proposal above makes it scheduled for TED only. Updated: `module-contracts.md` (Opportunities rules: TED scheduled at 07:30, expired tenders not evaluated, `expired` count), `commands-runbook.md` (`opportunities:evaluate`: output line, expiry rule, "Programado solo para TED" replacing "Manual, nunca programado"), and the user guide en + nl (§ evaluation: TED evaluated automatically at 07:30; other sources started by an administrator; expired tenders keep their place in the list and on the Belgian market page with no tier or fit score). If a test pins "never scheduled" for `evaluate`, it changes deliberately with this decision.
- **L2** (2026-12-08, T1 RED): new/changed tests run before the code: 12 failed, 21 passed in EvaluateOpportunitiesCommandTest (5 new S2–S4 tests + 5 existing exact-output tests now expecting `expired: 0`), ModuleInertnessTest schedule test (3 entries) and ClaesenBaseline ScheduleSnapshotTest (new line) — all failing for the intended reason (missing `expired:` field / missing schedule entry / expired tenders dispatched).
- **L3** (2026-12-08, T1 GREEN): command counts `expired` (latest notice with `submission_deadline_at` < start of today Europe/Brussels) before dispatch, so it consumes no limit, applies with `--force`, and takes precedence over "skipped" (an expired+already-evaluated tender counts as expired). Schedule entry `opportunities:evaluate --source=ted --limit=100 --only-pending` at 07:30, withoutOverlapping, in OpportunitiesServiceProvider; `schedule.txt` gains exactly one line (snapshot is sorted alphabetically, so it sits before `fetch-notices`). Also updated two pre-existing schedule-count assertions (ModuleInertnessTest, FetchOpportunityNoticesCommandTest) from 2 to 3 events. Results: `Modules/Opportunities/tests` 839 passed; ClaesenBaseline passed (77 tests, in a combined run that had one failure only in FetchOpportunityNoticesCommandTest, since fixed).
- **L5** (2026-12-08, parent): reviewed the diff. `docs:check-modules` OK; Documentation, Opportunities translations, the command tests and the schedule snapshot: 245 passed. With the worker's runs (Opportunities 839, baseline 78) this covers every surface touched; CI runs the full suite before merge.

# KNX-77 — Magazijn: integrate the CAFCA Bertels stock module into the backoffice

Delivered module: `C:\Users\cuban\Desktop\bertels-magazijn\bertels-magazijn\backoffice-module` (README + `Modules/Magazijn`).
Branch `feat/magazijn-module`. Filament screen is KNX-78 (out of scope here).

## Specs

- S1 — README "Instalar" 1-3: copy `Modules/Magazijn` into `Modules/`, following `Modules/Knx` (`Http`, `Services`, `routes` at module root); autoload of `Modules\` covers it; `composer require openspout/openspout:^4.32` and register the module like the others; `php artisan migrate` creates four new tables, all prefixed `magazijn_`, changing no existing table.
- S2 — README "Instalar" 4 + user decision: env `MAGAZIJN_CAFCA_CONNECTION`, `MAGAZIJN_CAFCA_DATABASE`, `MAGAZIJN_CAFCA_BARCODE_COLUMN` (default `call_id2`). User decision: connection default "sqlsrv_bertels (recomendado)" — the base Bertels already used by BertelsCafca, no cloning/override of the database.
- S3 — README "Instalar" 5: `php artisan magazijn:sync`; afterwards it runs on its own every hour, from 6:00 to 19:00.
- S4 — README "Instalar" 6 + user decision: role control on the module middleware ("Sin él, entra cualquier usuario con sesión"). User decision: "Org Bertels + acceso al panel bertels" = `auth:sanctum` + `organization:electro-bertels` + guard requiring access to the `bertels` panel.
- S5 — README "Qué lee de CAFCA": reads `stock`, `vendor`, `stock_location`, `location`; only executes `SELECT`; any other query on that connection is blocked.
- S6 — README "Tests": tests in `Modules/Magazijn/tests` use a simulated CAFCA in SQLite; they must run in this repo (`bin/wt-test`).
- S7 — User decision on docs: "Exención 'no-screens' por ahora (recomendado)"; plus repo docs rules (production inventory, handoff, CLAUDE.md module table, commands runbook).
- S8 — Out of scope (README "Pendiente"): Filament stock screen (KNX-78); running migrate/sync against real databases; `.env`; confirming the barcode column against real CAFCA (user runs the README SELECT).

## Tasks

- T1 — S1, S2, S3, S4, S5, S6: copy + register + adapt module (provider/routes/config/guard/tests), inline. Commit: e617419d (amended).
- T2 — S7: docs (exemption, inventory, handoff, CLAUDE.md, runbook), inline. Commit: e617419d (amended).
- T3 — full suite: dropped for now (L5, L6); required before push. Commit: n/a.

## Log

- L1 — User: "C:\Users\cuban\Desktop\bertels-magazijn\bertels-magazijn\backoffice-module lee el readme.md y sigue sus instrucciones"
- L2 — User decisions (2026-12-22): ticket "crealos tu pero pertenecen a bertels" → KNX-77 (In Progress) + KNX-78 (Filament screen, Backlog); connection "sqlsrv_bertels (recomendado)"; API "Org Bertels + acceso al panel bertels"; guide "Exención 'no-screens' por ahora (recomendado)".
- L3 — Explore findings: delivered tests use non-existent `App\Models\User` (repo: `Modules\Core\Models\User`); `Modules\Magazijn\Tests` not in root autoload-dev and dir is lowercase `tests/`; openspout v4.32.0 already in composer.lock as transitive dependency.
- L4 — Independent verifier (gentle-ai-verify) unavailable: "The 'gpt-6.1-sol' model is not supported when using Codex with a ChatGPT account". Inline review instead (count endpoint: validated fields only, user from session, foreign client_uuid → 409; access stack pinned by routes.txt snapshot).
- L5 — User: "no lances los verificaciones independiente". T3 = full suite only.
- L6 — User: "pero en esta etapa creo que no hace mucho sentido lansar una suit completa". Full suite stopped; it stays mandatory before push (project-protocol). Targeted checks instead: Magazijn tests, ClaesenBaseline (snapshots regenerated: additions only), OrganizationsSchemaTest, ModuleDocumentationCoverageTest + GateBeforeOrganizationEnforcementTest (23 passed), docs:check-modules OK.
- L7 — Checks before commit: Magazijn tests + ClaesenBaseline + OrganizationsSchemaTest 126 passed (589 assertions); ModuleDocumentationCoverageTest + GateBeforeOrganizationEnforcementTest 23 passed; docs:check-modules OK; pint clean. RED observed first: delivered tests 17 failed (App\Models\User missing).
- L8 — Commit e617419d, one slice of ~1844 lines: most of it is the module as delivered (imported verbatim, then adapted). Slice boundary = whole ticket (project rule: one commit per ticket); split only if review asks for it (import vs adaptation).

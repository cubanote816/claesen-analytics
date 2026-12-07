# Module documentation guard + Opportunities guide

Epic CLA-717. Tickets: CLA-795 (guard: every module has a guide or a recorded exemption; `main` requires CI), CLA-796 (Opportunities guide, inventory row, technical docs; blocked by CLA-795).
Found 2026-12-07: `Modules/Opportunities` (CLA-773) reached `main` with screens, no guide and no inventory row, and CI stayed green.

## Specs

- S1 — User 2026-12-07: "verifica que no vuelva a pasar. antes de CI asegurarno que tenga documentacion tanto los actuales modulos como los futuros". Every directory under `Modules/`, current or future, has a user guide (`docs/user-guide/{en,nl}.md`) or a recorded exemption; otherwise the check fails in CI.
- S2 — Every exemption has a reason and is one of: debt with a guide ticket (`CLA-<n>`); covered by another module's guide (that guide lists the module's Filament folder in its `filament:` front matter); no screens (the module has no Filament classes). Exemptions that no longer apply (the module has a guide, the module does not exist, a "no screens" module gained screens) fail too.
- S3 — Every module directory has a row in the Modules table of `docs/ai/production-inventory.md`.
- S4 — User answers 2026-12-07: order "Primero el control, luego la guía (Recomendado)"; local check "Solo CI + comando local rápido (Recomendado)": the check runs in the PHPUnit job and as a fast local command, no git hook.
- S5 — User answer 2026-12-07: "Sí, exigir los dos checks (Recomendado)": `main` requires `PHPUnit (PHP 8.4)` and `Static checks` before merging.
- S6 — User answer 2026-12-07: Opportunities status "Live: lo usan usuarios reales". CLA-796: guide en + nl with a section for every Filament action, documentation page + page test, inventory row (Live), technical notes, guide chunks re-indexed, Dutch text reviewed by management; its exemption removed.

## Tasks

| ID | Specs | Ticket | Route | Status | Commit |
|---|---|---|---|---|---|
| T1 | S5 | CLA-795 | Branch protection on `main` (gh api) | done | see L2 |
| T2 | S1, S2, S3, S4 | CLA-795 | `ModuleDocumentationCoverage` checker + `docs:check-modules` + test, exemptions file, inventory rows, docs/rule/skill; branch `feat/cla-795-module-docs-guard` | done | see L4 |
| T3 | S6 | CLA-796 | Opportunities guide (en + nl), page, inventory, technical notes, re-index | pending | |

## Log

- L1 — 2026-12-07 user: "si crealo y ademas verifica que no vuelva a pasar. antes de CI asegurarno que tenga documentacion tanto los actuales modulos como los futuros". Tickets CLA-795 and CLA-796 created under CLA-717 (CLA-795 blocks CLA-796). Cause: `ModuleGuideCoverageTest` builds its data provider from `glob('Modules/*/docs/user-guide')`, so it checks only modules that already have a guide; no test reads the inventory. Also found: `main` had no branch protection (merges possible with red CI).
- L2 — T1, 2026-12-07: `PUT branches/main/protection`: required checks `PHPUnit (PHP 8.4)` and `Static checks` (app github-actions, not strict), `enforce_admins: true`, force pushes and deletion off, no review requirement. Read back from the API: same values. Since 2026-11-20 every first-parent commit on `main` is a PR merge, so no direct-push flow is affected.
- L3 — T2 RED, 2026-12-07: `tests/Feature/Documentation/ModuleDocumentationCoverageTest.php` written first (rules on temp fixture trees + the real repository + `docs:check-modules`). Run: every test failed with `Class "App\Support\Documentation\ModuleDocumentationCoverage" not found` (first attempt ran nothing: the Sail stack had exited; containers restarted).
- L4 — T2 GREEN, 2026-12-07 (worker for the code, parent for the docs): `ModuleDocumentationCoverage::problems($root)` (parses the `filament:` front matter itself because `ModuleGuide` is bound to `base_path()`), `docs:check-modules {--root=}`, `docs/ai/module-guide-exemptions.json` (Analytics and Knx no-screens — Knx has no `Filament` folder; Cafca covered by Employee; Prospects debt CLA-725; Opportunities debt CLA-796), Opportunities row in the inventory (Live). Focused test 12/12; `tests/Feature/Documentation` 207/207 (27924 assertions); Pint clean on the new files; `php artisan docs:check-modules` → `All 14 modules have a user guide or a recorded exemption.` Inventory match = normalized names equal or the row starts with the module name; known limit: a future module whose name is a prefix of another row's name (e.g. `Guides` vs `Guides & procedures`) would match that row. Docs: `docs/ai/module-documentation.md` ("Every module has a guide"), rule 10 and the feature-documentation skill. Commit c69581c1.
- L5 — Independent verification (Risk: item 5) could not run: its isolation helper rejects linked worktrees (`setup-failed`, 0 probes); not retried. Its static review found three gaps, fixed test-first by the parent: (1) inventory prefix match (`Mail` would borrow the `Mailing` row) → exact match on the first cell with parenthesized and backticked text removed and `/` as alias separator (`Intelligence / BI`); (2) `glob('Modules/*')` skipped dot-prefixed directories → `scandir`; (3) a JSON list `[]` was accepted as the exemptions object → only a JSON object is accepted. RED: those 3 tests failed; the extra "one language only is not a guide" case passed at once (preserve). First GREEN run: 6 failed because the test helper wrote an empty exemption set as `[]` (`json_encode([])`), which is now rejected; the helper writes `(object)` so an empty set is `{}` (fixture fix, no assertion changed). S5 checked by the parent with the API: required checks `PHPUnit (PHP 8.4)` and `Static checks` (app 15368) match the job names on `main` 3e2512dc exactly; PRs #148 and #149 (another session) merged under the protection, so it does not block merges.

# Safety: correct the date of an inspection

- **Ticket:** CLA-826. **Branch:** `feat/safety-improvements` (worktree `.worktrees/safety-improvements`).
- **Status:** in progress.

## Specs

- **S1** Action: a Filament action to correct an inspection's date (`completed_at`), "Camino 2: corregir la fecha en Filament" — "Acción de admin «Corregir fecha» con auditoría (quién y valor original) y regeneración del PDF".
- **S2** Validation (user, verbatim): "Validación: la fecha no puede ser futura ni posterior a created_at. Una inspección no puede haberse hecho después de enviarse, así que created_at funciona como tope natural. Ahora hamoslo que puedes con tres meses retroactivos". Approved plan: the 3 months count back from `created_at`.
- **S3** Reason: a mandatory reason (max 500 characters).
- **S4** Only `completed_at` changes; `created_at` stays untouched (adoption metrics and audit).
- **S5** Audit with `spatie/laravel-activitylog`: who, old value, new value, reason.
- **S6** Regenerate the PDF after the correction (`GenerateSafetyPdfJob`); the report email is not re-sent when `report_emailed_at` is set (existing guard). The old PDF file stays on disk.
- **S7** Who: only `super_admin`, and never on archived inspections.
- **S8** Texts (approved plan):
  - Action: EN "Correct date" / NL "Datum corrigeren".
  - Later than submission: EN "The date cannot be later than when the inspection was submitted (:submitted)." / NL "De datum mag niet later zijn dan het moment waarop de inspectie werd ingediend (:submitted)."
  - Too old: EN "The date cannot be more than 3 months before submission (:earliest)." / NL "De datum mag niet meer dan 3 maanden vóór de indiening liggen (:earliest)."
  - Success: EN "Date corrected. The PDF is being regenerated." / NL "Datum gecorrigeerd. De PDF wordt opnieuw aangemaakt."
- **S9** No change to the `/v1/safety/*` contract, no migration.
- **S11** (CLA-827, user) "http://localhost:5173/safety/files/inspections/1/pdf en el pdf no aparece el nombre del proyecto solo el id". Decision (user): "PDF + cuerpo del mail": the PDF row "Project:" and the email body show "<name> (<code>)" (the email title shows the name with the code underneath); only the code when the project is not in the mirror; the email subject keeps the code. Inside CLA-827.
- **S10** (CLA-827, user L2) "ok, ademas debemos cambiar Project Id por Project name." Decisions (user): header "Project" with the project name on top and the CAFCA code (e.g. `P20260044`) in grey underneath; searchable by name or code; the name is `MirrorProject::display_name` (same as the app's compliance), falling back to the code when the project is not in the mirror; changes in the table and in the inspection view (infolist). No API, PDF or mail change; no migration. Own commit.

## Tasks

| ID | Specs | Route | Status | Commit |
|---|---|---|---|---|
| T1 | S1-S9 | Service + policy + Filament action + lang (en/nl/fr/de) + tests + user guide en/nl | done (17/17; Safety filter 178 passed/1 skipped; Documentation+LangFileParity 301 passed; docs:check-modules OK) | f08f7d95 |
| T2 | S6 | Docs: context-map, known-risks, handoff | done | 3fdc45d3 |
| T3 | all | Independent verification (risk items 1, 2) + full suite | verification deferred by user (L7); full suite after push (L10) | |
| T5 | S11 | CLA-827: project name in the PDF row and the email body; subject keeps the code; tests + guide #pdf-report | done (RED 3/5 failed, 2 regression/fallback passed; GREEN in Safety filter 191 passed/1 skipped; Documentation+LangFileParity 301 passed; docs:check-modules OK) | see git log CLA-827 PDF |
| T4 | S10 | CLA-827: `Inspection::project()` BelongsTo MirrorProject, "Project" column + infolist entry, lang en/nl/fr/de, tests, user guide | done (8/8 + CLA-826 file: 25 passed; inline: subagents unavailable) | e2a7c5ba |

## Log

- **L1** (user): "una pregunta necesito cambiar algunos id de la inspecciones en la bd como lo haria" → "no escibas nada ni modifiques nada solo estamos haciendo una lluvia de idea [screenshot: three Site Inspections dated 14-12-2026] estas son las inspecciones no se claro lo que debo de hacer pero quezas no sea el id lo que deba modificar sino la fechas" → chose "Camino 2: corregir la fecha en Filament" → S2 verbatim → "crealo" (CLA-826 created) → "go" on the plan with the recommended decisions: 3 months from `created_at`, `super_admin` only, keep the old PDF, accept the 365-day audit retention and record it in known-risks.
- **L2** (user, during T1): "ok, ademas debemos cambiar Project Id por Project name." [screenshot: inspections table, column "Project ID" shows P20260044, P20260016, P20260037]. Pending: plan, ticket decision and GO before any edit.
- **L3** First RED run failed on setup (`There is no role named project_manager`, the inspection owner's factory needs it); fixed the test setup, RED rerun.
- **L4** RED: 16 failed (action `correct_date` not found, service missing), regression test passed. GREEN 1: 12/17; two causes: Filament's `assertHasFormErrors` reads `rule:params`, so messages with `:` are asserted on the error bag instead; `Gate::before` (`AppServiceProvider.php:73`) lets `super_admin` past `InspectionPolicy::correctDate`, so the action checks `trashed()` itself (visible + action). GREEN 2: 17/17 (153 assertions).
- **L5** (user): "necesito tener estos cambios en produccion cuanto antes." Decisions: CLA-826 and CLA-827 ship together in one PR; after the full suite and the independent verification, push `feat/safety-improvements` and open the PR to main (merge and deploy stay with the user).
- **L6** Slice boundary: T1 commit f08f7d95 is 525 lines (behavior + 17 tests + lang + guide kept together); docs in 3fdc45d3. The independent verifier failed to start: "Your authentication token has expired" (user asked to refresh). CLA-828 created for parallel tests (separate PR).
- **L7** (user): "salta la verificacion independiente o la lanses ahora" → relaunched, then (user): "ejecutaremos la verificacion independiente en otro momento" → cancelled. Independent verification of CLA-826 is pending and must be stated in the PR and the final report.
- **L10** (user): "es necesario correr la suite completa necesito estos cambios en produccion cuanto antes. es seguro subirlos a produccion y luego correr la suit?" Decision: targeted checks (Safety filter, Documentation, LangFileParity, docs:check-modules, Pint), then push + PR; the full suite runs after the push, before the user merges. This waives project-protocol's full suite before push, by user decision. First S11 RED hit a half-migrated test DB left by the stopped suite (`ai_alert_deliveries already exists`) and a missing `super_admin` role: test DB dropped (`bin/wt-test --drop-db`), setup fixed.
- **L9** Full suite (job-14) stopped after 16 min to free the shared test DB for S11; it has to run again after S11.
- **L8** CLA-827 RED: 6 failed (label, name, client fallback, name search, name sort, view), 2 passed (code fallback, code search: current behavior).

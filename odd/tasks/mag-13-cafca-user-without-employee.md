# MAG-13 — Bertels users: create a CAFCASYSTEM user that has no employee record

Backend only (claesen-analytics, branch `feat/mag-13-cafca-user-without-employee` from `main` 09ac9a65). Linear MAG-13.

## Specs

- S1 — Origin (2026-12-24): Hilde Maes is an active CAFCASYSTEM user (login HM, hilde.maes@electrobertels.be) without an employee record in CAFCA Bertels; `/bertels/users` could not create her (internal type requires an employee from the mirror; external type refuses @electrobertels.be), so she was created by hand with tinker (id 13, roles seller + warehouse_worker, cafca_login HM, Bertels organization, no password → Microsoft). Ticket text: "En el alta interna, permitir elegir solo el usuario de CAFCA (sin empleado): nombre y email salen de CAFCASYSTEM; mismas reglas de dominio (Microsoft), roles y re-chequeo del login en servidor. Tests + guía en/nl." User GO: "continua" (2026-12-26).
- S2 — Create form, internal type: the employee becomes OPTIONAL; at least one of employee / CAFCA user is required (validation message on the employee field). With an employee, everything stays exactly as today (KNX-84/86 rules, name from the employee, email prefill rules, CAFCA user preselect). Without an employee, choosing a CAFCA user fills the name from CAFCASYSTEM `name` and the Email from CAFCASYSTEM `email` (editable); `bertels_employee_id` stays null.
- S3 — Server side (mutateFormDataBeforeCreate): same guarantees as today — the CAFCA user must be available (active, unique usable login, not linked to another user), email valid and unique, roles required and not forbidden, Bertels organization, no password; corporate domain → Microsoft (no activation mail), other domain → local account + activation mail. Name: employee name, else CAFCASYSTEM name, else refuse. Forged fields still dropped.
- S4 — Edit form: unchanged (a user without employee can already be edited; verify the CAFCA user select still works for such a user).
- S5 — Tests: create with CAFCA user only (corporate email → Microsoft, no mail; non-corporate → activation mail), neither employee nor CAFCA user → refused, unavailable/linked/inactive CAFCA user → refused, with employee unchanged (existing tests green), edit of a user without employee. Docs: BertelsUsers guide en+nl (internal user without employee record).

## Tasks

- T1 — S2–S5. Route: worker (parent context backstop). Commit: pending.

## Log

- L1 — Ticket created 2026-12-24 after Hilde Maes was created by tinker; user GO "continua" 2026-12-26.

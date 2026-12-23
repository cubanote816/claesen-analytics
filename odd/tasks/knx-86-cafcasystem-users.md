# KNX-86 — Bertels: cross CAFCA employees with CAFCASYSTEM users (corporate e-mail + login that signs)

Branch `feat/knx-86-cafcasystem-users` from `main` (8db78ae3, after #218). Risk: item 2 (identity used to sign writes in the ERP; account data) — own PR.

## Specs

- S1 — User, verbatim: "debemos curazar la tabla de employee con la de user de la bd cafcaSYSTEM ya que en esta si existen los user con correo corporativo ademas tiene los campo login que muestra las siglas o codigo que debemos usar cuando escribimos en la bd de sql srv deberiamso mostrar los correo que le pertenecen a un mismo empleado tanto de una bd como de la otra"
- S2 — Evidence (read-only, L1): no link column (`employee.internalcode` and `employee.login` empty for all 55; `CAFCASYSTEM.CAFCA.[user]` has no employee id). Name-word matching: of 7 active users with an @electrobertels.be e-mail, only 1 matches an active employee unambiguously (others: inactive employee, a duplicate active+inactive pair, or no employee). 11 active CAFCASYSTEM users in total; `login` is nvarchar(15) (2–3 letters for the corporate ones, e.g. "HG").
- S3 — User decision "Manual con sugerencia (recomendado)": on the Bertels user create AND edit form, after choosing the CAFCA employee, the admin chooses the CAFCASYSTEM user ("CAFCA-gebruiker": name · login · e-mail) from the active ones not linked to another of our users; it is preselected when the employee name matches exactly one active CAFCASYSTEM user by name words (order/case/accents-insensitive); can be left empty. The form shows BOTH e-mails of the person (CAFCA employee e-mail and CAFCASYSTEM e-mail); the Email field is prefilled with the CAFCASYSTEM (corporate) e-mail when a user is linked, else with the employee e-mail (KNX-84 S8 rules unchanged: corporate → Microsoft, other → local + activation). The Bertels users list shows the linked CAFCA login.
- S4 — User decision "El login vinculado en el usuario (recomendado)": new nullable unique `users.cafca_login` (≤15); KNX-85 `CafcaSignature` signs with the linked `cafca_login` (the linked CAFCASYSTEM user must still be active in the mirror); no linked login → cannot send (existing "no signature" outcome). The e-mail lookup is no longer used to sign.
- S5 — User decision "Espejo en el sync diario (recomendado)": `bertels:sync-cafca-mirror` also mirrors `CAFCASYSTEM.CAFCA.[user]` into a new table (e.g. `bertels_mirror_cafca_users`: id, name, login, email, fl_active, synced_at), selecting ONLY those columns (never `password` or any other); read-only on CAFCA; `--dry-run` reports the count; users gone from CAFCASYSTEM are marked inactive, never deleted. ADR D12 note updated (CAFCASYSTEM read: name/login/email/fl_active for the mirror).
- S6 — Tests + guide (BertelsUsers en/nl) + runbook (sync now also mirrors CAFCA users).

## Tasks

- T1 — S2–S6. Route: worker. Commit: MAG-10 commit (see git log). Evidence: RED (mirror 4 failed, signature 5 failed, link form 10 failed) → GREEN 477 passed (2620 assertions); parent fixed the stale Magazijn guide sentence (login now from the link, not the e-mail).

## Log

- L1 — Read-only probes (2026-12-23): link columns empty; exact name/email/code matches 0; word matching: user#2→emp#123 (inactive), #6→#118 (active), #8→#159 (inactive), #11→#200 (active) + #140 (inactive), #5/#7/#10 (corporate) → no employee; #1/#3/#4/#12 not corporate, no employee.
- L2 — User decisions S3–S5 (2026-12-23).
- L3 — Production: `bertels:sync-cafca-mirror --dry-run` → projects 282, relations 7273, employees 55.
- L4 — Ticket moved: KNX-86 → MAG-10 (Linear team MAG). Worker extras kept: a login shared by two active CAFCASYSTEM users is never offered nor signs (`ambiguous`); 0 rows read → nothing deactivated; the sync's SELECT is `select id, name, login, email, fl_active from CAFCASYSTEM.CAFCA.[user] order by id`.

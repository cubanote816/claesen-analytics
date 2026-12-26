# MAG-12 — Magazijn app: guest mode ("I am a guest of X") writing to CAFCA under the chosen CAFCA user

Priority: urgent (user: "prioridad maxima"). Backend (claesen-analytics, branch `feat/mag-12-guest-mode` from `main` 95672eec) + app (`electro-bertels-magazijn`). Risk: item 2 (authentication/identity) and item 1 (writes to CAFCA) — accepted by the user (S2).

## Specs

- S1 — User, verbatim: "surge un requeriminto con prioridad maxima: en la pantalla de inicio de seccion agregar un boton con nombre invitado y que deje pasar a la app una ves dentro debe mostrarse una pantalla con los usuarios de cafca y que le permita decir yo soy invitado de X y todo el trabajo que haga se guarda directamente a cafca a nombre de ese user"
- S2 — Decisions (verbatim answers): identity "Sin nada, como lo pedí" (no PIN, no code); CAFCA "Al instante, ya mismo" (no prior MAG-9 pilot); where "Solo red del almacén (recomendado)"; what "Contar (va a CAFCA), Ubicación, Reportar productos nuevos". Risk accepted: anyone on the warehouse network can write stock to CAFCA under any CAFCA user's login without proving who they are.
- S3 — Availability (L2): the app only runs on Electro Bertels' private network, so guests are on that network by construction; NO IP allowlist. Guest mode works only while `MAGAZIJN_GUEST_ENABLED=true` (kill switch, default false); checked on every guest request; off → the guest session ends, 403 `{"error":"guest_disabled"}`. X is always a CAFCA (CAFCASYSTEM) user.
- S4 — API (backend), public part (session + XSRF, no login, own throttles):
  - `GET /api/v1/magazijn/guest` → 200 `{available: bool}`.
  - `GET /api/v1/magazijn/guest/users` → 200 `{data:[{id, name, login}]}` active CAFCASYSTEM mirror users with a usable unique login, sorted by name; no e-mails; 403 `guest_disabled` when not available.
  - `POST /api/v1/magazijn/guest/login` `{cafca_user_id}` → 200 `/me` payload; logs the session in as the technical guest account (role warehouse_worker, never panel access) and remembers the chosen CAFCA user; 422 unknown/inactive/ambiguous user; 403 `guest_disabled` when not available; throttle 10/min.
  - `POST /api/v1/magazijn/guest/logout` → 204.
  - `/me` gains `guest: null | {cafca_user: {id, name, login}}`.
- S5 — Signature: for a guest session, MAG-9 signs with the chosen CAFCA user's login (re-checked active and unique in the mirror on every write); normal users unchanged (linked `cafca_login`).
- S6 — "todo el trabajo que haga se guarda directamente a cafca": a guest count (`POST products/{id}/counts`) is recorded AND immediately sent to CAFCA with the existing MAG-9 write-back (same allowlist, switch, audit); the response adds `cafca: {status, reason?}`. When the switch is off or the write is refused, the count stays saved and the reason is returned. Location changes and new-product reports (MAG-11) stay in our system only (CAFCA does not receive them).
- S7 — Audit: every guest action stores the chosen CAFCA user (id + login), IP and user agent next to the record (counts, location changes, CAFCA write audit, candidates when MAG-11 lands); panel shows "Gast van X" where it shows who did it.
- S8 — App: login screen button "Gast" (nl; en "Guest") shown only when `GET guest` says available; next screen lists the CAFCA users (search by name or login) → "Ik ben gast van X" → enters the app; a permanent banner "Gast van X (LOGIN)" with "Afmelden"; after a count the app shows whether it went to CAFCA or why not.
- S9 — Docs: guide en + nl (guest mode, warning about responsibility), runbook + production-readiness (env vars, how to find the warehouse IP, how to switch off), OpenAPI, app docs.

## Tasks

- T1 — Backend S3–S7, S9 (backend docs). Route: worker. Commit: MAG-12 backend commit (see git log). Evidence: RED GuestModeTest 25 failed/3 passed → 28 passed; final 445 passed (2405 assertions); route snapshots +4.
- T2 — App S8 (+ app docs). Route: parent (API layer, mock, helpers; RED → 6 passed) + worker (screens). App commit b9454e1 on electro-bertels-magazijn `feat/mag-12-guest-mode`; typecheck, lint, 50 tests, build OK; not run in a browser.

## Log

- L1 — Request + decisions (2026-12-23), S1–S2. MAG-11 backend parked on `feat/mag-11-new-product-candidates` (df32a9ad, not pushed; `stock.supp_ref` unverified, CAFCA unreachable from dev at the moment).
- L2 — User adjustment, verbatim: "1. la ip: la app solo funciona en nuestra red privada por lo que los invitados deben estar conectados desde nuestra red privada. solo aclaracion X es igual un s\usuario de cafca" → IP allowlist dropped (S3), kill switch kept; plan otherwise approved.
- L3 — Contract notes: public guest routes need the Sanctum stateful session (419 `session_required` without it; the app fetches /sanctum/csrf-cookie and retries a 419 once); guest count `cafca` also carries `message`; guest account `gast@magazijn.invalid` (warehouse_worker, created on first guest login); `mayWriteCafca` for the guest = guest mode on.

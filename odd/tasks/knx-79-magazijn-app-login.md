# KNX-79 — Magazijn app login (Microsoft + Sanctum cookie) for Electro Bertels users

Frontend: `~/electro-bertels-magazijn` (Vite dev port 5176, proxies `/api` and `/sanctum` to the backend). Backend module: KNX-77 (`odd/tasks/knx-77-magazijn.md`).
Branch `feat/magazijn-module`. Risk: item 2 (authentication / access boundary) — own commit.

## Specs

- S1 — User, verbatim: "se mantiene cookie de Sanctum + login de Microsoft, no Bearer. La app usa GET /api/v1/auth/microsoft/redirect?custom_redirect_url=&app_source=Electro-Bertels-Magazijn, GET /api/v1/me, GET /sanctum/csrf-cookie y X-XSRF-TOKEN en los POST. En producción va en un subdominio del mismo dominio que el backoffice, con /api y /sanctum detrás de un proxy inverso."
- S2 — User, verbatim: "Agregar localhost:5176 a SANCTUM_STATEFUL_DOMAINS y aceptarlo como custom_redirect_url." → `localhost:5176` in the built-in local list of `config/sanctum.php` (config file, not the env file); `http://localhost:5176/` plus `env('MAGAZIJN_APP_URL')` (production origin) in `core.frontend_redirect_urls` (`Modules/Core/config/config.php`).
- S3 — The Microsoft callback today rejects any non-Claesen user (`ClaesenAppAccess::denies`) before the session is created. Agreed rule: a non-Claesen user is let in **only** when the validated redirect origin is the Magazijn app (`http://localhost:5176` or `MAGAZIJN_APP_URL`) **and** `User::canAccessPanel(bertels)`; every other origin keeps today's behaviour unchanged. `app_source` is client-supplied and must not decide access.
- S4 — User: "Confirmar el nombre real de la ruta de logout. El frontend usa POST /api/v1/auth/logout." → confirmed: `POST api/v1/auth/logout` exists (Core `AuthController@logout`, `api,auth:sanctum`, session invalidate). No backend change.
- S5 — `/me`: user decision "Nuevo GET /api/v1/magazijn/me (recomendado)" — implemented in KNX-77 T4; `GET /api/v1/me` (Safety) is not touched.
- S6 — Out of scope: CORS (same origin via Vite proxy and production reverse proxy); cookie sharing outside `claesen-verlichting.be`; env files.

## Tasks

- T1 — S2, S3: redirect allowlist, Sanctum stateful, callback gate + tests. Route: worker (parallel with KNX-77 T4). Commit: KNX-79 commit (see git log). Evidence: RED 12 failed/1 passed; GREEN 63 passed (349 assertions) across MicrosoftAuthMagazijnApp, Redirect, RoleGate, PanelSignIn, SessionMfaExemption, ResolveSessionCookieDomain; parent reviewed the gate diff.
- T2 — S4: logout confirmed, documented in the frontend contract. Commit: with KNX-77 T5 (frontend repo).

## Log

- L1 — User (see knx-77 L11): "Decisión de auth (cambia tu recomendación): se mantiene cookie de Sanctum + login de Microsoft, no Bearer. [...] Pendientes: [...] 2. Confirmar el nombre real de la ruta de logout. El frontend usa POST /api/v1/auth/logout. 3. Agregar localhost:5176 a SANCTUM_STATEFUL_DOMAINS y aceptarlo como custom_redirect_url."
- L2 — User decision: "Ticket nuevo KNX-79 para el login de la app". Explore evidence: callback gate `ClaesenAppAccess` (Modules/Core/Support/ClaesenAppAccess.php) in `MicrosoftAuthController::callback`; allowlist resolved by `FrontendRedirectService::resolve()`; `ResolveSessionCookieDomain` shares the cookie only under `claesen-verlichting.be`.
- L3 — KNX-80 (Linear, Backlog→work): user production origin "https://magazijn-bertels.neluvora.com/" and decision "Mantener neluvora.com con ticket nuevo". Explore + local check: when the app starts the login on its own origin, `MicrosoftAuthController::redirect` already sets `oauth_redirect_uri` = <validated app origin>/api/v1/auth/microsoft/callback (local: `redirect_uri=http://localhost:5176/api/v1/auth/microsoft/callback`, session cookie without Domain). So no backend code change: Azure redirect URI registration, MAGAZIJN_APP_URL + SANCTUM_STATEFUL_DOMAINS, proxy requirements documented in production-readiness (stale "must be under claesen-verlichting.be" removed). Pending: regression test pinning the app-origin callback and host-only cookie for a neluvora origin (after the full suite, shared test DB).

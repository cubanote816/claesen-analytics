# KNX-83 — Magazijn: location assigned from the app for articles without a CAFCA position

Backend in `claesen-analytics` (branch to create from `main` after KNX-82 lands, `feat/knx-83-magazijn-app-location`) + frontend `~/electro-bertels-magazijn`.
Risk: item 1 (the CAFCA sync now writes/clears app-owned data) — covered by tests; own PR.

## Specs

- S1 — User, verbatim: "tenemos articulos que no tienen una ubicacion en cafca esos que no tienen una ubicacion fija deberiamos poder darle una ubicacion dentro del almacen si el almaceno asi lo decise pero debemos marcarlo como que es hecho desde nuestra app. de esta forma luego desde la oficina mirando nuestra app podria facilmente actualizar la ubicacion en cafca. luego podria lanzar la sync desde nuestra app y si se detecta que tiene asignado una ubicacion desde cafca se sobrescribe la nuestra ya que cafca manda sino se mantien la nuestra. tambien deberiamos resaltar la ubicacion que se asigna desde nuestra ap por ejemplo con otro colo de fondo"
- S2 — Eligible articles, user decision "Todos los que no tienen posición en CAFCA (802)": active products whose CAFCA data has no position (today 12 with no CAFCA location at all + 790 with a CAFCA magazijn but no position; the mirror currently stores the warehouse name in `location` when the position is empty — see `CafcaProduct::fromRow`). A product with a CAFCA position cannot get an app location (422).
- S3 — Content, user decision "Magazijn (lista de CAFCA) + posición (texto)": a magazijn chosen from the CAFCA warehouses (the 19 `location.location` names known to the mirror) + a free-text position (trimmed, required, max length consistent with `magazijn_products.location`).
- S4 — Who, user decision "Cualquiera con acceso a Magazijn": same rule as counting (`MagazijnAccess`), from the app (API) and from the bertels panel.
- S5 — Corrections, user decision "Sí, cambiar y quitar, con historial": set, change and remove are allowed; every change is stored in a history (product, user, action set|change|remove|cafca_override, before/after magazijn + position, timestamp), visible on the panel detail page.
- S6 — Marking/highlight: the API exposes where the shown location comes from (`location_source`: `cafca` | `app` | null) and the app location details (magazijn, position, by, at). The app shows an app location with a different background colour (amber); the panel shows a coloured badge and a filter "Locatie uit de app"; the Excel export highlights app-assigned Magazijn/Positie cells (light amber fill) with a legend line. Search (`products?search=`) also finds the app position.
- S7 — Sync rule ("CAFCA manda"): on `magazijn:sync` (scheduled or "Sync now"), if CAFCA now has a position for a product with an app location, the CAFCA location wins: the app location is cleared and a `cafca_override` history entry is written (no user). Otherwise the app location is kept untouched by the sync. The office workflow: filter "Locatie uit de app" in the panel → enter the location in CAFCA → "Sync now".
- S8 — Frontend (`~/electro-bertels-magazijn`): on the product screen of an eligible article, actions "Locatie toewijzen" / "Locatie wijzigen" / "Locatie verwijderen" (magazijn select + position input); the list/product badge uses the amber background for `location_source = app`; types, API client, mock mode and contract doc (`docs/BACKEND-API-MAGAZIJN.md`) updated; tests.
- S9 — Docs: OpenAPI (`docs/api/magazijn-v1-openapi.yaml`) + contract test, module README, user guide en + nl (new actions with anchors), handoff.

## Tasks

- T1 — S2–S7, S9: backend (migration, API endpoints PUT/DELETE `products/{product}/location` + `GET warehouses`, ProductResource fields, sync rule, panel badge/filter/action/history, Excel highlight, docs, tests, snapshots). Route: worker (stacked on KNX-82). Commit: KNX-83 T1 commit (see git log). Evidence: RED 44 failed/5 passed → GREEN 320 passed (1548 assertions); docs:check-modules OK; snapshot only adds the 3 routes.
- T2 — S8: frontend. Route: after T1 (contract fixed). Commit: pending.

## Log

- L1 — User request S1 (2026-12-23) with a screenshot of the app list ("4", "–", "28" position badges; "Geen barcode").
- L2 — Mirror figures (local, real CAFCA sync): 5280 active; 12 with no location; 790 with location = warehouse (no position); 4478 with a position; 19 warehouses.
- L3 — User decisions: "Todos los que no tienen posición en CAFCA (802)"; "Magazijn (lista de CAFCA) + posición (texto)"; "Cualquiera con acceso a Magazijn"; "Sí, cambiar y quitar, con historial".
- L4 — Sequencing: KNX-82 worker is running in the same worktree/test DB; KNX-83 starts after KNX-82 is committed.
- L5 — User (2026-12-23): "esta noche si puedes hacer el merge a main" → merge authorized once CI is green (merge = production deploy via deploy.yml).
- L6 — T1 contract for T2: GET /warehouses → {warehouses:[…]}; PUT /products/{id}/location {warehouse, position} → 200 Product | 422 errors on product/warehouse/position; DELETE /products/{id}/location → 200 Product; Product adds location_source ('cafca'|'app'|null) and app_location {warehouse, position, by, at}|null; `warehouse`/`location` are the shown values. Offer assign/change when location_source !== 'cafca', remove when 'app'. Throttle magazijn-location 60/min on PUT/DELETE.

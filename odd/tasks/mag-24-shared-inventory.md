# MAG-24 — Magazijn: several people counting without stepping on each other (already-counted warning, zones, progress, my counts)

Backend (claesen-analytics, branch `feat/mag-24-shared-inventory` from `main`) + app (`electro-bertels-magazijn`, branch `feat/mag-24-shared-inventory`). Linear MAG-24. Builds on MAG-23 (`last_counted`, `counted_since`).

## Specs

- S1 — User, verbatim: "el inventario lo haran varas personas en momentos diferentes. como podemos hacer para que no se pisen los trabajo o sea que no cuenten los productos que ya otro conto." / "podemos usar las zonas que existen en cafca pero en el almancen tambien hay zonas que no estan registradas en cafca" / GO: "go" on: already-counted warning; CAFCA zones + own zones; "Ik tel: <zona>" with a soft claim that expires after 30 minutes of inactivity; progress per zone; "Mijn tellingen".
- S2 — Zones. A zone is identified by its NAME. CAFCA zones = the distinct warehouses of the mirror (the same list `GET warehouses` returns today). Own zones = rows of a new table managed by the office in the panel (name unique, case-insensitive, and never equal to a CAFCA warehouse name; active flag; sort). A product belongs to the zone equal to its SHOWN warehouse (CAFCA, or the app location's warehouse — MAG-7). `GET warehouses` (used by "Locatie toewijzen") also returns the active own zones, and the app-location validation accepts them. Nothing is written to CAFCA.
- S3 — Claims (soft): one active claim per zone; holder = the user, or for a guest session the chosen CAFCA user (guest attribution, so two guests are different holders); a claim expires `magazijn.zones.claim_minutes` (default 30) minutes after its last activity; every count saved by the holder on a product of that zone refreshes it. Taking a zone held by someone else is refused with 409 unless `force: true` (the app asks first).
- S4 — API (same middleware/access/guest rules as the other Magazijn routes):
  - `GET /magazijn/zones?counted_since=` → `{data:[{name, type:'cafca'|'own', total, counted, claim:{by, since, mine:bool}|null, last_counted:{at, by}|null}]}` sorted by name; `counted` uses the combined last count of MAG-23 and `counted_since`.
  - `POST /magazijn/zones/{name}/claim` `{force?: bool}` → 200 `{claim:{by, since, mine:true}}`; 409 `{error:'zone_claimed', claim:{by, since}}`; 404 unknown zone. `DELETE /magazijn/zones/{name}/claim` → 204 (only the holder; 403 otherwise).
  - `GET /magazijn/products?zone=<name>` filters by zone (with the existing filters and `counted_since`).
  - `GET /magazijn/my-counts?date=YYYY-MM-DD` (default today, Europe/Brussels) → `{data:[{product:{id,reference,name,unit}, quantity, counted_at}]}` newest first: the counts of the current user (for a guest: of the chosen CAFCA user).
  - Update OpenAPI; route snapshots on purpose.
- S5 — Panel: Warehouse > "Zones" — own zones CRUD (name, description, active) and a progress table of ALL zones (type, total, counted since a date filter, claim holder/since, last counted) with the B1 table pattern (sortable, empties last). Access = MagazijnAccess.
- S6 — App: (a) Voorraad gets "Ik tel: <zona>": a zone picker (name, type, "X van Y geteld", "bezet door … sinds HH:MM"); picking claims (409 → "Bezet door … sinds …" with "Toch overnemen" = force); the list then shows only that zone (with the pending filter by default) and a "Zone loslaten" button; the choice is kept on the device. (b) Product screen: when `last_counted` is on/after the "Geteld sinds" date (or today when no date is set) and was not made by me, a non-blocking card "Al geteld door <by>, <when>: <qty>" with "Volgende" (back to the list/scan) and "Opnieuw tellen" (dismiss). (c) Account tab: "Mijn tellingen vandaag" list from `my-counts`.
- S7 — Docs: guide en+nl (zones, claims, warning, my counts), runbook (claim_minutes), OpenAPI, app docs.

## Tasks

- T1 — Backend S2–S5, S7. Route: worker. Commit: MAG-24 backend commit (see git log). Evidence: ZonesApiTest RED 29 → 29 passed; `mine` RED 9 → LastCountedTest 14 passed; ZonesPanelTest 19 passed; closing set 766 passed; route snapshots +5.
- T2 — App S6 (+ app docs). Route: worker (parallel; contract S4). Commit: app 839081d (+ uses last_counted.mine) and a8ebfe0 (list badge follows the counted rule incl. CAFCA counts — user report on HG's December counts); vitest 184, e2e 49, build OK.

## Log

- L1 — Brainstorm, zone decision and GO (2026-12-25), S1. MAG-23 in production (backend c0e2e21f, app 776c0c3d; stock_history has ~64k rows, read in one run).
- L2 — Parent asked the backend for `last_counted.mine` (guest labels are locale-dependent: "Guest of …" vs "Gast van …"). Zones panel is a standalone page (CAFCA zones are not rows); no sort column; claiming a zone does not release the holder's other claims (the app releases the old one).
